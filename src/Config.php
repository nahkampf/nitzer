<?php

declare(strict_types=1);

namespace Nitzer;

/**
 * Immutable settings. Anything left out is auto-detected from the environment; anything set wins,
 * except that colors are capped by what the terminal profile can show (ansi = 16).
 *
 * Options: charset ('utf-8'|'cp437'|'auto'), colors (16|256|'truecolor'|'auto'), terminal ('ansi'|'xterm'|'auto'),
 * input ('auto'|'stty'|'readline' on a tty; 'telnet' or 'raw' on a network connection, see Terminal),
 * size ([cols, rows] = fixed, 'dynamic' or null = follow the terminal, resizes included),
 * ice (bool, ansi profile only), mouse (bool, default false: clicks and the wheel as keys, see Input),
 * baud (null = as fast as it goes, the default; or a line speed like 2400: all output is paced to it),
 * idle (null = no timeout, the default; or seconds without a key after which Input::poll() throws IdleTimeout),
 * paste (true|false|'auto': bracketed paste, a paste arriving as one 'paste:...' key; auto = on for xterm),
 * blink ('software' = Screen blinks cells to the background like DOS, 'native' = send SGR 5 and let the
 * terminal decide how it looks; line-oriented Ansi output is always native).
 *
 * 'auto' looks at $TERM, except on a connection (input 'telnet' or 'raw'): the server's $TERM says nothing about
 * the caller, so until the client names its terminal (telnet TTYPE, see Terminal::enter()) it is taken to be a
 * BBS client: ansi, 16 colors, cp437. charset 'auto' is cp437 only there, on a connection with the ansi profile;
 * everywhere else utf-8.
 */
final class Config
{
    private const KEYS = ['charset', 'colors', 'terminal', 'input', 'size', 'ice', 'blink', 'mouse', 'baud', 'idle',
        'paste'];
    private const XTERM_TERMS =
        '/^(xterm|screen|tmux|rxvt|alacritty|kitty|foot|wezterm|st$|st-|konsole|vte|gnome|iterm)/';

    private $terminal;
    private $colors;
    private $input;
    private $size;
    private $ice;
    private $blink;
    private $mouse;
    private $charset;
    private $baud;
    private $idle;
    private $paste;
    /** @var array the options as given, for withTerminalType() */
    private $options;

    /**
     * @param array      $options
     * @param array|null $env     ['TERM' => ..., 'COLORTERM' => ...]; defaults to the process environment
     */
    public function __construct(array $options = [], ?array $env = null)
    {
        if ($bad = array_diff(array_keys($options), self::KEYS)) {
            throw new \InvalidArgumentException('Unknown option(s): ' . implode(', ', $bad));
        }
        $this->options = $options;
        $remote = in_array(strtolower((string) ($options['input'] ?? '')), ['telnet', 'raw'], true);
        $env = $env ?? ($remote ? ['TERM' => '', 'COLORTERM' => '']
            : ['TERM' => (string) getenv('TERM'), 'COLORTERM' => (string) getenv('COLORTERM')]);
        $o = $options + [
            'charset' => 'auto', 'colors' => 'auto', 'terminal' => 'auto',
            'input' => 'auto', 'size' => null, 'ice' => false, 'blink' => 'software', 'mouse' => false,
            'baud' => null, 'idle' => null, 'paste' => 'auto',
        ];

        $this->terminal = self::pick($o['terminal'], ['ansi', 'xterm'], 'terminal', function () use ($env) {
            return $env['COLORTERM'] !== '' || preg_match(self::XTERM_TERMS, $env['TERM']) ? 'xterm' : 'ansi';
        });
        $this->input = self::pick($o['input'], ['auto', 'stty', 'readline', 'telnet', 'raw'], 'input', function () {
            return 'auto';
        });
        $colors = self::pick($o['colors'], ['16', '256', 'truecolor', '24bit'], 'colors', function () use ($env) {
            if (in_array(strtolower($env['COLORTERM']), ['truecolor', '24bit'], true)) {
                return 'truecolor';
            }

            return strpos($env['TERM'], '256color') !== false ? '256' : '16';
        });
        $depth = $colors === '16' ? Color::DEPTH_16 : ($colors === '256' ? Color::DEPTH_256 : Color::DEPTH_TRUE);
        $this->colors = $this->terminal === 'ansi' ? min($depth, Color::DEPTH_16) : $depth;

        $size = $o['size'] === 'dynamic' ? null : $o['size'];
        if ($size !== null && !(is_array($size) && count($size) === 2 && min($size) >= 1)) {
            throw new \InvalidArgumentException("size must be [cols, rows] with positive integers, or 'dynamic'");
        }
        $this->size = $size === null ? null : [(int) $size[0], (int) $size[1]];
        $this->ice = (bool) $o['ice'];
        $this->mouse = (bool) $o['mouse'];
        if ($o['baud'] !== null && (!is_numeric($o['baud']) || (int) $o['baud'] < 1)) {
            throw new \InvalidArgumentException('baud must be a positive number (bits per second), or null');
        }
        $this->baud = $o['baud'] === null ? null : (int) $o['baud'];
        if ($o['idle'] !== null && (!is_numeric($o['idle']) || (float) $o['idle'] <= 0)) {
            throw new \InvalidArgumentException('idle must be a number of seconds above 0, or null');
        }
        $this->idle = $o['idle'] === null ? null : (float) $o['idle'];
        $this->paste = $o['paste'] === 'auto' ? $this->terminal === 'xterm' : (bool) $o['paste'];
        $this->charset = self::pick($o['charset'], ['utf-8', 'cp437'], 'charset', function () use ($remote) {
            return $remote && $this->terminal === 'ansi' ? 'cp437' : 'utf-8';
        });
        $this->blink = self::pick($o['blink'], ['software', 'native'], 'blink', function () {
            return 'software';
        });
    }

