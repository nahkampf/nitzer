<?php

declare(strict_types=1);

namespace Nitzer\Tests;

use Nitzer\Ansi;
use Nitzer\Canvas;
use Nitzer\Color;
use Nitzer\Config;
use Nitzer\Screen;
use Nitzer\Terminal;
use Nitzer\Text;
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

    /** @param resource $mem what was sent, without the synchronized output around a frame (see the test for it) */
    private function drain($mem): string
    {
        rewind($mem);
        $s = (string) stream_get_contents($mem);
        ftruncate($mem, 0);
        rewind($mem);

        return (string) preg_replace('/^\e\[\?2026h(.*)\e\[\?2026l$/s', '$1', $s);
    }

    public function testAFrameIsSentAsSynchronizedOutputOnXtermOnly(): void
    {
        [$screen, $mem] = $this->screen('xterm', 2, 1);
        $screen->flush();
        rewind($mem);
        $this->assertSame("\e[?2026h\e[1;1H\e[0m  \e[0m\e[?2026l", stream_get_contents($mem));
        $this->drain($mem);
        $screen->flush();
        $this->assertSame('', $this->drain($mem));                    // nothing changed: nothing at all

        [$bbs, $mem] = $this->screen('ansi', 2, 1);
        $bbs->flush();
        rewind($mem);
        $this->assertStringNotContainsString('2026', (string) stream_get_contents($mem));

        $mem = fopen('php://memory', 'w+');
        $this->assertNotFalse($mem);
        $cfg = new Config(['terminal' => 'xterm', 'size' => [2, 1], 'baud' => 1000000]);
        (new Screen(new Terminal($cfg, $mem)))->flush();               // at a baud rate: seen arriving
        rewind($mem);
        $this->assertStringNotContainsString('2026', (string) stream_get_contents($mem));
    }

    public function testWideCharactersTakeTwoCellsAndAreSentWhole(): void
    {
        $widths = [Text::width('日本語'), Text::width("e\u{0301}x"), Text::width('👍x'), Text::width('🇸🇪')];
        $this->assertSame([6, 2, 3, 2], $widths);
        $this->assertSame(["e\u{0301}", 'x'], Text::chars("e\u{0301}x"));      // the accent stays with its letter
        $this->assertSame(['日', '日本'], [Text::cut('日本語', 3), Text::tail('日本', 4)]);

        [$screen, $mem] = $this->screen('xterm', 6, 1);
        $c = $screen->canvas();
        $c->text(0, 0, '日a本');                                                 // 日 _ a 本 _
        $this->assertSame(['日', '', 'a', '本', ''], array_slice(array_column($c->cells(), 0), 0, 5));
        $screen->flush();
        $this->assertSame("\e[1;1H\e[0m日a本 \e[0m", $this->drain($mem));        // one move: the cursor followed
        $c->put(4, 0, 'z');                                                     // over the right half of 本
        $screen->flush();
        $this->assertSame("\e[1;4H\e[0m z\e[0m", $this->drain($mem));            // its left half: a space
        $c->text(5, 0, '語');                                                   // no room for its right half:
        $screen->flush();
        $this->assertSame('', $this->drain($mem));                              // a space, which is there already
    }

    public function testBaudPacesTheOutput(): void
    {
        $mem = fopen('php://memory', 'w+');
        $this->assertNotFalse($mem);
        $term = new Terminal(new Config(['baud' => 9600]), $mem);   // 960 bytes a second
        $start = microtime(true);
        $term->write(str_repeat('x', 96));
        $term->write(str_repeat('y', 96));                       // back to back: the line is still busy
        $took = microtime(true) - $start;
        $this->assertGreaterThan(0.17, $took);                  // 192 bytes take 0.2 s
        $this->assertLessThan(0.5, $took);
        $this->assertSame(str_repeat('x', 96) . str_repeat('y', 96), $this->drain($mem));
        $this->assertNull((new Config())->baud());              // no pacing unless asked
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

    public function testAFixedSizeNeverChanges(): void
    {
        [$screen] = $this->screen('xterm', 4, 2);
        $this->assertFalse($screen->sync());
        $this->assertSame(4, $screen->canvas()->width());
    }

    public function testADynamicSizeFollowsTheTerminal(): void
    {
        if (!function_exists('pcntl_signal') || !function_exists('posix_kill')) {
            $this->assertTrue(true); // without SIGWINCH the size is looked up once a second instead

            return;
        }
        $mem = fopen('php://memory', 'w+');
        $this->assertNotFalse($mem);
        putenv('COLUMNS=4');                     // not a tty: the size comes from COLUMNS and LINES
        putenv('LINES=2');
        $term = new Terminal(new Config(['terminal' => 'xterm', 'size' => 'dynamic']), $mem);
        $screen = new Screen($term);
        $screen->canvas()->text(0, 0, 'abcd');
        $this->assertFalse($screen->sync());
        putenv('COLUMNS=3');
        putenv('LINES=5');
        $this->assertFalse($screen->sync());     // nothing said it changed yet
        posix_kill(getmypid(), SIGWINCH);
        $this->assertTrue($screen->sync());
        $this->assertSame([3, 5], [$screen->canvas()->width(), $screen->canvas()->height()]);
        $this->assertSame('c', $screen->canvas()->cell(2, 0)[0]); // what fits is kept
        $this->assertFalse($screen->sync());
        $screen->flush();
        $this->assertStringStartsWith("\e[1;1H\e[0mabc", $this->drain($mem)); // all of it sent again
        putenv('COLUMNS');
        putenv('LINES');
    }
}
