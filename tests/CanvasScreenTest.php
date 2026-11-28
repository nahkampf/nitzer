<?php

declare(strict_types=1);

namespace Nitzer\Tests;

use Nitzer\Ansi;
use Nitzer\Canvas;
use Nitzer\Color;
use Nitzer\Config;
use Nitzer\Screen;
use Nitzer\Terminal;
use PHPUnit\Framework\TestCase;

final class CanvasScreenTest extends TestCase
{
    /** @return array{0: Screen, 1: resource} */
    private function screen(string $profile, int $w, int $h): array
    {
        $mem = fopen('php://memory', 'w+');
        $this->assertNotFalse($mem);
        $term = new Terminal(new Config(['terminal' => $profile, 'colors' => 16, 'size' => [$w, $h]]), $mem);

        return [new Screen($term), $mem];
    }

    /** @param resource $mem */
    private function drain($mem): string
    {
        rewind($mem);
        $s = (string) stream_get_contents($mem);
        ftruncate($mem, 0);
        rewind($mem);

        return $s;
    }

    public function testDrawingIsClipped(): void
    {
        $c = new Canvas(3, 2);
        $c->text(-1, 0, 'abcd');
        $c->put(9, 9, 'x');
        $c->box(0, 0, 3, 2);
        $this->assertSame('┌', $c->cell(0, 0)[0]);
        $this->assertSame('┘', $c->cell(2, 1)[0]);
        $c->text(1, 1, 'äö€');
        $this->assertSame('ä', $c->cell(1, 1)[0]);
        $this->assertSame('ö', $c->cell(2, 1)[0]);
    }

    public function testFirstFlushPaintsAllThenOnlyDiffs(): void
    {
        [$screen, $mem] = $this->screen('xterm', 2, 2);
        $screen->flush();
        $this->assertSame("\e[1;1H\e[0m  \e[2;1H  \e[0m", $this->drain($mem));

        $screen->flush();
        $this->assertSame('', $this->drain($mem));

        $screen->canvas()->put(1, 0, 'X');
        $screen->flush();
        $this->assertSame("\e[1;2H\e[0mX\e[0m", $this->drain($mem));
    }

    public function testSoftwareBlinkAlternatesWithTheBackground(): void
    {
        [$screen, $mem] = $this->screen('xterm', 2, 1);
        $screen->canvas()->put(0, 0, 'X', null, null, Ansi::BLINK);
        $screen->flush(0.0); // on phase
        $this->assertSame("\e[1;1H\e[0mX \e[0m", $this->drain($mem));
        $screen->flush(0.1); // still on: nothing to send
        $this->assertSame('', $this->drain($mem));
        $screen->flush(0.3); // off phase: glyph gone, no SGR 5 anywhere
        $this->assertSame("\e[1;1H\e[0m \e[0m", $this->drain($mem));
        $screen->flush(0.6); // on again
        $this->assertSame("\e[1;1H\e[0mX\e[0m", $this->drain($mem));
    }

    public function testExplicitNativeBlinkIgnoresSoftwareBlink(): void
    {
        [$screen, $mem] = $this->screen('xterm', 2, 1);
        $screen->canvas()->put(0, 0, 'X', null, null, Ansi::BLINK_NATIVE);
        foreach ([0.0, 0.3] as $t) {
            $screen->flush($t); // the glyph never toggles; the terminal is left to blink it
            $this->assertSame($t === 0.0 ? "\e[1;1H\e[0;5mX\e[0m \e[0m" : '', $this->drain($mem));
        }
    }

    public function testNativeBlinkLeavesItToTheTerminal(): void
    {
        $mem = fopen('php://memory', 'w+');
        $this->assertNotFalse($mem);
        $cfg = new Config(['terminal' => 'xterm', 'colors' => 16, 'size' => [2, 1], 'blink' => 'native']);
        $screen = new Screen(new Terminal($cfg, $mem));
        $screen->canvas()->put(0, 0, 'X', null, null, Ansi::BLINK);
        $screen->flush(0.3);
        $this->assertSame("\e[1;1H\e[0;5mX\e[0m \e[0m", $this->drain($mem));
    }

    public function testAnsiProfileSkipsBottomRightAndParksCursor(): void
    {
        [$screen, $mem] = $this->screen('ansi', 2, 1);
        $screen->flush();
        $this->assertSame("\e[1;1H\e[0m \e[0m\e[1;2H", $this->drain($mem));
    }
    public function testSaveAndRestoreResendTheWholeFrame(): void
    {
        [$screen, $mem] = $this->screen('xterm', 4, 2);
        $screen->canvas()->text(0, 0, 'ab', Color::ansi(Color::YELLOW));
        $screen->flush();
        $saved = $screen->save();
        $this->drain($mem);
        $screen->canvas()->clear();
        $screen->canvas()->text(0, 1, 'zz');
        $screen->flush();
        $this->assertSame(' ', $saved->cell(0, 1)[0]); // the copy did not change with the canvas
        $this->drain($mem);
        $screen->restore($saved);
        $this->assertSame('a', $screen->canvas()->cell(0, 0)[0]);
        $sent = $this->drain($mem);
        $this->assertStringContainsString('ab', $sent);
        $this->assertSame('ab      ', preg_replace('/\e\[[0-9;]*[mH]/', '', $sent)); // all 8 cells, again
        $screen->flush();
        $this->assertSame('', $this->drain($mem)); // and then nothing until something changes
        [$small] = $this->screen('xterm', 2, 1);
        $small->restore($saved);                    // a bigger frame is cut to fit
        $this->assertSame('b', $small->canvas()->cell(1, 0)[0]);
    }
}
