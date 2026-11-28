<?php

declare(strict_types=1);

namespace Nitzer\Tests;

use Nitzer\Canvas;
use Nitzer\Color;
use Nitzer\Widget\HorizontalLightbar;
use Nitzer\Widget\MenuBar;
use PHPUnit\Framework\TestCase;

final class MenuBarTest extends TestCase
{
    private function bar(): MenuBar
    {
        return new MenuBar(0, 0, [
            'File' => ['New', 'Open', '-', 'Exit'],
            'Edit' => ['Undo', 'Redo'],
            'Help',
        ]);
    }

    /** The first $cells cells of a row as text (cells, not bytes: the frames are multi-byte). */
    private function row(Canvas $c, int $y, ?int $cells = null): string
    {
        $s = '';
        for ($x = 0; $x < ($cells ?? $c->width()); $x++) {
            $s .= $c->cell($x, $y)[0];
        }

        return $s;
    }

    public function testPlainLabelsMoveWrapAndActivate(): void
    {
        $m = new MenuBar(0, 0, ['File', 'Edit', 'Help']);
        $this->assertNull($m->handle('right'));
        $this->assertSame(1, $m->selected());
        $m->handle('right');
        $m->handle('right'); // wraps
        $this->assertSame(0, $m->selected());
        $m->handle('left');
        $this->assertSame(2, $m->selected());
        $this->assertSame('Help', $m->handle('enter'));
        $this->assertSame('Edit', $m->handle('e')); // hotkey activates a plain label
        $this->assertNull($m->handle('down')); // nothing to fold out
        $this->assertFalse($m->isOpen());
    }

    public function testEnterOrDownOpensADropdownAndEnterActivates(): void
    {
        $m = $this->bar();
        $this->assertNull($m->handle('enter'));
        $this->assertTrue($m->isOpen());
        $this->assertNull($m->handle('down'));   // New -> Open
        $this->assertNull($m->handle('down'));   // Open -> (separator skipped) -> Exit
        $this->assertSame('File/Exit', $m->handle('enter'));
        $this->assertFalse($m->isOpen());
        $this->assertNull($m->handle('down')); // opens again from the closed bar
        $this->assertTrue($m->isOpen());
        $this->assertSame('File/New', $m->handle('enter'));
    }

    public function testDropdownNavigationHotkeysAndEscape(): void
    {
        $m = $this->bar();
        $m->handle('f'); // top-level hotkey opens a dropdown instead of activating
        $this->assertTrue($m->isOpen());
        $m->handle('up'); // wraps from New to Exit, skipping the separator
        $this->assertSame('File/Exit', $m->handle('enter'));
        $m->handle('f');
        $m->handle('end');
        $m->handle('home');
        $this->assertSame('File/Open', $m->handle('o')); // letter in the dropdown activates
        $m->handle('f');
        $this->assertNull($m->handle('esc'));
        $this->assertFalse($m->isOpen());
        $this->assertSame(0, $m->selected()); // esc keeps the label selected
    }

    public function testLeftRightSwitchDropdownsAndCloseOnPlainLabels(): void
    {
        $m = $this->bar();
        $m->handle('enter');
        $m->handle('right');
        $this->assertSame(1, $m->selected());
        $this->assertTrue($m->isOpen()); // stays open on Edit
        $this->assertSame('Edit/Undo', $m->handle('enter'));
        $m->handle('enter');
        $m->handle('right'); // Help has no submenu: the dropdown closes
        $this->assertSame(2, $m->selected());
        $this->assertFalse($m->isOpen());
        $m->handle('right'); // wraps to File
        $m->handle('enter');
        $m->handle('left'); // wraps back to Help
        $this->assertFalse($m->isOpen());
    }

