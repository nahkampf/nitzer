<?php

declare(strict_types=1);

namespace Nitzer\Tests;

use Nitzer\Ansi;
use Nitzer\Color;
use Nitzer\Config;
use PHPUnit\Framework\TestCase;

final class AnsiTest extends TestCase
{
    private function ansi(array $options): Ansi
    {
        return new Ansi(new Config($options, ['TERM' => '', 'COLORTERM' => '']));
    }

    public function testPlainReset(): void
    {
        $this->assertSame("\e[0m", $this->ansi([])->sgr());
    }

    public function testDosNumberedColorsGetTheirEscapeCodes(): void
    {
        $a = $this->ansi(['terminal' => 'ansi']);
        $this->assertSame("\e[0;34;41m", $a->sgr(Color::ansi(Color::BLUE), Color::ansi(Color::RED)));
        $this->assertSame("\e[0;1;33;46m", $a->sgr(Color::ansi(Color::YELLOW), Color::ansi(Color::CYAN)));
        $this->assertSame("\e[0;33m", $a->sgr(Color::ansi(Color::BROWN)));
        $x = $this->ansi(['terminal' => 'xterm', 'colors' => 16]);
        $this->assertSame("\e[0;93;104m", $x->sgr(Color::ansi(Color::YELLOW), Color::ansi(Color::LIGHT_BLUE)));
    }

    public function testAnsiProfileBrightFgIsBold(): void
    {
        $a = $this->ansi(['terminal' => 'ansi']);
        $this->assertSame("\e[0;1;32m", $a->sgr(Color::ansi(Color::LIGHT_GREEN)));
    }

    public function testAnsiProfileClampsBrightBackground(): void
    {
        $a = $this->ansi(['terminal' => 'ansi']);
        $this->assertSame("\e[0;37;44m", $a->sgr(Color::ansi(Color::LIGHT_GRAY), Color::ansi(Color::LIGHT_BLUE)));
    }

    public function testAnsiProfileKeepsRealBlinkWithoutIce(): void
    {
        $a = $this->ansi(['terminal' => 'ansi']);
        $this->assertSame("\e[0;5;37m", $a->sgr(Color::ansi(Color::LIGHT_GRAY), null, Ansi::BLINK));
    }

    public function testDimItalicStrikeOnXtermOnly(): void
    {
        $all = Ansi::DIM | Ansi::ITALIC | Ansi::STRIKE | Ansi::UNDERLINE;
        $this->assertSame("\e[0;2;3;4;9m", $this->ansi(['terminal' => 'xterm'])->sgr(null, null, $all));
        $this->assertSame("\e[0;4m", $this->ansi(['terminal' => 'ansi'])->sgr(null, null, $all)); // BBS: left out
        $markup = new \Nitzer\Markup($this->ansi(['terminal' => 'xterm']));
        $this->assertSame("\e[0;3mx\e[0;3;9my\e[0;9mz", $markup->parse('@@italic@@x@@strike@@y@@/italic@@z'));
    }

    public function testNativeBlinkAttribute(): void
    {
        $this->assertSame("\e[0;5m", $this->ansi(['terminal' => 'xterm'])->sgr(null, null, Ansi::BLINK_NATIVE));
        // under iCE the blink bit is a background color, so there is nothing left to blink
        $ice = $this->ansi(['terminal' => 'ansi', 'ice' => true]);
        $this->assertSame("\e[0m", $ice->sgr(null, null, Ansi::BLINK_NATIVE));
    }

    public function testIceTurnsBlinkBitIntoBrightBackground(): void
    {
        $a = $this->ansi(['terminal' => 'ansi', 'ice' => true]);
        $this->assertSame("\e[0;5;37;44m", $a->sgr(Color::ansi(Color::LIGHT_GRAY), Color::ansi(Color::LIGHT_BLUE)));
        // real blink is unavailable, and a dark background stays dark
        $this->assertSame(
            "\e[0;37;44m",
            $a->sgr(Color::ansi(Color::LIGHT_GRAY), Color::ansi(Color::BLUE), Ansi::BLINK)
        );
    }

    public function testXtermUsesBrightCodesAndIgnoresIce(): void
    {
        $a = $this->ansi(['terminal' => 'xterm', 'colors' => 16, 'ice' => true]);
        $this->assertSame("\e[0;92;104m", $a->sgr(Color::ansi(Color::LIGHT_GREEN), Color::ansi(Color::LIGHT_BLUE)));
        $this->assertSame("\e[0;5m", $a->sgr(null, null, Ansi::BLINK));
    }

    public function testExtendedColorsAndDowngrade(): void
    {
        $x = $this->ansi(['terminal' => 'xterm', 'colors' => 'truecolor']);
        $this->assertSame("\e[0;38;2;1;2;3;48;5;196m", $x->sgr(Color::rgb(1, 2, 3), Color::xterm(196)));
        $x256 = $this->ansi(['terminal' => 'xterm', 'colors' => 256]);
        $this->assertSame("\e[0;38;5;196m", $x256->sgr(Color::rgb(255, 0, 0)));
        $a = $this->ansi(['terminal' => 'ansi']);
        $this->assertSame("\e[0;1;31m", $a->sgr(Color::rgb(255, 0, 0)));
        $this->assertSame("\e[0;31m", $a->sgr(Color::rgb(128, 0, 0)));
    }
}
