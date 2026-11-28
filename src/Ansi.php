<?php

declare(strict_types=1);

namespace Nitzer;

/**
 * The one place escape sequences are built. Used directly for line-oriented output
 * (echo $ansi->wrap('OK', Color::ansi(Color::GREEN))) and by Screen for full-screen.
 *
 * In the ansi profile bold means bright foreground, so BOLD and bright fg are the same thing.
 */
final class Ansi
{
    public const BOLD = 1;
    public const UNDERLINE = 2;
    public const BLINK = 4;
    public const REVERSE = 8;
    /** Always SGR 5, however it looks on this terminal. BLINK follows Config::blink() (software by default). */
    public const BLINK_NATIVE = 16;

    private const ATTR_CODES = [self::BOLD => 1, self::UNDERLINE => 4, self::BLINK => 5, self::REVERSE => 7];

    private $config;

    public function __construct(?Config $config = null)
    {
        $this->config = $config ?? new Config();
    }

    /** Full style from scratch (always starts with a reset, so ANSI.SYS-level terminals stay correct). */
    public function sgr(?Color $fg = null, ?Color $bg = null, int $attrs = 0): string
    {
        $xterm = $this->config->terminal() === 'xterm';
        $depth = $this->config->colors();
        $ice = !$xterm && $this->config->ice();
        if ($attrs & self::BLINK_NATIVE) {
            $attrs = ($attrs & ~self::BLINK_NATIVE) | self::BLINK; // Screen has already taken software blink out
        }
        if ($ice) {
            $attrs &= ~self::BLINK; // iCE: the blink bit is the 16th background color
        }
        $p = [];
        $bgp = [];

        if ($bg !== null) {
            $c = $bg->downgrade($depth);
            if ($c->kind() !== Color::DEPTH_16) {
                $bgp[] = self::extended(48, $c);
            } elseif ($c->sgrIndex() < 8) {
                $bgp[] = 40 + $c->sgrIndex();
            } elseif ($xterm) {
                $bgp[] = 92 + $c->sgrIndex();
            } else {
                $bgp[] = 32 + $c->sgrIndex();    // bright bg clamps to the dark twin...
                $attrs |= $ice ? self::BLINK : 0; // ...unless iCE turns it bright via the blink bit
            }
        }
        if ($fg !== null) {
            $c = $fg->downgrade($depth);
            if ($c->kind() !== Color::DEPTH_16) {
                $p[] = self::extended(38, $c);
            } elseif ($c->sgrIndex() < 8) {
                $p[] = 30 + $c->sgrIndex();
            } elseif ($xterm) {
                $p[] = 82 + $c->sgrIndex();
            } else {
                $p[] = 22 + $c->sgrIndex();
                $attrs |= self::BOLD;
            }
        }
        $codes = [0];
        foreach (self::ATTR_CODES as $bit => $code) {
            if ($attrs & $bit) {
                $codes[] = $code;
            }
        }

        return "\e[" . implode(';', array_merge($codes, $p, $bgp)) . 'm';
    }

    public function reset(): string
    {
        return "\e[0m";
    }

    /** Styled text that resets afterwards. */
    public function wrap(string $text, ?Color $fg = null, ?Color $bg = null, int $attrs = 0): string
    {
        return $this->sgr($fg, $bg, $attrs) . $text . "\e[0m";
    }

    /** 1-based column and row. */
    public function moveTo(int $col, int $row): string
    {
        return "\e[{$row};{$col}H";
    }

    /**
     * Move the cursor $count cells: $dir is 'A' up, 'B' down, 'C' right, 'D' left. A count below 1 gives nothing
     * (CSI 0A would move one). Moves stop at the screen edge.
     */
    public function cursorMove(int $count, string $dir): string
    {
        return $count > 0 ? "\e[{$count}{$dir}" : '';
    }

    /** Reset, erase the screen, cursor home (reset first: an erase takes the current background). */
    public function clearScreen(): string
    {
        return "\e[0m\e[2J\e[H";
    }

    /** Erase from the cursor to the end of the line. */
    public function eraseEol(): string
    {
        return "\e[K";
    }

    /** Save the cursor position, DEC style (ESC 7; also saves the colors). xterm and most VT terminals. */
    public function saveDec(): string
    {
        return "\e7";
    }

    public function restoreDec(): string
    {
        return "\e8";
    }

    /** Save the cursor position, SCO style (CSI s). ANSI.SYS, BBS clients and most xterms. */
    public function saveSco(): string
    {
        return "\e[s";
    }

    public function restoreSco(): string
    {
        return "\e[u";
    }

    public function altScreenOn(): string
    {
        return $this->config->terminal() === 'xterm' ? "\e[?1049h" : '';
    }

    public function altScreenOff(): string
    {
        return $this->config->terminal() === 'xterm' ? "\e[?1049l" : '';
    }

    public function cursorHide(): string
    {
        return "\e[?25l";
    }

    public function cursorShow(): string
    {
        return "\e[?25h";
    }

    private static function extended(int $base, Color $c): string
    {
        if ($c->kind() === Color::DEPTH_256) {
            return "$base;5;" . $c->value();
        }
        [$r, $g, $b] = $c->toRgb();

        return "$base;2;$r;$g;$b";
    }
}