    public function testDrawsTheBarAndTheDropdownWithSeparator(): void
    {
        $m = $this->bar();
        $c = new Canvas(30, 8);
        $m->draw($c);
        $this->assertSame(' File  Edit  Help ', $this->row($c, 0, 18));
        $this->assertSame('                              ', $this->row($c, 1)); // closed: nothing below
        $m->handle('enter');
        $c->clear();
        $m->draw($c);
        $this->assertSame('┌──────┐', $this->row($c, 1, 8));
        $this->assertSame('│ New  │', $this->row($c, 2, 8));
        $this->assertSame('│ Open │', $this->row($c, 3, 8));
        $this->assertSame('├──────┤', $this->row($c, 4, 8)); // the separator
        $this->assertSame('│ Exit │', $this->row($c, 5, 8));
        $this->assertNotNull($c->cell(2, 2)[2]); // the highlighted entry
        $this->assertNotSame($c->cell(2, 2)[2], $c->cell(2, 3)[2]);
        $this->assertSame(['N', 'e'], [$c->cell(2, 2)[0], $c->cell(3, 2)[0]]);
    }

    public function testDropdownStaysOnTheCanvasAndHasAShadow(): void
    {
        $m = new MenuBar(16, 0, ['Wide' => ['Some long entry']]);
        $c = new Canvas(24, 5);
        $m->handle('enter');
        $m->draw($c);
        // 15 chars + 4 = 19 wide, plus a 2-cell shadow, so it slides left to x = 24 - 19 - 2 = 3
        $this->assertSame('┌', $c->cell(3, 1)[0]);
        $this->assertEquals(Color::ansi(Color::DARK_GRAY), $c->cell(23, 3)[1]); // shadow cell
        $m->shadow = false;
        $c->clear();
        $m->draw($c);
        $this->assertSame('┌', $c->cell(5, 1)[0]); // without the shadow it sits closer to the edge
    }

    public function testStyleAndColorsAreChangeable(): void
    {
        $m = $this->bar();
        $m->style = 'double';
        $m->dropBg = Color::ansi(Color::RED);
        $m->handle('enter');
        $c = new Canvas(20, 8);
        $m->draw($c);
        $this->assertSame('╔', $c->cell(0, 1)[0]);
        $this->assertSame('╟', $c->cell(0, 4)[0]);
        $this->assertSame($m->dropBg, $c->cell(0, 1)[2]);
    }

    public function testNeedsItems(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new MenuBar(0, 0, []);
    }

    public function testHorizontalLightbar(): void
    {
        $fg = Color::ansi(Color::LIGHT_GRAY);
        $bg = Color::ansi(Color::BLACK);
        $afg = Color::ansi(Color::BLACK);
        $abg = Color::ansi(Color::LIGHT_GRAY);
        $bar = new HorizontalLightbar(1, 0, ['Yes', 'No', 'Cancel'], $fg, $bg, $afg, $abg, 2);
        $this->assertSame(3 + 2 + 2 + 2 + 6, $bar->width());
        $c = new Canvas(20, 1);
        $bar->draw($c);
        $this->assertSame(' Yes  No  Cancel    ', $this->row($c, 0)); // strings next to each other, gap 2
        $this->assertSame([$afg, $abg], [$c->cell(1, 0)[1], $c->cell(1, 0)[2]]);       // active string
        $this->assertSame([$fg, $bg], [$c->cell(6, 0)[1], $c->cell(6, 0)[2]]);         // another one
        $this->assertNull($c->cell(4, 0)[2]);                                           // the gap isn't drawn
        $this->assertNull($bar->handle('right'));
        $c->clear();
        $bar->draw($c);
        $this->assertSame($abg, $c->cell(6, 0)[2]);
        $this->assertSame($bg, $c->cell(1, 0)[2]);
        $bar->handle('right');
        $bar->handle('right'); // wraps
        $this->assertSame(0, $bar->selected());
        $this->assertSame(2, $bar->handle('c'));
        $this->assertSame(1, $bar->handle('n'));
        $this->assertSame(1, $bar->handle('enter'));
        $this->assertNull($bar->handle('x'));
        $this->assertSame('Cancel', $bar->label(2));
    }

    public function testHorizontalLightbarDefaultsAndValidation(): void
    {
        $bar = new HorizontalLightbar(0, 0, ['a', 'b']);
        $this->assertNull($bar->fg);
        $this->assertEquals(Color::ansi(Color::WHITE), $bar->activeFg);
        $this->assertEquals(Color::ansi(Color::BLUE), $bar->activeBg);
        $this->expectException(\InvalidArgumentException::class);
        new HorizontalLightbar(0, 0, []);
    }
}
