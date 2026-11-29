<?php

declare(strict_types=1);

namespace Nitzer;

/**
 * Text with @@tags@@ for colors, attributes and the cursor, turned into terminal sequences:
 *
 *   $s = (new Markup($ansi))->parse('@@reset@@Hello! @@fg:15@@this is white, @@bg:1@@now on blue@@reset@@');
 *   $console->write($s);                       // or $console->parse(...) with the console's own settings
 *   (new Markup())->draw($canvas, $text, 2, 3); // or onto a Canvas
 *
 * Tags (names are case-insensitive):
 *   fg:N  bg:N     N is 0-15 (the 16 classic colors, DOS order: 1 blue, 4 red, 14 yellow, 15 white), a name
 *                  (black, blue, green, cyan, red, magenta, brown, light_gray, dark_gray, light_blue,
 *                  light_green, light_cyan, light_red, light_magenta, yellow, white), 16-255 (xterm-256),
 *                  #rrggbb (truecolor), or default (the terminal's own)
 *   bold  underline  reverse  blink  nblink      on; /bold etc. turns one off again
 *   dim  italic  strike                          the same, xterm profile only (left out on the ansi one)
 *                  blink is the terminal's (SGR 5); nblink is Nitzer's own, drawn by Screen on a Canvas (in a
 *                  string it can only fall back to SGR 5)
 *   reset          everything back to the default (SGR 0)
 *   cls            reset, clear the screen, cursor home
 *   eraseeol       erase to the end of the line
 *   up down left right [:N]   move the cursor N cells (default 1)
 *   bol eol        start / end of the line
 *   ctl ctr cbl cbr            the corners (top left, top right, bottom left, bottom right)
 *   locate:R,C     row R, column C (1-based)
 *   savedec restoredec savesco restoresco      save / restore the cursor (DEC: ESC 7/8, also the colors;
 *                  SCO: CSI s/u)
 *   hidecursor showcursor
 *   br             a new line
 *   @@@@           a literal @@
 * A tag has no spaces in it. Anything between @@ and @@ that is not a tag stays in the text as it is.
 *
 * The string depends on the Ansi's settings (terminal profile, color depth, iCE), so parse with the Ansi of the
 * terminal it will be written to. Every color or attribute tag sends the whole style again (each SGR starts
 * with a reset), so the tags add up: a bg tag keeps the fg.
 *
 * On a Canvas the drawing position plays the cursor: $x, $y is the top left (row 1, column 1 for locate, where
 * bol and br return to); eol and the corners use the canvas edges. Cursor show/hide does nothing there.
 * ponytail: text runs off the right edge instead of wrapping, and every character takes one cell.
 */
final class Markup
{
    private const NAMES = [
        'black' => 0, 'blue' => 1, 'green' => 2, 'cyan' => 3, 'red' => 4, 'magenta' => 5, 'brown' => 6,
        'light_gray' => 7, 'dark_gray' => 8, 'light_blue' => 9, 'light_green' => 10, 'light_cyan' => 11,
        'light_red' => 12, 'light_magenta' => 13, 'yellow' => 14, 'white' => 15,
    ];
    private const ATTRS = [
        'bold' => Ansi::BOLD, 'underline' => Ansi::UNDERLINE, 'reverse' => Ansi::REVERSE, 'dim' => Ansi::DIM,
        'italic' => Ansi::ITALIC, 'strike' => Ansi::STRIKE,
        'blink' => Ansi::BLINK_NATIVE, 'nblink' => Ansi::BLINK,
    ];
    private const MOVES = ['up' => 'A', 'down' => 'B', 'right' => 'C', 'left' => 'D'];
    private const PLAIN = ['reset', 'cls', 'eraseeol', 'bol', 'eol', 'ctl', 'ctr', 'cbl', 'cbr', 'savedec',
        'restoredec', 'savesco', 'restoresco', 'hidecursor', 'showcursor', 'br'];

    private $ansi;

    public function __construct(?Ansi $ansi = null)
    {
        $this->ansi = $ansi ?? new Ansi();
    }

