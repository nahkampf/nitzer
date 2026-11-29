<?php

declare(strict_types=1);

namespace Nitzer\Tests;

use Nitzer\Canvas;
use Nitzer\Widget\Button;
use Nitzer\Widget\DatePicker;
use Nitzer\Widget\Dropdown;
use Nitzer\Widget\FilePicker;
use Nitzer\Widget\Focus;
use Nitzer\Widget\Menu;
use Nitzer\Widget\NumberField;
use Nitzer\Widget\Pager;
use Nitzer\Widget\Scrollbar;
use Nitzer\Widget\Slider;
use Nitzer\Widget\Tabs;
use Nitzer\Widget\Tree;
use PHPUnit\Framework\TestCase;

/** Dropdown, NumberField, Slider, Tabs, FilePicker, DatePicker and the Scrollbar. */
final class PickersTest extends TestCase
{
    /** @param object $widget */
    private function keys($widget, string ...$keys): array
    {
        return array_map(function (string $k) use ($widget) {
            return $widget->handle($k);
        }, $keys);
    }

    private function row(Canvas $c, int $y): string
    {
        $s = '';
        for ($x = 0; $x < $c->width(); $x++) {
            $s .= $c->cell($x, $y)[0];
        }

        return rtrim($s);
    }

    public function testScrollbarThumbShowsWhereTheViewIs(): void
    {
        $c = new Canvas(1, 4);
        $bar = new Scrollbar('|', '#');
        $bar->draw($c, 0, 0, 4, 8, 0);
        $this->assertSame(['#', '#', '|', '|'], array_column($c->cells(), 0));
        $bar->draw($c, 0, 0, 4, 8, 4);
        $this->assertSame(['|', '|', '#', '#'], array_column($c->cells(), 0));
        $bar->draw($c, 0, 0, 4, 3, 0);                     // nothing to scroll: track only
        $this->assertSame(['|', '|', '|', '|'], array_column($c->cells(), 0));
    }

    public function testMenuPagerAndTreeDrawTheirScrollbar(): void
    {
        $menu = new Menu(0, 0, ['a', 'b', 'c', 'd'], 2);
        $menu->scrollbar = new Scrollbar('|', '#');
        $this->assertSame(4, $menu->width());               // ' a ' and the bar
        $c = new Canvas(5, 2);
        $menu->draw($c);
        $this->assertSame(' a #', $this->row($c, 0));

        $art = new Canvas(3, 10);
        $art->fill(0, 0, 3, 10, 'x');
        $pager = new Pager($art, 0, 0, 4, 2);
        $pager->scrollbar = new Scrollbar('|', '#');
        $c = new Canvas(4, 2);
        $pager->draw($c);
        $this->assertSame('xxx#', $this->row($c, 0));

        $tree = new Tree(0, 0, 6, 2, ['a', 'b', 'c'], true);
        $tree->scrollbar = new Scrollbar('|', '#');
        $c = new Canvas(6, 2);
        $tree->draw($c);
        $this->assertSame('a    #', $this->row($c, 0));
    }

    public function testPagerScrollsWhereItsScrollbarIsClickedOrDragged(): void
    {
        $pager = new Pager(new Canvas(5, 100), 0, 1, 6, 10);  // 100 rows in a 10-row window; the bar in column 5
        $pager->scrollbar = new Scrollbar();
        $pager->draw(new Canvas(10, 12));
        $pager->handle('mouse-left:5,10');                    // the bar's bottom row: the end
        $this->assertSame(90, $pager->top());
        $pager->handle('mouse-drag-left:7,1');                // dragged to the top, off the column: still dragging
        $this->assertSame(0, $pager->top());
        $pager->handle('mouse-left:2,5');                     // a press elsewhere ends it
        $pager->handle('mouse-drag-left:5,10');
        $this->assertSame(0, $pager->top());
        $pager->handle('down');
        $this->assertSame(1, $pager->top());
    }

