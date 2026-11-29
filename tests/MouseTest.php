<?php

declare(strict_types=1);

namespace Nitzer\Tests;

use Nitzer\Canvas;
use Nitzer\Widget\Button;
use Nitzer\Widget\Choices;
use Nitzer\Widget\DatePicker;
use Nitzer\Widget\Dropdown;
use Nitzer\Widget\Focus;
use Nitzer\Widget\HorizontalLightbar;
use Nitzer\Widget\Menu;
use Nitzer\Widget\MenuBar;
use Nitzer\Widget\MessageBox;
use Nitzer\Widget\NumberField;
use Nitzer\Widget\Prompt;
use Nitzer\Widget\Scrollbar;
use Nitzer\Widget\Slider;
use Nitzer\Widget\Tabs;
use Nitzer\Widget\TextArea;
use Nitzer\Widget\Tree;
use PHPUnit\Framework\TestCase;

/** Clicks and drags: the keys Input makes of them ('mouse-left:x,y', 'mouse-drag-left:x,y'), handed to widgets. */
final class MouseTest extends TestCase
{
    private function click(int $x, int $y): string
    {
        return "mouse-left:$x,$y";
    }

    public function testButtonsMenusAndLightbars(): void
    {
        $ok = new Button(2, 1, 'OK');                            // [ OK ] at 2..7
        $this->assertSame([true, false, false], [$ok->handle($this->click(7, 1)), $ok->handle($this->click(8, 1)),
            $ok->handle('mouse-right:3,1')]);

        $menu = new Menu(0, 0, ['Read', 'Post', 'Quit']);
        $this->assertSame(1, $menu->handle($this->click(3, 1)));  // a menu picks at once
        $list = new Menu(0, 0, ['a', 'b', 'c']);
        $list->hotkeys = false;
        $this->assertNull($list->handle($this->click(1, 2)));     // a list highlights first
        $this->assertSame(2, $list->selected());
        $this->assertSame(2, $list->handle($this->click(1, 2)));  // and picks on the second click

        $long = new Menu(0, 0, array_map('strval', range(1, 20)), 5);
        $long->scrollbar = new Scrollbar();                       // its column: 4
        $long->handle($this->click(4, 0));
        $long->handle('mouse-drag-left:9,4');                     // dragged to the bottom, off the column
        $this->assertSame(19, $long->selected());

        $bar = new HorizontalLightbar(0, 0, ['Yes', 'No']);       // Yes at 0..2, No at 4..5
        $this->assertSame([1, null], [$bar->handle($this->click(5, 0)), $bar->handle($this->click(3, 0))]);
    }

    public function testChoicesTabsSliderNumberAndText(): void
    {
        $boxes = new Choices(0, 0, ['Ansi', 'Avatar']);
        $this->assertTrue($boxes->handle($this->click(5, 1)));    // on the label
        $this->assertSame([1], $boxes->checked());

        $tabs = new Tabs(0, 0, ['A', 'BB']);                      // ' A ' 0..2, ' BB ' 3..6
        $this->assertSame([1, null], [$tabs->handle($this->click(4, 0)), $tabs->handle($this->click(5, 0))]);

        $slider = new Slider(0, 0, 11, 0, 100, 0, 10);
        $this->assertTrue($slider->handle($this->click(5, 0)));
        $this->assertSame(50, $slider->value());
        $slider->handle('mouse-drag-left:10,3');                  // dragged on, off its row
        $this->assertSame(100, $slider->value());

        $n = new NumberField(0, 0, 'N:', 0, 99, 5);               // 'N:' then a space, the field 3..4, ▲ 5, ▼ 6
        $this->assertSame([true, true, true], [$n->handle($this->click(5, 0)), $n->handle($this->click(5, 0)),
            $n->handle($this->click(6, 0))]);
        $this->assertSame(6, $n->value());

        $p = new Prompt(0, 0, 'Name:', 10);                       // the field from 6
        foreach (str_split('hello') as $k) {
            $p->handle($k);
        }
        $p->handle($this->click(7, 0));                           // between h and e
        $p->handle('X');
        $this->assertSame('hXello', $p->text());

        $t = new TextArea(0, 0, 10, 3, 'ctrl-d', "one\ntwo");
        $t->handle($this->click(1, 0));
        $this->assertSame([0, 1], $t->cursor());
    }

