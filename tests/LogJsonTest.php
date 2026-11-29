<?php

declare(strict_types=1);

namespace Nitzer\Tests;

use Nitzer\Ansi;
use Nitzer\Canvas;
use Nitzer\Color;
use Nitzer\Config;
use Nitzer\Headless;
use Nitzer\Json;
use Nitzer\Theme;
use Nitzer\Widget\LogView;
use PHPUnit\Framework\TestCase;

/** The log view and the JSON pretty printer. */
final class LogJsonTest extends TestCase
{
    public function testJsonPrettyPrintsInColors(): void
    {
        $json = new Json();
        $data = json_decode('{"name":"Nitzer","tags":["bbs",1,2.0,true,null],"empty":{},"none":[]}');
        $plain = array_map(function (array $line): string {
            return implode('', array_column($line, 0));
        }, $json->lines($data));
        $this->assertSame(json_encode($data, JSON_PRETTY_PRINT | JSON_PRESERVE_ZERO_FRACTION), implode(
            "\n",
            array_map(function (string $l): string {
                return str_replace('  ', '    ', $l);             // PHP indents by 4, Json by 2
            }, $plain)
        ));
        $this->assertSame(['[', '  "a",', '  "b"', ']'], array_map(function (array $l): string {
            return implode('', array_column($l, 0));
        }, $json->lines(['a', 'b'])));
        $this->assertSame('{', $json->lines([1 => 'x'])[0][0][0]);   // not 0, 1, 2...: an object

        $line = $json->lines(['k' => 'v'])[1];                      // [pad] "k" : "v"
        $this->assertSame([$json->keyFg, $json->stringFg], [$line[1][1], $line[3][1]]);
        $red = Color::ansi(Color::RED);
        (new Theme(['Json.keyFg' => $red]))->apply($json);
        $this->assertSame($red, $json->lines(['k' => 'v'])[1][1][1]);

        $s = $json->strings(true, new Ansi(new Config(['terminal' => 'xterm', 'colors' => '256'])));
        $this->assertSame(1, preg_match('/^\e\[[0-9;]*mtrue\e\[0m$/', $s[0]));
        $c = new Canvas(20, 5);
        $this->assertSame(4, $json->draw($c, 1, 0, ['a', 'b']));
        $this->assertSame('"', $c->cell(3, 1)[0]);
    }

    public function testLogFollowsWrapsAndKeepsItsPlaceWhenScrolledBack(): void
    {
        $log = new LogView(0, 0, 11, 3, 5);                         // 10 cells of text and the scrollbar
        $log->add('one');
        $log->add('two three four');                               // wraps at the space: 'two three' / 'four'
        $h = new Headless(11, 3);
        $tick = function (float $dt, array $keys, Canvas $c) use ($log) {
            foreach ($keys as $k) {
                $log->handle($k);
            }
            $c->clear();
            $log->draw($c);
        };
        $h->run($tick);
        $text = function (int $y) use ($h): string {
            return rtrim((string) preg_replace('/[░█]$/u', '', $h->line($y)));  // without the scrollbar
        };
        $this->assertSame(['one', 'two three', 'four'], array_map($text, [0, 1, 2]));
        $log->add('five');
        $h->run($tick);
        $this->assertStringStartsWith('five', $h->line(2));        // following: the newest at the bottom
        $h->run($tick, 'up', 'up');
        $this->assertFalse($log->following());
        $this->assertSame(0, $log->top());
        $log->add('six');
        $this->assertSame(0, $log->top());                          // stays put while lines come
        $log->add("seven\neight");                                 // over 5 lines: 'one' goes, rows above too
        $this->assertSame(['two three four', 'five', 'six', 'seven', 'eight'], $log->lines());
        $this->assertSame(0, $log->top());
        $h->run($tick, 'end');
        $this->assertTrue($log->following());
        $this->assertStringStartsWith('eight', $h->line(2));

        $log->move(0, 0, 5, 3);                                     // narrower: wrapped again
        $h->run($tick, 'home');
        $this->assertSame(['two', 'thre', 'e'], array_map($text, [0, 1, 2])); // 4 cells: mid-word without a space
    }
}