    /** The text with its tags turned into escape sequences, ready to write to a terminal. */
    public function parse(string $text): string
    {
        $style = $saved = [null, null, 0];
        $out = '';
        foreach (self::tokens($text) as $t) {
            if (is_string($t)) {
                $out .= $t;
                continue;
            }
            [$name, $arg] = $t;
            if ($name === 'fg' || $name === 'bg' || $name === 'on' || $name === 'off') {
                $style = self::restyle($style, $name, $arg);
                $out .= $this->ansi->sgr(...$style);
            } elseif ($name === 'reset' || $name === 'cls') {
                $style = [null, null, 0];
                $out .= $name === 'cls' ? $this->ansi->clearScreen() : $this->ansi->reset();
            } elseif ($name === 'savedec' || $name === 'restoredec') {
                $name === 'savedec' ? $saved = $style : $style = $saved; // ESC 7/8 keep the colors too
                $out .= $name === 'savedec' ? $this->ansi->saveDec() : $this->ansi->restoreDec();
            } else {
                $out .= $this->cursor($name, $arg);
            }
        }

        return $out;
    }

    /** Draw the text onto a Canvas from $x, $y, with the colors and cursor moves of its tags. */
    public function draw(Canvas $c, string $text, int $x = 0, int $y = 0): void
    {
        $style = [null, null, 0];
        $at = [$x, $y];
        $saves = [];
        $right = $c->width() - 1;
        $bottom = $c->height() - 1;
        foreach (self::tokens($text) as $t) {
            if (is_string($t)) {
                foreach (Text::chars($t) as $ch) {
                    if ($ch === "\n" || $ch === "\r") {
                        $at = [$x, $at[1] + ($ch === "\n" ? 1 : 0)];
                        continue;
                    }
                    $c->put($at[0]++, $at[1], $ch, ...$style);
                }
                continue;
            }
            [$name, $arg] = $t;
            if ($name === 'fg' || $name === 'bg' || $name === 'on' || $name === 'off') {
                $style = self::restyle($style, $name, $arg);
            } elseif ($name === 'reset') {
                $style = [null, null, 0];
            } elseif ($name === 'cls') {
                $style = [null, null, 0];
                $c->clear();
                $at = [$x, $y];
            } elseif ($name === 'eraseeol') {
                $c->fill($at[0], $at[1], $right - $at[0] + 1, 1, ' ', $style[0], $style[1]);
            } elseif (isset(self::MOVES[$name])) {
                $n = (int) $arg;
                $at = [
                    max($x, min($right, $at[0] + ($name === 'right' ? $n : ($name === 'left' ? -$n : 0)))),
                    max($y, min($bottom, $at[1] + ($name === 'down' ? $n : ($name === 'up' ? -$n : 0)))),
                ];
            } elseif ($name === 'locate') {
                $at = [min($right, $x + $arg[1] - 1), min($bottom, $y + $arg[0] - 1)];
            } elseif ($name === 'savedec' || $name === 'savesco') {
                $saves[$name] = [$at, $style];
            } elseif ($name === 'restoredec' || $name === 'restoresco') {
                $key = $name === 'restoredec' ? 'savedec' : 'savesco';
                [$at, $kept] = $saves[$key] ?? [[$x, $y], $style];
                $style = $name === 'restoredec' ? $kept : $style; // only DEC keeps the colors
            } else {
                $corners = [
                    'bol' => [$x, $at[1]], 'eol' => [$right, $at[1]], 'br' => [$x, $at[1] + 1],
                    'ctl' => [$x, $y], 'ctr' => [$right, $y], 'cbl' => [$x, $bottom], 'cbr' => [$right, $bottom],
                ];
                $at = $corners[$name] ?? $at; // hidecursor, showcursor: nothing to do on a Canvas
            }
        }
    }