    public function testMenuAsAListMovesOnLettersAndPicksOnlyOnEnter(): void
    {
        $menu = new Menu(0, 0, ['apple', 'banana', 'avocado']);
        $menu->hotkeys = false;
        $this->assertSame([null, null], $this->keys($menu, 'a', 'a'));
        $this->assertSame(0, $menu->selected());            // apple, avocado, round to apple
        $this->assertSame([null, 2], $this->keys($menu, 'end', 'enter'));
    }

    public function testDropdownPicksFromItsList(): void
    {
        $d = new Dropdown(0, 0, 10, ['300', '1200', '2400']);
        $this->assertSame('300', $d->text());
        $this->assertSame([false, false, true], $this->keys($d, 'enter', 'down', 'enter'));
        $this->assertSame('1200', $d->text());
        $this->assertSame(1, $d->selected());
        $this->keys($d, 'space', 'down', 'esc');           // esc: nothing picked
        $this->assertSame('1200', $d->text());
        $this->assertFalse($d->isOpen());
    }

    public function testComboBoxFiltersAndTakesItsOwnText(): void
    {
        $d = new Dropdown(0, 0, 12, ['Stockholm', 'Oslo', 'Stuttgart'], true);
        $this->keys($d, 's', 't', 'u');
        $c = new Canvas(12, 4);
        $d->draw($c);
        $this->assertSame(' Stuttgart', $this->row($c, 1));
        $this->assertSame('', $this->row($c, 2));          // only the match
        $this->assertSame([true], $this->keys($d, 'enter'));
        $this->assertSame('Stuttgart', $d->text());
        $this->keys($d, 'esc', 'B', 'e', 'r', 'n');        // esc clears, then no match
        $this->assertFalse($d->isOpen());
        $this->assertSame([true], $this->keys($d, 'enter'));
        $this->assertSame('Bern', $d->text());
        $this->assertNull($d->selected());
    }

    public function testFocusDrawsTheOpenDropdownOverLaterWidgetsAndClosesItOnTab(): void
    {
        $d = new Dropdown(0, 0, 8, ['aa', 'bb']);
        $ok = new Button(0, 1, 'OK');
        $f = new Focus([$d, $ok]);
        $f->handle('enter');
        $c = new Canvas(8, 3);
        $f->draw($c);
        $this->assertSame(' aa', $this->row($c, 1));       // the list, not [ OK ]
        $f->handle('tab');
        $f->draw($c = new Canvas(8, 3));
        $this->assertFalse($d->isOpen());
        $this->assertSame('[ OK ]', $this->row($c, 1));
        $f->handle('shift-tab');
        $this->assertSame([[$d, true]], [$this->keys($f, 'down', 'down', 'enter')[2]]);
        $this->assertSame($ok, $f->focused());              // a pick moves on
    }

    public function testNumberFieldStepsTypesAndStaysInRange(): void
    {
        $n = new NumberField(0, 0, 'N:', 0, 100, 50, 5);
        $this->assertSame([true, true], $this->keys($n, 'up', '+'));
        $this->assertSame(60, $n->value());
        $this->keys($n, 'pagedown');
        $this->assertSame(10, $n->value());
        $this->keys($n, '7', '7', '7', 'enter');         // three digits: 777, kept at 100
        $this->assertSame(100, $n->value());
        $this->keys($n, '4', 'backspace', '3', 'down');  // typed 3, then a step down
        $this->assertSame(0, $n->value());
    }

    public function testSliderMovesTheKnob(): void
    {
        $s = new Slider(0, 0, 11, 0, 100, 50, 10);
        $this->assertSame([true, false], $this->keys($s, 'right', 'up'));
        $this->keys($s, 'end');
        $c = new Canvas(11, 1);
        $s->draw($c);
        $this->assertSame('──────────■', $this->row($c, 0));
        $this->assertSame([false], $this->keys($s, 'right'));
    }

    public function testTabsSwitchAndMarkTheSelectedOne(): void
    {
        $t = new Tabs(0, 0, ['A', 'BB'], 8);
        $this->assertSame([1, 0, null], $this->keys($t, 'right', 'right', 'home'));
        $t->select(1);
        $c = new Canvas(8, 2);
        $t->draw($c);
        $this->assertSame(' A  BB', $this->row($c, 0));
        $this->assertSame('───▀▀▀▀─', $this->row($c, 1));
    }

