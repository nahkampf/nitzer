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
    /** Fainter text (SGR 2). xterm profile only, like ITALIC and STRIKE: left out on the ansi one. */
    public const DIM = 32;
    /** SGR 3. Most xterm-type terminals; the Linux console shows a color instead. */
    public const ITALIC = 64;
    /** Struck through (SGR 9). */
    public const STRIKE = 128;
    /** What BBS clients don't have: taken out on the ansi profile. */
    private const XTERM_ONLY = self::DIM | self::ITALIC | self::STRIKE;

    private const ATTR_CODES = [
        self::BOLD => 1, self::DIM => 2, self::ITALIC => 3, self::UNDERLINE => 4, self::BLINK => 5, self::REVERSE => 7,
        self::STRIKE => 9,
    ];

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
        if (!$xterm) {
            $attrs &= ~self::XTERM_ONLY; // a BBS client would show them as something else, or garbage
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

    /** Ask for mouse reports: presses, releases and drags, in the SGR form. Terminal::mouse() sends it. */
    public function mouseOn(): string
    {
        return "\e[?1000h\e[?1002h\e[?1006h";
    }

    public function mouseOff(): string
    {
        return "\e[?1006l\e[?1002l\e[?1000l";
    }

    /** Bracketed paste: the terminal marks a paste with ESC[200~ and ESC[201~. Terminal::enter() sends it. */
    public function pasteOn(): string
    {
        return "\e[?2004h";
    }

    public function pasteOff(): string
    {
        return "\e[?2004l";
    }

    /**
     * Set the window (and tab) title, OSC 2. Nothing on the ansi profile. Control characters are taken out.
     * Terminal::title() also puts the old title back afterwards.
     */
    public function title(string $title): string
    {
        return $this->config->terminal() === 'xterm' ? "\e]2;" . self::clean($title) . "\e\\" : '';
    }

    /** Save the title on the terminal's title stack (xterm, VTE, kitty, WezTerm, foot; others ignore it). */
    public function titlePush(): string
    {
        return $this->config->terminal() === 'xterm' ? "\e[22;0t" : '';
    }

    /** Put the title saved by titlePush() back. */
    public function titlePop(): string
    {
        return $this->config->terminal() === 'xterm' ? "\e[23;0t" : '';
    }

    /**
     * Synchronized output (DEC mode 2026): the terminal holds what follows and draws it in one go at syncEnd(), so
     * a frame never shows half drawn. Terminals without it ignore it. Nothing on the ansi profile. Screen::flush()
     * sends it around every frame.
     */
    public function syncStart(): string
    {
        return $this->config->terminal() === 'xterm' ? "\e[?2026h" : '';
    }

    public function syncEnd(): string
    {
        return $this->config->terminal() === 'xterm' ? "\e[?2026l" : '';
    }

    /**
     * $text as a clickable link to $url (OSC 8: most xterm-type terminals; others show the text and ignore the
     * rest). On the ansi profile, just $text: BBS clients would print the sequence.
     */
    public function link(string $url, string $text): string
    {
        return $this->linkStart($url) . $text . $this->linkStart('');
    }

    /** Start a link to $url ('' ends it): what follows is the link text. Nothing on the ansi profile. */
    public function linkStart(string $url): string
    {
        return $this->config->terminal() === 'xterm' ? "\e]8;;" . self::clean($url) . "\e\\" : '';
    }

    /**
     * Put $text on the clipboard of the user's machine (OSC 52; iTerm2, kitty, WezTerm, Windows Terminal, foot,
     * tmux with set-clipboard on, xterm with allowWindowOps). Works over ssh and telnet too, since the terminal
     * does it. Nothing on the ansi profile, and no answer either way: a terminal that doesn't do it ignores it.
     */
    public function clipboard(string $text): string
    {
        return $this->config->terminal() === 'xterm' ? "\e]52;c;" . base64_encode($text) . "\e\\" : '';
    }

    /** Control characters out (they could end the sequence early and start another one). */
    private static function clean(string $s): string
    {
        return (string) preg_replace('/\p{Cc}/u', '', $s);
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
