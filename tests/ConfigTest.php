<?php

declare(strict_types=1);

namespace Nitzer\Tests;

use Nitzer\Color;
use Nitzer\Config;
use PHPUnit\Framework\TestCase;

final class ConfigTest extends TestCase
{
    public function testAutoDetection(): void
    {
        $c = new Config([], ['TERM' => 'xterm-256color', 'COLORTERM' => 'truecolor']);
        $this->assertSame('xterm', $c->terminal());
        $this->assertSame(Color::DEPTH_TRUE, $c->colors());

        $c = new Config([], ['TERM' => 'screen-256color', 'COLORTERM' => '']);
        $this->assertSame(Color::DEPTH_256, $c->colors());

        $c = new Config([], ['TERM' => 'linux', 'COLORTERM' => '']);
        $this->assertSame('ansi', $c->terminal());
        $this->assertSame(Color::DEPTH_16, $c->colors());
    }

    public function testExplicitWinsButAnsiCapsColors(): void
    {
        $env = ['TERM' => 'xterm-256color', 'COLORTERM' => 'truecolor'];
        $this->assertSame(Color::DEPTH_16, (new Config(['colors' => 16], $env))->colors());
        $this->assertSame(Color::DEPTH_16, (new Config(['terminal' => 'ansi'], $env))->colors());
        $this->assertSame(Color::DEPTH_256, (new Config(['colors' => 256, 'terminal' => 'xterm'], $env))->colors());
    }

    public function testBbsPreset(): void
    {
        $c = Config::bbs();
        $this->assertSame('ansi', $c->terminal());
        $this->assertSame([80, 25], $c->size());
        $this->assertFalse($c->ice());
    }

    public function testBadOptionsThrow(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Config(['colour' => 16]);
    }
}
