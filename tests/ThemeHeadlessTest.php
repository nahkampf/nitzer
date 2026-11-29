<?php

declare(strict_types=1);

namespace Nitzer\Tests;

use Nitzer\Canvas;
use Nitzer\Color;
use Nitzer\Headless;
use Nitzer\Theme;
use Nitzer\Widget\Button;
use Nitzer\Widget\Menu;
use Nitzer\Widget\Prompt;
use Nitzer\Widget\SearchList;
use PHPUnit\Framework\TestCase;

/** Themes, and running a screen headless. */
final class ThemeHeadlessTest extends TestCase
{
    public function testThemeSetsByNameAndByClassAndInside(): void
    {
        $menu = new Menu(0, 0, ['One', 'Two']);
        $search = new SearchList(0, 0, 20, 5, ['One']);
        $prompt = new Prompt(0, 0, 'Name:', 10);
        $ok = new Button(0, 0, 'OK');
        $red = Color::ansi(Color::RED);
        $cyan = Color::ansi(Color::CYAN);
        (new Theme(['selBg' => $red, 'fg' => $cyan, 'Prompt.fg' => $red, 'trackFg' => $red, 'none' => $red]))
            ->apply($menu, $prompt, $ok, $search);
        $this->assertSame([$red, $cyan, $red, $cyan], [$menu->selBg, $menu->fg, $prompt->fg, $ok->fg]);
        $this->assertNotNull($search->scrollbar);
        $this->assertSame($red, $search->scrollbar->trackFg);        // the SearchList's own Scrollbar

        $fresh = new SearchList(0, 0, 20, 5, ['One']);
        $before = Theme::of($fresh);
        $this->assertArrayHasKey('Scrollbar.thumbFg', $before->colors());
        $this->assertArrayHasKey('SearchList.bg', $before->colors());      // null: the terminal's own
        $b = Theme::borland()->with(['Button.bg' => null]);
        $b->apply($ok, $prompt, $fresh);
        $this->assertNull($ok->bg);
        $this->assertEquals([Color::ansi(Color::WHITE), Color::ansi(Color::BLUE)], [$prompt->fg, $prompt->bg]);
        $this->assertNotNull($fresh->bg);
        $before->apply($fresh);                                          // and back
        $this->assertNull($fresh->bg);
        $this->assertNotNull($fresh->scrollbar);
        $this->assertEquals(Color::ansi(Color::LIGHT_GRAY), $fresh->scrollbar->thumbFg);
    }

    public function testHeadlessRunsATickWithKeys(): void
    {
        $menu = new Menu(2, 1, ['Read mail', 'Write mail', '漢字 Quit']);
        $picked = null;
        $tick = function (float $dt, array $keys, Canvas $c) use ($menu, &$picked) {
            foreach ($keys as $k) {
                $picked = $menu->handle($k) ?? $picked;
            }
            $c->clear();
            $menu->draw($c);
            $c->text(2, 5, $picked === null ? 'Pick one' : "Picked $picked");

            return $picked !== 2;
        };
        $h = new Headless(30, 8);
        $this->assertFalse($h->run($tick, 'down', 'enter'));
        $this->assertSame('  Picked 1', $h->line(5));
        $this->assertStringContainsString('Write mail', $h->text());
        $this->assertSame([3, 2], $h->find('Write mail'));          // the Menu pads items by one
        $this->assertSame([8, 3], $h->find('Quit'));                  // after two wide characters: cells, not bytes
        $this->assertNull($h->find('Delete'));
        $this->assertSame('W', $h->cell(3, 2)[0]);
        $this->assertStringContainsString("\e[", $h->output());       // it did send escape sequences

        [$x, $y] = $h->find('Quit') ?? [0, 0];
        $this->assertTrue($h->run($tick, "mouse-left:$x,$y", 'down'));   // stops at the click: 'down' never comes
        $this->assertSame(2, $picked);
    }
}
