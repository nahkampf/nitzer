<?php

declare(strict_types=1);

namespace Nitzer\Tests;

use Nitzer\Canvas;
use Nitzer\Color;
use Nitzer\Widget\MessageBox;
use PHPUnit\Framework\TestCase;

final class BoxTest extends TestCase
{
    /** @return string[] the glyphs of row $y */
    private function row(Canvas $c, int $y): array
    {
        $out = [];
        for ($x = 0; $x < $c->width(); $x++) {
            $out[] = $c->cell($x, $y)[0];
        }

        return $out;
    }

    public function testStylesAreListed(): void
    {
        $this->assertSame(['single', 'double', 'block', 'solid', 'turbo'], Canvas::styles());
    }

    public function testBlockAndSolidFrames(): void
    {
        $c = new Canvas(5, 3);
        $c->box(0, 0, 5, 3, 'block');
        $this->assertSame(['▛', '▀', '▀', '▀', '▜'], $this->row($c, 0));
        $this->assertSame(['▌', ' ', ' ', ' ', '▐'], $this->row($c, 1));
        $this->assertSame(['▙', '▄', '▄', '▄', '▟'], $this->row($c, 2));
        $c->box(0, 0, 5, 3, 'solid');
        $this->assertSame(['█', '█', '█', '█', '█'], $this->row($c, 2));
    }

    public function testTurboVisionWindow(): void
    {
        $c = new Canvas(20, 3);
        $c->box(0, 0, 20, 3, 'turbo', null, null, 0, 'Win');
        $this->assertSame('╔═[■]══ Win ═══[↑]═╗', implode('', $this->row($c, 0)));
        $this->assertSame('╚', $c->cell(0, 2)[0]);
        $this->assertSame('┘', $c->cell(19, 2)[0]); // the resize corner
    }

    public function testTurboDecorationsNeedRoom(): void
    {
        $c = new Canvas(10, 3);
        $c->box(0, 0, 10, 3, 'turbo');
        $this->assertSame('╔════════╗', implode('', $this->row($c, 0)));
    }

    public function testTitleIsTruncatedToTheEdge(): void
    {
        $c = new Canvas(8, 3);
        $c->box(0, 0, 8, 3, 'single', null, null, 0, 'abcdefghij');
        $this->assertSame('┌─ ab ─┐', implode('', $this->row($c, 0)));
    }

    public function testUnknownStyleThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new Canvas(5, 3))->box(0, 0, 5, 3, 'fancy');
    }

    public function testShadowColors(): void
    {
        $c = new Canvas(4, 1);
        $c->text(0, 0, 'abcd', Color::ansi(Color::WHITE));
        $c->shadow(0, 0, 2, 1);
        $this->assertEquals(Color::ansi(Color::DARK_GRAY), $c->cell(0, 0)[1]);
        $this->assertEquals(Color::ansi(Color::BLACK), $c->cell(1, 0)[2]);
        $c->shadow(2, 0, 5, 1, Color::ansi(Color::BLACK), Color::ansi(Color::RED)); // clipped at the edge
        $this->assertSame('c', $c->cell(2, 0)[0]);
        $this->assertEquals(Color::ansi(Color::RED), $c->cell(3, 0)[2]);
    }

    public function testMessageBoxColorsStyleAndShadowAreChangeable(): void
    {
        $b = new MessageBox('T', 'hello, this dialog is wide enough for turbo', ['OK']);
        $b->bg = Color::ansi(Color::RED);
        $b->style = 'turbo';
        $c = new Canvas(40, 12);
        $b->draw($c);
        $cells = $c->cells();
        $h = array_values(array_filter($cells, function (array $cell): bool {
            return $cell[0] === 'h';
        }));
        $this->assertEquals(Color::ansi(Color::RED), $h[0][2]);
        $this->assertContains('■', array_column($cells, 0)); // turbo close box
        $dim = function (array $cells): int {
            return count(array_filter($cells, function (array $cell): bool {
                return $cell[1] == Color::ansi(Color::DARK_GRAY);
            }));
        };
        $this->assertGreaterThan(0, $dim($cells));
        $b->shadow = false;
        $c->clear();
        $b->draw($c);
        $this->assertSame(0, $dim($c->cells()));
    }
}
