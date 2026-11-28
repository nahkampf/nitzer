<?php

declare(strict_types=1);

namespace Nitzer;

/**
 * Immutable settings. Anything left out is auto-detected from the environment; anything set wins,
 * except that colors are capped by what the terminal profile can show (ansi = 16).
 *
 * Options: charset ('utf-8'), colors (16|256|'truecolor'|'auto'), terminal ('ansi'|'xterm'|'auto'),
 * input ('auto'|'stty'|'readline'), size ([cols, rows]|null for auto), ice (bool, ansi profile only),
 * blink ('software' = Screen blinks cells to the background like DOS, 'native' = send SGR 5 and let the
 * terminal decide how it looks; line-oriented Ansi output is always native).
 */
final class Config
{
    private const KEYS = ['charset', 'colors', 'terminal', 'input', 'size', 'ice', 'blink'];
    private const XTERM_TERMS =
        '/^(xterm|screen|tmux|rxvt|alacritty|kitty|foot|wezterm|st$|st-|konsole|vte|gnome|iterm)/';

    private $terminal;
    private $colors;
    private $input;
    private $size;
    private $ice;
    private $blink;

    /**
     * @param array      $options
     * @param array|null $env     ['TERM' => ..., 'COLORTERM' => ...]; defaults to the process environment
     */
    public function __construct(array $options = [], ?array $env = null)
    {
        if ($bad = array_diff(array_keys($options), self::KEYS)) {
            throw new \InvalidArgumentException('Unknown option(s): ' . implode(', ', $bad));
        }
        $env = $env ?? ['TERM' => (string) getenv('TERM'), 'COLORTERM' => (string) getenv('COLORTERM')];
        $o = $options + [
            'charset' => 'utf-8', 'colors' => 'auto', 'terminal' => 'auto',
            'input' => 'auto', 'size' => null, 'ice' => false, 'blink' => 'software',
        ];

        // ponytail: utf-8 only, add 'cp437' byte output when raw BBS/serial targets matter.
        if (strtolower((string) $o['charset']) !== 'utf-8') {
            throw new \InvalidArgumentException('Only the utf-8 charset is supported so far');
        }
        $this->terminal = self::pick($o['terminal'], ['ansi', 'xterm'], 'terminal', function () use ($env) {
            return $env['COLORTERM'] !== '' || preg_match(self::XTERM_TERMS, $env['TERM']) ? 'xterm' : 'ansi';
        });
        $this->input = self::pick($o['input'], ['auto', 'stty', 'readline'], 'input', function () {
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

        $size = $o['size'];
        if ($size !== null && !(is_array($size) && count($size) === 2 && min($size) >= 1)) {
            throw new \InvalidArgumentException('size must be [cols, rows] with positive integers');
        }
        $this->size = $size === null ? null : [(int) $size[0], (int) $size[1]];
        $this->ice = (bool) $o['ice'];
        $this->blink = self::pick($o['blink'], ['software', 'native'], 'blink', function () {
            return 'software';
        });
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

    /** 'auto', 'stty' or 'readline' */
    public function input(): string
    {
        return $this->input;
    }

    /** @return int[]|null [cols, rows], null = detect */
    public function size(): ?array
    {
        return $this->size;
    }

    public function ice(): bool
    {
        return $this->ice;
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
