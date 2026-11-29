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
        $this->assertNull((new Config(['size' => 'dynamic']))->size());
        $this->assertNull((new Config())->size());
    }

    public function testCharsetIsCp437OnlyForAnAnsiClientOnAConnection(): void
    {
        $this->assertSame('utf-8', (new Config([], ['TERM' => 'ansi', 'COLORTERM' => '']))->charset());  // a tty
        $this->assertSame('cp437', (new Config(['input' => 'raw']))->charset());   // a caller, type unknown
        $this->assertSame('cp437', Config::bbs(['input' => 'telnet'])->charset());
        $this->assertSame('utf-8', (new Config(['input' => 'raw', 'charset' => 'utf-8']))->charset());
        $later = (new Config(['input' => 'telnet', 'blink' => 'native']))->withTerminalType('xterm-256color');
        $this->assertSame(['xterm', 'utf-8', 'native'], [$later->terminal(), $later->charset(), $later->blink()]);
        $kept = Config::bbs(['input' => 'telnet'])->withTerminalType('xterm');   // terminal was set: it stays ansi
        $this->assertSame('cp437', $kept->charset());
    }

    public function testBadOptionsThrow(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Config(['colour' => 16]);
    }
}
