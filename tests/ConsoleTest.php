<?php

declare(strict_types=1);

namespace Nitzer\Tests;

use Nitzer\Ansi;
use Nitzer\Color;
use Nitzer\Config;
use Nitzer\Console;
use Nitzer\Table;
use Nitzer\Terminal;
use Nitzer\Text;
use PHPUnit\Framework\TestCase;

final class ConsoleTest extends TestCase
{
    private $mem;
    private $ansi;

    private function console(int $cols = 20): Console
    {
        $this->mem = fopen('php://memory', 'w+');
        $config = new Config(['terminal' => 'xterm', 'colors' => 16, 'size' => [$cols, 10]]);
        $this->ansi = new Ansi($config);

        return new Console(new Terminal($config, $this->mem));
    }

    private function out(): string
    {
        rewind($this->mem);
        $s = (string) stream_get_contents($this->mem);
        ftruncate($this->mem, 0);
        rewind($this->mem);

        return $s;
    }

    /** The output with the SGR codes taken out. */
    private function plain(): string
    {
        return (string) preg_replace('/\e\[[0-9;]*[mK]/', '', $this->out());
    }

    public function testLineDefaultsToDarkGrayOnBlackAcrossTheWholeWidth(): void
    {
        $c = $this->console(20);
        $this->assertSame($c, $c->line());
        $this->assertSame(
            $this->ansi->wrap(str_repeat('─', 20), Color::ansi(Color::DARK_GRAY), Color::ansi(Color::BLACK)) . "\n",
            $this->out()
        );
    }

    public function testLineRepeatsAndCutsAPatternAndTakesColorsAndWidth(): void
    {
        $c = $this->console(20);
        $c->line('=-', null, null, 5)->line('<>', null, null, 7)->line('x', null, null, 0)->line('');
        $this->assertSame("=-=-=\n<><><><\n\n" . str_repeat('─', 20) . "\n", $this->plain());
        $c->line('*', Color::ansi(Color::RED), Color::ansi(Color::WHITE), 3);
        $stars = $this->ansi->wrap('***', Color::ansi(Color::RED), Color::ansi(Color::WHITE));
        $this->assertSame($stars . "\n", $this->out());
        $c->line('éà', null, null, 3); // by cells, not bytes
        $this->assertSame("éàé\n", $this->plain());
    }

    public function testResetClearAndBr(): void
    {
        $c = $this->console();
        $c->reset()->clear()->br()->br(2)->br(0);
        $this->assertSame("\e[0m" . "\e[0m\e[2J\e[H" . "\n\n\n", $this->out());
    }

    public function testOutAndInline(): void
    {
        $c = $this->console();
        $c->out('hi')->out()->out("a\nb")->inline('x')->inline('y');
        $this->assertSame("hi\n\na\nb\nxy", $this->out());
        $c->out('red', Color::ansi(Color::RED))->inline('bold', null, null, Ansi::BOLD);
        $this->assertSame("\e[0;31mred\e[0m\n\e[0;1mbold\e[0m", $this->out());
    }

    public function testTabIndentsEveryLineOfTheNextOutputOnly(): void
    {
        $c = $this->console(20);
        $c->tab()->out("a\nb")->out('c')->tab(2)->inline('d')->br()->tab()->line('-');
        $this->assertSame("    a\n    b\nc\n        d\n" . '    ' . str_repeat('-', 16) . "\n", $this->plain());
        $c->tabWidth = 2;
        $c->tab()->tab()->line('-');
        $this->assertSame('    ' . str_repeat('-', 16) . "\n", $this->plain()); // 2 tabs of 2
        $c->tab()->br()->out('z'); // a br() doesn't use the tab up
        $this->assertSame("\n  z\n", $this->plain());
    }

    public function testWrapUsesTheRemainingWidthAndTheTextOptions(): void
    {
        $c = $this->console(20);
        $c->wrap('the quick brown fox jumps over');
        $this->assertSame("the quick brown fox\njumps over\n", $this->plain());
        $c->tab()->wrap('the quick brown fox jumps over', null, false, 'justify');
        $this->assertSame("    the  quick brown\n    fox jumps over\n", $this->plain());
        $green = Color::ansi(Color::GREEN);
        $c->wrap('abcdefgh', 4, true, 'left', $green);
        $this->assertSame(
            $this->ansi->wrap('abc-', $green) . "\n" . $this->ansi->wrap('def-', $green) . "\n"
                . $this->ansi->wrap('gh', $green) . "\n",
            $this->out()
        );
    }

