<?php

declare(strict_types=1);

namespace Nitzer\Tests;

use Nitzer\Ansi;
use Nitzer\Canvas;
use Nitzer\Color;
use Nitzer\Config;
use Nitzer\Table;
use Nitzer\Text;
use PHPUnit\Framework\TestCase;

final class TableTest extends TestCase
{
    public function testListRowsWithHeaders(): void
    {
        $t = new Table([['a', 'bb'], ['ccc', 'd']], ['headers' => ['x', 'y']]);
        $this->assertSame([
            '┌─────┬────┐',
            '│ x   │ y  │',
            '╞═════╪════╡',
            '│ a   │ bb │',
            '│ ccc │ d  │',
            '└─────┴────┘',
        ], $t->lines(80));
    }

    public function testRowsWithoutHeadersHaveNoHeaderRule(): void
    {
        $this->assertSame(['┌───┬───┐', '│ a │ b │', '└───┴───┘'], (new Table([['a', 'b']]))->lines(80));
    }

    public function testAssociativeRowsGiveTheHeadersAndMissingCellsAreEmpty(): void
    {
        $t = new Table([['name' => 'a', 'n' => 1.5, 'ok' => true], ['name' => 'b', 'n' => 22, 'extra' => [1, 2]]]);
        $this->assertSame([
            '┌──────┬─────┬──────┬───────┐',
            '│ name │ n   │ ok   │ extra │',
            '╞══════╪═════╪══════╪═══════╡',
            '│ a    │ 1.5 │ true │       │',
            '│ b    │ 22  │      │ [1,2] │',
            '└──────┴─────┴──────┴───────┘',
        ], $t->lines(80));
    }

    public function testExplicitHeadersWinAndLookUpKeyedRows(): void
    {
        $t = new Table([['b' => 2, 'a' => 1]], ['headers' => ['a', 'b']]);
        $this->assertSame('│ 1 │ 2 │', $t->lines(80)[3]);
    }

    public function testValuesAreStringified(): void
    {
        $obj = new class {
            public function __toString(): string
            {
                return 'obj';
            }
        };
        $lines = (new Table([[null, false, 0, 'x', [1, 'ä'], $obj]]))->lines(80);
        $this->assertSame('│   │ false │ 0 │ x │ [1,"ä"] │ obj │', $lines[1]);
    }

    public function testRaggedRowsArePadded(): void
    {
        $lines = (new Table([['a'], ['b', 'c', 'd']]))->lines(80);
        $this->assertSame('│ a │   │   │', $lines[1]);
        $this->assertSame('│ b │ c │ d │', $lines[2]);
    }

    public function testAlignment(): void
    {
        $t = new Table([['a', 'bbb']], ['headers' => ['name', 'n'], 'align' => ['name' => 'right', 1 => 'center']]);
        $this->assertSame(['│ name │  n  │', '╞══════╪═════╡', '│    a │ bbb │'], array_slice($t->lines(80), 1, 3));
        $t = new Table([['a', 'b']], ['headers' => ['name', 'nn'], 'align' => 'center']);
        $this->assertSame('│  a   │ b  │', $t->lines(80)[3]);
    }

    public function testStyles(): void
    {
        $rows = [['a', 'b'], ['c', 'd']];
        $double = new Table($rows, ['style' => 'double', 'rowLines' => true]);
        $this->assertSame(['╔═══╦═══╗', '║ a ║ b ║', '╠═══╬═══╣', '║ c ║ d ║', '╚═══╩═══╝'], $double->lines(80));
        $this->assertSame(
            ['+---+---+', '| x | y |', '+===+===+', '| a | b |', '+---+---+', '| c | d |', '+---+---+'],
            (new Table($rows, ['style' => 'ascii', 'headers' => ['x', 'y'], 'rowLines' => true]))->lines(80)
        );
        $none = new Table($rows, ['style' => 'none', 'headers' => ['x', 'y']]);
        $this->assertSame(['x  y', '─  ─', 'a  b', 'c  d'], $none->lines(80));
    }

    public function testShrinksToTheWidthAndWrapsCells(): void
    {
        $t = new Table([['a very long cell that has to wrap', 'ok'], ['b', 'c']], ['headers' => ['text', 'n']]);
        $lines = $t->lines(20);
        foreach ($lines as $line) {
            $this->assertLessThanOrEqual(20, Text::width($line));
            $this->assertSame(Text::width($lines[0]), Text::width($line)); // still a rectangle
        }
        $this->assertGreaterThan(6, count($lines)); // the long cell took several lines
        $this->assertStringContainsString('wrap', implode("\n", $lines));
        $this->assertSame(1, count(array_filter($lines, function (string $l): bool {
            return strpos($l, '╞') === 0;
        })));
    }

