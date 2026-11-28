<?php

declare(strict_types=1);

namespace Nitzer\Tests;

use Nitzer\Ansi;
use Nitzer\Canvas;
use Nitzer\Color;
use Nitzer\Config;
use Nitzer\Markup;
use PHPUnit\Framework\TestCase;

final class MarkupTest extends TestCase
{
    private function markup(string $terminal = 'ansi'): Markup
    {
        return new Markup(new Ansi(new Config(['terminal' => $terminal], ['TERM' => '', 'COLORTERM' => ''])));
    }

    public function testColorsAddUpAndUseDosNumbers(): void
    {
        $this->assertSame(
            "\e[0mHello! \e[0;1;37mthis is white, \e[0;1;37;44mnow on blue",
            $this->markup()->parse('@@reset@@Hello! @@fg:15@@this is white, @@bg:1@@now on blue')
        );
        $config = new Config(['terminal' => 'xterm', 'colors' => 256], ['TERM' => '', 'COLORTERM' => '']);
        $m = new Markup(new Ansi($config));
        $this->assertSame("\e[0;93mx", $m->parse('@@fg:yellow@@x'));
        $this->assertSame("\e[0;93mx", $m->parse('@@FG:14@@x'));
        $this->assertSame("\e[0;38;5;208mx", $m->parse('@@fg:208@@x'));
        $this->assertSame("\e[0;38;2;255;136;0mx", (new Markup(new Ansi(new Config(
            ['terminal' => 'xterm', 'colors' => 'truecolor'],
            ['TERM' => '', 'COLORTERM' => '']
        ))))->parse('@@fg:#ff8800@@x'));
        $this->assertSame("\e[0;34m\e[0m", $m->parse('@@fg:blue@@@@fg:default@@'));
    }

    public function testAttributesTurnOnAndOff(): void
    {
        $m = $this->markup();
        $this->assertSame("\e[0;1m\e[0;1;4ma\e[0;4mb", $m->parse('@@bold@@@@underline@@a@@/bold@@b'));
        $this->assertSame("\e[0;5mx", $m->parse('@@blink@@x'));  // the terminal's blink
        $this->assertSame("\e[0;5mx", $m->parse('@@nblink@@x')); // in a string Nitzer's can only fall back to it
        $this->assertSame("\e[0;7m\e[0mx", $m->parse('@@reverse@@@@reset@@x'));
    }

    public function testCursorAndScreenTags(): void
    {
        $m = $this->markup();
        $this->assertSame("\e[5;10H", $m->parse('@@locate:5,10@@'));  // row 5, column 10
        $this->assertSame("\e[3A\e[1B\e[2C\e[1D", $m->parse('@@up:3@@@@down@@@@right:2@@@@left@@'));
        $this->assertSame("\r\r\e[999C\e[1;1H\e[999;999H", $m->parse('@@bol@@@@eol@@@@ctl@@@@cbr@@'));
        $this->assertSame("\e7\e8\e[s\e[u\e[?25l\e[?25h\e[K\n", $m->parse(
            '@@savedec@@@@restoredec@@@@savesco@@@@restoresco@@@@hidecursor@@@@showcursor@@@@eraseeol@@@@br@@'
        ));
        $this->assertSame("\e[0;31m\e[0m\e[2J\e[H\e[0;4mx", $m->parse('@@fg:red@@@@cls@@@@underline@@x'));
    }

    public function testDecRestoreBringsTheColorsBack(): void
    {
        $this->assertSame(
            "\e[0;31m\e7\e[0;32m\e8\e[0;31;44m",
            $this->markup()->parse('@@fg:red@@@@savedec@@@@fg:green@@@@restoredec@@@@bg:blue@@')
        );
    }

    public function testWhatIsNotATagStaysText(): void
    {
        $m = $this->markup();
        $junk = ['@@hello@@', '@@fg:16x@@', '@@fg:256@@', '@@up:two@@', '@@locate:5@@', '@@bold:1@@', 'a @@ b'];
        foreach ($junk as $s) {
            $this->assertSame($s, $m->parse($s));
        }
        $this->assertSame('me@@home', $m->parse('me@@@@home'));
        $this->assertSame("50% @@ \e[0;1mnow", $m->parse('50% @@ @@bold@@now'));
    }

    public function testDrawOnACanvas(): void
    {
        $c = new Canvas(10, 4);
        $text = "@@fg:yellow@@ab@@bg:1@@c\nd@@locate:3,4@@@@nblink@@e@@cbr@@f";
        $this->markup()->draw($c, $text, 1, 0);
        $yellow = Color::ansi(Color::YELLOW);
        $this->assertEquals(['a', $yellow, null, 0], $c->cell(1, 0));
        $this->assertEquals(['c', $yellow, Color::ansi(Color::BLUE), 0], $c->cell(3, 0));
        $this->assertSame('d', $c->cell(1, 1)[0]);                     // newline back to the left edge given
        $this->assertSame(['e', Ansi::BLINK], [$c->cell(4, 2)[0], $c->cell(4, 2)[3]]); // row 3, column 4 from x=1
        $this->assertSame('f', $c->cell(9, 3)[0]);                     // the bottom right corner
        $this->markup()->draw($c, '@@reset@@@@ctl@@@@bogus@@', 1, 0);  // the corner of the area: x=1, y=0
        $this->assertSame('@@bogus@@', implode('', array_map(function (int $x) use ($c): string {
            return $c->cell($x, 0)[0];
        }, range(1, 9))));
        $this->assertNull($c->cell(3, 0)[1]);                          // reset: default colors
    }
}