    /**
     * The same options, with 'auto' ones decided again for this terminal type (what a telnet client reported:
     * 'xterm-256color', 'ANSI', 'syncterm'). Options that were set stay as they are.
     */
    public function withTerminalType(string $type): self
    {
        return new self($this->options, ['TERM' => strtolower($type), 'COLORTERM' => '']);
    }

    /** The authentic look: ansi profile, 16 colors, 80x25. */
    public static function bbs(array $options = []): self
    {
        return new self($options + ['terminal' => 'ansi', 'colors' => 16, 'size' => [80, 25]]);
    }

    /** 'ansi' or 'xterm' */
    public function terminal(): string
    {
        return $this->terminal;
    }

    /** Effective color depth: a Color::DEPTH_* value. */
    public function colors(): int
    {
        return $this->colors;
    }

    /** @return int|null the line speed output is paced to (8N1: baud / 10 bytes a second), null = no pacing */
    public function baud(): ?int
    {
        return $this->baud;
    }

    /** Bracketed paste asked for in full-screen mode: a paste arrives as one key, its Enters not pressed. */
    public function paste(): bool
    {
        return $this->paste;
    }

    /** @return float|null seconds without a key before Input::poll() throws IdleTimeout; null = never */
    public function idle(): ?float
    {
        return $this->idle;
    }

    /** 'utf-8' or 'cp437': how characters are sent (Nitzer itself works in UTF-8 throughout) */
    public function charset(): string
    {
        return $this->charset;
    }

    /** 'auto', 'stty', 'readline', 'telnet' or 'raw' */
    public function input(): string
    {
        return $this->input;
    }

    /** @return int[]|null [cols, rows] when fixed, null = dynamic (detected, and followed when it changes) */
    public function size(): ?array
    {
        return $this->size;
    }

    public function ice(): bool
    {
        return $this->ice;
    }

    /** Mouse reports asked for in full-screen mode (xterm's protocol; also SyncTERM and most terminals today). */
    public function mouse(): bool
    {
        return $this->mouse;
    }

    /** 'software' or 'native' */
    public function blink(): string
    {
        return $this->blink;
    }

    private static function pick($value, array $allowed, string $name, callable $auto): string
    {
        $value = strtolower((string) $value);
        if ($value === 'auto' && !in_array('auto', $allowed, true)) {
            return $auto();
        }
        if (!in_array($value, $allowed, true)) {
            throw new \InvalidArgumentException("Invalid $name: '$value'");
        }

        return $value;
    }
}
