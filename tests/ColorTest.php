<?php

declare(strict_types=1);

namespace Nitzer\Tests;

use Nitzer\Color;
use PHPUnit\Framework\TestCase;

final class ColorTest extends TestCase
{
    public function testTheSixteenAreInDosOrder(): void
    {
        $this->assertSame([1, 2, 3, 4, 6, 9, 11, 12, 14], [Color::BLUE, Color::GREEN, Color::CYAN, Color::RED,
            Color::BROWN, Color::LIGHT_BLUE, Color::LIGHT_CYAN, Color::LIGHT_RED, Color::YELLOW]);
        $this->assertSame([0, 0, 0xAA], Color::ansi(1)->toRgb());          // 1 is blue
        $this->assertSame(4, Color::ansi(Color::BLUE)->sgrIndex());          // ...which ESC[34m draws
        $this->assertEquals(Color::ansi(Color::RED), Color::fromSgr(1));     // and ESC[31m is red
        $this->assertSame(Color::LIGHT_RED, Color::xterm(9)->downgrade(Color::DEPTH_16)->value()); // xterm order
        $this->assertSame(Color::YELLOW, Color::xterm(11)->downgrade(Color::DEPTH_16)->value());
        $this->assertSame([0xAA, 0, 0], Color::xterm(1)->toRgb());          // xterm indexes stay xterm's
    }

    public function testPaletteHasVgaValues(): void
    {
        $this->assertSame([0xAA, 0, 0], Color::ansi(Color::RED)->toRgb());
        $this->assertSame([0, 0, 0xAA], Color::ansi(Color::BLUE)->toRgb());
        $this->assertSame([0xAA, 0x55, 0], Color::ansi(Color::BROWN)->toRgb());
    }

    public function testXtermCubeAndGrays(): void
    {
        $this->assertSame([95, 0, 0], Color::xterm(52)->toRgb());
        $this->assertSame([255, 255, 255], Color::xterm(231)->toRgb());
        $this->assertSame([8, 8, 8], Color::xterm(232)->toRgb());
        $this->assertSame([238, 238, 238], Color::xterm(255)->toRgb());
    }

    public function testDowngrade(): void
    {
        $red = Color::rgb(255, 0, 0);
        $this->assertSame($red, $red->downgrade(Color::DEPTH_TRUE));
        $to16 = function (int $r, int $g, int $b): int {
            return Color::rgb($r, $g, $b)->downgrade(Color::DEPTH_16)->value();
        };
        $this->assertSame(Color::LIGHT_RED, $to16(255, 0, 0));
        $this->assertSame(Color::LIGHT_RED, $to16(255, 85, 85));
        $this->assertSame(Color::RED, $to16(128, 0, 0));
        $this->assertSame(Color::YELLOW, $to16(255, 255, 0));
        $this->assertSame(Color::DARK_GRAY, $to16(128, 128, 128));
        $this->assertSame(Color::LIGHT_GRAY, $to16(192, 192, 192));
        $this->assertSame(Color::LIGHT_GREEN, Color::xterm(10)->downgrade(Color::DEPTH_16)->value());
        $this->assertSame(196, $red->downgrade(Color::DEPTH_256)->value());
        $this->assertSame(Color::WHITE, Color::xterm(231)->downgrade(Color::DEPTH_16)->value());
        $this->assertSame(Color::BLACK, Color::rgb(10, 10, 10)->downgrade(Color::DEPTH_16)->value());
    }

    public function testRangeIsChecked(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Color::ansi(16);
    }
}
