<?php

declare(strict_types=1);

namespace Nitzer\Tests;

use Nitzer\Canvas;
use Nitzer\Layout;
use Nitzer\Widget\Dropdown;
use Nitzer\Widget\Menu;
use Nitzer\Widget\Prompt;
use Nitzer\Widget\Scrollbar;
use PHPUnit\Framework\TestCase;

final class LayoutTest extends TestCase
{
    public function testRowsTakeFixedSizesAndTheRestGoesToTheStars(): void
    {
        $this->assertSame(
            [[0, 0, 80, 3], [0, 3, 80, 21], [0, 24, 80, 1]],
            Layout::rows([0, 0, 80, 25], [3, '*', 1])
        );
    }

    public function testColumnsWithPercentWeightsAndGaps(): void
    {
        // 80 - 2 gaps = 78: 25% is 19, the stars share 59 as 1:2 = 19 + 39, the cell left over to the first
        $this->assertSame(
            [[2, 5, 19, 10], [22, 5, 20, 10], [43, 5, 39, 10]],
            Layout::cols([2, 5, 80, 10], ['25%', '*', '2*'], 1)
        );
    }

    public function testThePartsNeverAddUpToMoreThanTheWhole(): void
    {
        $this->assertSame([[0, 0, 1, 5], [0, 5, 1, 3], [0, 8, 1, 0]], Layout::rows([0, 0, 1, 8], [5, 5, '*']));
        $this->assertSame([1, 1, 78, 23], Layout::inset([0, 0, 80, 25]));
        $this->expectException(\InvalidArgumentException::class);
        Layout::rows([0, 0, 1, 8], ['big']);
    }

    public function testMovedWidgetsFillTheirNewRectangle(): void
    {
        $menu = new Menu(0, 0, ['one', 'two', 'three', 'four'], 4);
        $menu->scrollbar = new Scrollbar('|', '#');
        $menu->handle('end');
        $menu->move(2, 1, 6, 2);                          // 5 cells of labels, the bar, 2 rows
        $this->assertSame(6, $menu->width());
        $c = new Canvas(10, 4);
        $menu->draw($c);
        $this->assertSame(' fou #', $this->row($c, 2, 2, 6)); // the selected one still shows, cut to fit
        $this->assertSame('', trim($this->row($c, 0, 0, 10)));

        $p = new Prompt(0, 0, 'Name:', 20);
        $p->move(0, 1, 12);                               // 'Name:' and a space leave 6 cells for the field
        $this->assertSame([6, 1, 6, 1], $p->area());

        $d = new Dropdown(0, 0, 8, ['a', 'b']);
        $d->handle('enter');
        $d->move(3, 2);
        $c = new Canvas(12, 5);
        $d->draw($c);
        $this->assertSame(' a', rtrim($this->row($c, 3, 3, 9))); // the open list moved with it
    }

    private function row(Canvas $c, int $y, int $from, int $width): string
    {
        $s = '';
        for ($x = $from; $x < $from + $width; $x++) {
            $s .= $c->cell($x, $y)[0];
        }

        return $s;
    }
}