    public function testDropdownAndDatePickerOpenAndPick(): void
    {
        $d = new Dropdown(0, 0, 8, ['aa', 'bb', 'cc']);
        $d->handle($this->click(3, 0));                           // the field: open
        $c = new Canvas(10, 5);
        $d->draw($c);
        $this->assertTrue($d->isOpen());
        $this->assertTrue($d->handle($this->click(2, 3)));        // cc
        $this->assertSame('cc', $d->text());
        $d->handle($this->click(3, 0));
        $d->handle($this->click(9, 4));                           // somewhere else: closed, nothing picked
        $this->assertSame([false, 'cc'], [$d->isOpen(), $d->text()]);

        $date = new DatePicker(0, 0, new \DateTimeImmutable('2026-11-28'));
        $date->handle($this->click(2, 0));
        $date->draw($c = new Canvas(30, 12));                     // November 2026 starts on a Sunday: row 1, col 6
        $this->assertTrue($date->handle($this->click(2, 5)));     // the second row, Monday: the 2nd
        $this->assertSame('2026-11-02', $date->value()->format('Y-m-d'));
        $date->handle($this->click(2, 0));
        $date->draw($c);
        $date->handle($this->click(20, 2));                       // > : December
        $date->draw($c);
        $this->assertFalse($date->handle($this->click(2, 4)));    // December 2026 starts on a Tuesday: Mo is blank
        $this->assertTrue($date->handle($this->click(5, 4)));     // Tu: the 1st
        $this->assertSame('2026-12-01', $date->value()->format('Y-m-d'));
    }

    public function testTreeMenuBarAndMessageBox(): void
    {
        $tree = new Tree(0, 0, 20, 5, ['Files' => ['a.txt'], 'Log off']);
        $tree->draw(new Canvas(20, 5));
        $this->assertFalse($tree->handle($this->click(0, 0)));   // on the ▸ marker: opens at once
        $tree->draw(new Canvas(20, 5));
        $this->assertFalse($tree->handle($this->click(5, 1)));   // a.txt: focused
        $this->assertTrue($tree->handle($this->click(5, 1)));    // again: picked
        $this->assertSame(['Files', 0], $tree->selectedId());

        $bar = new MenuBar(0, 0, ['File' => ['New', 'Exit'], 'Help']);  // ' File ' 0..5, ' Help ' 6..11
        $this->assertNull($bar->handle($this->click(2, 0)));     // opens File
        $bar->draw(new Canvas(30, 6));
        $this->assertSame('File/Exit', $bar->handle($this->click(3, 3)));
        $this->assertSame('Help', $bar->handle($this->click(8, 0)));

        $box = new MessageBox('Quit?', 'Really?', ['Yes', 'No']);
        $box->draw($c = new Canvas(40, 12));
        $row = -1;
        for ($y = 0; $y < 12 && $row < 0; $y++) {
            for ($x = 0; $x < 40; $x++) {
                if ($c->cell($x, $y)[0] === 'N' && $c->cell($x + 1, $y)[0] === 'o') {
                    $row = $y;
                    $this->assertSame(1, $box->handle($this->click($x, $y)));
                    break;
                }
            }
        }
        $this->assertGreaterThan(0, $row);
    }

    public function testFocusGivesTheClickedWidgetTheFocusAndTheClick(): void
    {
        $name = new Prompt(0, 0, 'Name:', 10);
        $ok = new Button(0, 2, 'OK');
        $d = new Dropdown(0, 1, 8, ['aa', 'bb']);
        $form = new Focus([$name, $d, $ok]);
        $this->assertSame([$ok, true], $form->handle($this->click(2, 2)));  // focused, and pressed
        $this->assertSame($ok, $form->focused());
        $form->handle($this->click(3, 1));                        // the dropdown: focused and opened
        $form->draw(new Canvas(20, 5));
        $this->assertTrue($d->isOpen());
        $this->assertSame([$d, true], $form->handle($this->click(2, 3)));    // its list lies over the button
        $this->assertSame('bb', $d->text());
        $this->assertSame($d, $form->focused());                  // a click pick stays (only enter moves on)
        $this->assertNull($form->handle($this->click(15, 4)));    // nothing there: the focus stays too
        $this->assertSame($d, $form->focused());
    }
}