    public function testTablesAndColumns(): void
    {
        $c = $this->console(20);
        $c->table([['a', 'b']], ['style' => 'ascii']);
        $this->assertSame("+---+---+\n| a | b |\n+---+---+\n", $this->plain());
        $c->table(new Table([['x']]));
        $this->assertSame("┌───┐\n│ x │\n└───┘\n", $this->plain());
        $c->tab()->table([['wide cell here', 'and another']]); // shrinks into the width left after the tab
        foreach (explode("\n", rtrim($this->plain(), "\n")) as $line) {
            $this->assertLessThanOrEqual(20, Text::width($line));
            $this->assertStringStartsWith('    ', $line);
        }
        $c->columns(['a', 'b', 'c', 'd'], 2, 1);
        $this->assertSame("a c\nb d\n", $this->plain());
    }

    public function testWidthIsReadOnceAndCanBeSet(): void
    {
        $c = $this->console(10);
        $this->assertSame(10, $c->width());
        $this->assertSame($c, $c->setWidth(4));
        $c->line();
        $this->assertSame("────\n", $this->plain());
        $c->setWidth(null);
        $this->assertSame(10, $c->width());
        $this->assertSame(7, (new Console(new Terminal(new Config(['size' => [99, 9]])), 7))->width());
    }

    public function testProgressDrawsOnOneLineWithinTheWidth(): void
    {
        $c = $this->console(24);
        $bar = $c->progress(4, 10);
        $bar->advance(2, 'a long label for the bar')->advance(2);
        $out = $this->out();
        $this->assertSame(1, substr_count($out, "\n"));
        $this->assertStringEndsWith("\n", $out);
        foreach (explode("\r", $out) as $frame) {
            $plain = preg_replace('/\e\[[0-9;]*[mK]|\n/', '', $frame);
            $this->assertLessThanOrEqual(23, Text::width((string) $plain)); // one less than the width: it never wraps
        }
        $this->out();
        $c->tab()->progress(1, 5);
        $this->assertStringStartsWith("\r    [", $this->out()); // the tab indents every redraw
    }

    public function testCenter(): void
    {
        $c = $this->console(20);
        $c->center()->out("abcd\nab")->out('x');
        self::assertSame("        abcd\n         ab\nx\n", $this->out());

        $c->tab()->center()->wrap('abcd', 10, false, 'left');
        self::assertSame(str_repeat(' ', 10) . "abcd\n", $this->out());

        $c->center()->progress(10, 4)->finish();
        $lines = explode("\r", $this->out());
        self::assertStringStartsWith('    [', end($lines));
    }

    public function testCursorControl(): void
    {
        $c = $this->console();
        $c->up(3)->down()->left(2)->right(5)->up(0)->left(-1);
        self::assertSame("\e[3A\e[1B\e[2D\e[5C", $this->out());
        $c->bol()->eol();
        self::assertSame("\r\r\e[999C", $this->out());
        $c->ctl()->ctr()->cbl()->cbr()->locate(5, 12)->locate(0, -3);
        self::assertSame("\e[1;1H\e[1;999H\e[999;1H\e[999;999H\e[5;12H\e[1;1H", $this->out());
        $c->saveDec()->restoreDec()->saveSco()->restoreSco();
        self::assertSame("\e7\e8\e[s\e[u", $this->out());
        $c->hideCursor()->showCursor();
        self::assertSame("\e[?25l\e[?25h", $this->out());
    }
    public function testSaveAndRestoreScreenUseXtermsAlternateScreen(): void
    {
        $this->console()->saveScreen()->restoreScreen();
        $this->assertSame("\e[?1049h\e[?1049l", $this->out());
        $this->mem = fopen('php://memory', 'w+');
        $ansi = new Console(new Terminal(new Config(['terminal' => 'ansi', 'size' => [20, 5]]), $this->mem));
        $ansi->saveScreen()->restoreScreen();
        $this->assertSame('', $this->out()); // ANSI.SYS and BBS terminals have none
    }
    public function testTreePrintsEveryBranchOpen(): void
    {
        $this->console()->tree(['A' => ['b', 'c']]);
        $this->assertSame("▾ A\n├─ b\n└─ c\n", $this->out());
    }
}
