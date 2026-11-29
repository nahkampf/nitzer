<?php

declare(strict_types=1);

namespace Nitzer\Tests;

use Nitzer\Canvas;
use Nitzer\Color;
use Nitzer\Widget\Button;
use Nitzer\Widget\Choices;
use Nitzer\Widget\Focus;
use Nitzer\Widget\MaskedField;
use Nitzer\Widget\Menu;
use Nitzer\Widget\Prompt;
use PHPUnit\Framework\TestCase;

final class FocusTest extends TestCase
{
    private function keys(Focus $f, string ...$keys): ?array
    {
        $last = null;
        foreach ($keys as $k) {
            $last = $f->handle($k);
        }

        return $last;
    }

    public function testTabMovesAroundAndOnlyTheFocusedWidgetIsActive(): void
    {
        $a = new Button(0, 0, 'A');
        $b = new Button(6, 0, 'B');
        $c = new Button(12, 0, 'C');
        $f = new Focus([$a, $b, $c]);
        $this->assertSame($a, $f->focused());
        $this->keys($f, 'tab', 'tab');
        $this->assertSame($c, $f->focused());
        $this->keys($f, 'tab');
        $this->assertSame($a, $f->focused());               // around to the start
        $this->keys($f, 'shift-tab');
        $this->assertSame($c, $f->focused());               // and back to the end
        $f->draw(new Canvas(20, 1));
        $this->assertSame([false, false, true], [$a->active, $b->active, $c->active]);
    }

    public function testKeysGoToTheFocusedWidgetWhichReportsBack(): void
    {
        $ok = new Button(0, 0, 'OK');
        $menu = new Menu(0, 1, ['One', 'Two']);
        $f = new Focus([$menu, $ok]);
        $this->assertSame([$menu, 1], $this->keys($f, 'down', 'enter')); // down stays in the menu
        $this->assertNull($this->keys($f, 'tab', 'x'));
        $this->assertSame([$ok, true], $f->handle('space'));
        $f->draw(new Canvas(20, 3));
        $this->assertFalse($menu->active);
    }

    public function testSingleLineFieldsMoveOnEnterAndUpDown(): void
    {
        $name = new Prompt(0, 0, 'Name:', 10);
        $pass = new Prompt(0, 1, 'Pass:', 10);
        $date = new MaskedField(0, 2, 'Date:', MaskedField::DATE);
        $pick = new Choices(0, 3, ['Yes', 'No'], false);
        $f = new Focus([$name, $pass, $date, $pick]);
        $this->assertSame([$name, true], $this->keys($f, 'b', 'o', 'b', 'enter'));
        $this->assertSame($pass, $f->focused());              // enter moved on, and was reported
        $this->keys($f, 'x', 'up');
        $this->assertSame($name, $f->focused());
        $this->assertSame(['bob', 'x'], [$name->text(), $pass->text()]);
        $this->keys($f, 'down', 'down', '2', 'enter');
        $this->assertSame($date, $f->focused());              // incomplete: enter refused, no move
        $this->keys($f, 'down', 'down');
        $this->assertSame($pick, $f->focused());              // up/down belong to Choices now
        $this->assertSame(1, $pick->focus());
    }

    public function testTabRunsThroughGroupsInOrder(): void
    {
        [$a, $b, $c, $d] = [new Button(0, 0, 'A'), new Button(0, 1, 'B'), new Button(0, 2, 'C'), new Button(0, 3, 'D')];
        $f = new Focus([$a, new Focus([$b, $c]), $d]);
        $seen = [];
        for ($i = 0; $i < 5; $i++) {
            $seen[] = $f->focused()->label;
            $f->handle('tab');
        }
        $this->assertSame(['A', 'B', 'C', 'D', 'A'], $seen);   // five tabs: on B now
        $this->keys($f, 'shift-tab', 'shift-tab');
        $this->assertSame($d, $f->focused());                 // back around the start to the end
        $this->keys($f, 'shift-tab');
        $this->assertSame($c, $f->focused());                 // into the group from its end
        $this->assertTrue($f->focus($b));
        $this->assertSame($b, $f->focused());
        $f->draw(new Canvas(10, 4));
        $this->assertSame([false, true, false, false], [$a->active, $b->active, $c->active, $d->active]);
    }

    public function testDisabledWidgetsAndGroupsAreSkipped(): void
    {
        [$a, $b, $c, $d] = [new Button(0, 0, 'A'), new Button(0, 1, 'B'), new Button(0, 2, 'C'), new Button(0, 3, 'D')];
        $group = new Focus([$b, $c]);
        $f = new Focus([$a, $group, $d]);
        $f->disable($a);
        $this->assertSame($b, $f->focused());                 // it had the focus: the next one has it now
        $f->disable($c);
        $this->keys($f, 'tab');
        $this->assertSame($d, $f->focused());
        $this->assertTrue($f->isDisabled($c));
        $this->assertFalse($f->focus($a));
        $f->disable($group);
        $this->keys($f, 'tab');
        $this->assertSame($d, $f->focused());                 // nothing else left
        $this->assertTrue($f->isDisabled($b));                // inside a disabled group
        $f->disable($d);
        $this->assertNull($f->focused());
        $this->assertNull($f->handle('enter'));
        $f->disable($a, false);
        $this->assertSame($a, $f->focused());
    }

    public function testDisabledWidgetsAreDrawnDimmed(): void
    {
        $ok = new Button(0, 0, 'OK');
        $no = new Button(0, 1, 'No');
        $f = new Focus([$ok, $no]);
        $f->disable($ok);
        $c = new Canvas(8, 2);
        $c->fill(0, 0, 8, 2, '.', null, Color::ansi(Color::RED));
        $f->draw($c);
        $gray = Color::ansi(Color::DARK_GRAY);
        $this->assertEquals(['O', $gray, null, 0], $c->cell(2, 0));        // dimmed, its own background
        $this->assertEquals(['.', null, Color::ansi(Color::RED), 0], $c->cell(7, 0)); // not drawn: untouched
        $this->assertEquals(Color::ansi(Color::WHITE), $c->cell(2, 1)[1]); // the focused one, as usual
    }
}