    /** The escape sequence for a cursor or screen tag. */
    private function cursor(string $name, $arg): string
    {
        if (isset(self::MOVES[$name])) {
            return $this->ansi->cursorMove((int) $arg, self::MOVES[$name]);
        }
        $corner = ['ctl' => [1, 1], 'ctr' => [1, 999], 'cbl' => [999, 1], 'cbr' => [999, 999]];
        if ($name === 'locate' || isset($corner[$name])) {
            [$row, $col] = $corner[$name] ?? $arg;

            return $this->ansi->moveTo($col, $row); // moveTo takes the column first
        }
        $plain = [
            'eraseeol' => $this->ansi->eraseEol(), 'bol' => "\r", 'eol' => "\r" . $this->ansi->cursorMove(999, 'C'),
            'savesco' => $this->ansi->saveSco(), 'restoresco' => $this->ansi->restoreSco(),
            'hidecursor' => $this->ansi->cursorHide(), 'showcursor' => $this->ansi->cursorShow(), 'br' => "\n",
        ];

        return $plain[$name];
    }

    /**
     * @param array{0: ?Color, 1: ?Color, 2: int} $style
     * @param mixed $arg a Color or null for fg/bg, an attribute bit for on/off
     */
    private static function restyle(array $style, string $name, $arg): array
    {
        if ($name === 'fg' || $name === 'bg') {
            $style[$name === 'fg' ? 0 : 1] = $arg;
        } else {
            $bit = (int) $arg;
            $style[2] = $name === 'on' ? $style[2] | $bit : $style[2] & ~$bit;
        }

        return $style;
    }

    /**
     * The text split into plain strings and tags [name, argument]; unknown tags stay text.
     *
     * @return array<int, string|array{0: string, 1: mixed}>
     */
    private static function tokens(string $text): array
    {
        $parts = preg_split('/@@([^@\s]*)@@/', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$text];
        $tokens = [];
        foreach ($parts as $i => $part) {
            $tag = $i % 2 === 1 ? self::tag($part) : null;
            if ($i % 2 === 0 || $tag === null) {
                $part = $i % 2 === 0 ? $part : '@@' . $part . '@@';
                $last = count($tokens) - 1;
                if ($last >= 0 && is_string($tokens[$last])) {
                    $tokens[$last] .= $part;
                } elseif ($part !== '') {
                    $tokens[] = $part;
                }
                continue;
            }
            $tokens[] = $tag;
        }

        return $tokens;
    }

    /** @return array{0: string, 1: mixed}|string|null a tag, '@@' for @@@@, or null when it is not a tag */
    private static function tag(string $body)
    {
        if ($body === '') {
            return '@@';
        }
        $parts = explode(':', strtolower($body), 2);
        [$name, $arg] = [$parts[0], $parts[1] ?? null];
        if (($name === 'fg' || $name === 'bg') && $arg !== null) {
            $color = self::color($arg);

            return $color === false ? null : [$name, $color];
        }
        if ($arg === null && isset(self::ATTRS[$name])) {
            return ['on', self::ATTRS[$name]];
        }
        if ($arg === null && $name[0] === '/' && isset(self::ATTRS[substr($name, 1)])) {
            return ['off', self::ATTRS[substr($name, 1)]];
        }
        if (isset(self::MOVES[$name])) {
            return $arg === null ? [$name, 1] : (ctype_digit($arg) ? [$name, (int) $arg] : null);
        }
        if ($name === 'locate' && $arg !== null && preg_match('/^(\d+),(\d+)$/', $arg, $m) === 1) {
            return [$name, [max(1, (int) $m[1]), max(1, (int) $m[2])]];
        }
        if ($arg === null && in_array($name, self::PLAIN, true)) {
            return [$name, null];
        }

        return null;
    }

    /** @return Color|null|false a color, null for the terminal default, false when it is not a color */
    private static function color(string $s)
    {
        if ($s === 'default') {
            return null;
        }
        if (isset(self::NAMES[$s])) {
            return Color::ansi(self::NAMES[$s]);
        }
        if (ctype_digit($s) && (int) $s <= 255) {
            return (int) $s < 16 ? Color::ansi((int) $s) : Color::xterm((int) $s);
        }
        if (preg_match('/^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/', $s, $m) === 1) {
            return Color::rgb((int) hexdec($m[1]), (int) hexdec($m[2]), (int) hexdec($m[3]));
        }

        return false;
    }
}