    public function testFilePickerBrowsesAndNeverLeavesItsRoot(): void
    {
        $root = sys_get_temp_dir() . '/nitzer-fp-' . getmypid();
        @mkdir($root . '/sub', 0777, true);
        touch($root . '/a.ans');
        touch($root . '/b.txt');
        touch($root . '/sub/c.ans');
        @symlink(dirname($root), $root . '/out');            // a way out, which must not show
        try {
            $fp = new FilePicker(0, 0, 20, 6, $root);
            $c = new Canvas(20, 6);
            $fp->draw($c);
            $this->assertSame(['/', ' sub/', ' a.ans', ' b.txt'], [
                $this->row($c, 0), $this->row($c, 1), $this->row($c, 2), $this->row($c, 3)]);
            $this->keys($fp, 'left', 'backspace');             // already at the root
            $this->assertSame(realpath($root), $fp->dir());
            $this->assertSame([false, false, true], $this->keys($fp, 'enter', 'down', 'enter'));
            $this->assertSame(realpath($root) . '/sub/c.ans', $fp->path());
            $this->keys($fp, 'left');
            $fp->pattern = '*.{ans}';
            $fp->draw($c = new Canvas(20, 6));
            $this->assertSame(' sub/', $this->row($c, 1)); // back up, with sub highlighted
            $this->assertSame(' a.ans', $this->row($c, 2));
            $this->assertSame('', $this->row($c, 3));
            $this->expectException(\InvalidArgumentException::class);
            new FilePicker(0, 0, 20, 6, dirname($root), $root);
        } finally {
            @unlink($root . '/out');
            array_map('unlink', [$root . '/a.ans', $root . '/b.txt', $root . '/sub/c.ans']);
            rmdir($root . '/sub');
            rmdir($root);
        }
    }

    public function testDatePickerMovesByDayWeekAndMonth(): void
    {
        $d = new DatePicker(0, 0, new \DateTimeImmutable('2026-01-31'), 'd.m.Y');
        $this->assertSame('31.01.2026', $d->text());
        $this->keys($d, 'enter', 'pagedown');               // the end of February, not March 3
        $this->keys($d, 'left', 'down', 'esc');
        $this->assertSame('31.01.2026', $d->text());        // esc: nothing picked
        $this->assertSame([false, false, false, true], $this->keys($d, 'enter', 'pagedown', 'up', 'enter'));
        $this->assertSame('2026-02-21', $d->value()->format('Y-m-d'));
    }

    public function testDatePickerCalendarFollowsTheFirstDayOfTheWeek(): void
    {
        $d = new DatePicker(0, 0, new \DateTimeImmutable('2026-11-28'));
        $d->handle('enter');
        $c = new Canvas(22, 11);
        $d->draw($c);
        $this->assertSame('│<  November 2026   >│', $this->row($c, 2));     // < and >: a month back, on
        $this->assertSame('│Mo Tu We Th Fr Sa Su│', $this->row($c, 3));
        $this->assertSame('│                   1│', $this->row($c, 4)); // the 1st is a Sunday
        $d->firstDay = 7;
        $d->draw($c = new Canvas(22, 11));
        $this->assertSame('│Su Mo Tu We Th Fr Sa│', $this->row($c, 3));
        $this->assertSame('│ 1  2  3  4  5  6  7│', $this->row($c, 4));
    }

    public function testDatePickerTakesItsNamesFromTheLocale(): void
    {
        if (!class_exists(\IntlDateFormatter::class)) {
            $this->markTestSkipped('needs ext-intl');
        }
        $d = new DatePicker(0, 0, new \DateTimeImmutable('2026-11-28'), null, 'de_DE');
        $this->assertSame('28.11.26', $d->text());
        $this->assertSame('Januar', $d->months[0]);
        $this->assertSame(1, $d->firstDay);
        $this->assertSame(7, (new DatePicker(0, 0, null, null, 'en_US'))->firstDay);
    }
}