    public function testMultiLineCells(): void
    {
        $lines = (new Table([["one\ntwo", 'x']]))->lines(80);
        $this->assertSame(['┌─────┬───┐', '│ one │ x │', '│ two │   │', '└─────┴───┘'], $lines);
    }

    public function testEmptyInputs(): void
    {
        $this->assertSame([], (new Table([]))->lines(80));
        $this->assertSame(['┌───┐', '│ a │', '╞═══╡', '└───┘'], (new Table([], ['headers' => ['a']]))->lines(80));
    }

    public function testColorsArePublicAndOnlyAppliedWithAnAnsi(): void
    {
        $ansi = new Ansi(new Config(['terminal' => 'xterm', 'colors' => 16]));
        $t = new Table([['a']], ['headers' => ['h']]);
        $this->assertStringNotContainsString("\e", implode('', $t->lines(80)));
        $styled = $t->lines(80, $ansi);
        $this->assertStringNotContainsString("\e", $styled[0]);       // no colors set: no escapes, even with an Ansi
        $this->assertStringContainsString("\e[0;1mh\e[0m", $styled[1]); // the header is bold by default
        $t->borderFg = Color::ansi(Color::CYAN);
        $t->fg = Color::ansi(Color::YELLOW);
        $t->headerAttrs = 0;
        $styled = $t->lines(80, $ansi);
        $this->assertStringStartsWith("\e[0;36m┌", $styled[0]);
        $this->assertStringContainsString("\e[0;93ma\e[0m", $styled[3]);
        $this->assertStringContainsString('h', $styled[1]);
        $this->assertStringNotContainsString("\e[0;1m", $styled[1]);
        $t2 = new Table([['a']], ['borderFg' => Color::ansi(Color::RED), 'borderBg' => Color::ansi(Color::BLUE)]);
        $this->assertStringContainsString("\e[0;31;44m", $t2->lines(80, $ansi)[0]); // colors also come as options
    }

    public function testBadInputThrows(): void
    {
        $bad = [
            function () {
                new Table([['a']], ['colour' => 1]);
            },
            function () {
                new Table([['a']], ['style' => 'wavy']);
            },
            function () {
                new Table(['not a row']);
            },
            function () {
                (new Table([['a']], ['align' => 'up']))->lines(80);
            },
        ];
        foreach ($bad as $make) {
            try {
                $make();
                $this->fail('expected an InvalidArgumentException');
            } catch (\InvalidArgumentException $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }
    }
    public function testOpenStyleHasInnerLinesOnly(): void
    {
        $t = new Table([['a', 'bb'], ['c', 'd']], ['headers' => ['x', 'y'], 'style' => 'open', 'rowLines' => true]);
        $this->assertSame([
            'x   y ',
            '──┬───',
            'a │ bb',
            '──┼───',
            'c │ d ',
            '──┴───',
        ], $t->lines(80));
    }

    public function testPaddingColumnsAndWrapping(): void
    {
        $t = new Table([['ab', 'one two three']], [
            'padding' => 2,
            'columns' => [1 => ['width' => 7, 'align' => 'right']],
        ]);
        $this->assertSame([
            '┌──────┬───────────┐',
            '│  ab  │  one two  │',
            '│      │    three  │',
            '└──────┴───────────┘',
        ], $t->lines(80));
        $word = new Table([['hyphenation']], ['style' => 'none', 'columns' => [['width' => 8]]]);
        $this->assertSame(['hyphenat', 'ion'], $word->lines(80)); // break-word: cut where it ends
        $word = new Table([['hyphenation']], ['style' => 'none', 'wrap' => 'hyphenate', 'columns' => [['width' => 8]]]);
        $this->assertStringEndsWith('-', $word->lines(80)[0]);
    }

    public function testCellColorsComeFromTheRowThenTheColumnThenTheTable(): void
    {
        $red = Color::ansi(Color::RED);
        $blue = Color::ansi(Color::BLUE);
        $t = new Table([['a', 'b'], ['c', 'd']], [
            'style' => 'open',
            'headers' => ['x', 'y'],
            'fg' => Color::ansi(Color::WHITE),
            'columns' => ['y' => ['fg' => $red, 'headerFg' => $blue]],
            'rowColors' => [[null, null], [Color::ansi(Color::YELLOW), $blue]],
        ]);
        $c = new Canvas(10, 6);
        $this->assertSame(5, $t->draw($c, 1, 1, 10));
        $this->assertSame('y', $c->cell(5, 1)[0]);
        $this->assertEquals($blue, $c->cell(5, 1)[1]);                          // the column's header color
        $this->assertEquals([Color::ansi(Color::WHITE), null], array_slice($c->cell(1, 3), 1, 2)); // the table's
        $this->assertEquals([$red, null], array_slice($c->cell(5, 3), 1, 2));    // the column's
        $this->assertEquals([Color::ansi(Color::YELLOW), $blue], array_slice($c->cell(5, 4), 1, 2)); // the row's
    }
}
