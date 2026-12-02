<?php

declare(strict_types=1);

namespace Nitzer;

/**
 * Non-blocking keypresses. Keys are plain strings:
 *   printable characters as themselves ('a', 'A', 'é', '5'), 'space', 'enter', 'tab', 'backspace', 'esc',
 *   'up' 'down' 'left' 'right' 'home' 'end' 'insert' 'delete' 'pageup' 'pagedown', 'f1'..'f12',
 *   with modifier prefixes in this order: 'ctrl-', 'alt-', 'shift-' ('ctrl-c', 'alt-x', 'ctrl-shift-left',
 *   'shift-tab'). Anything unrecognized (unknown sequences) is dropped.
 *
 * With Config mouse on, a click is 'mouse-left:12,5' (or -middle, -right; 0-based column and row, like Canvas),
 * with the same modifier prefixes ('ctrl-mouse-left:12,5'). Moving with the button held gives a key for each
 * cell, 'mouse-drag-left:13,5'. Input::mouse() takes them apart. The wheel is plain 'up' / 'down' (and 'left' /
 * 'right'), so everything that scrolls with the keys scrolls with it.
 * ponytail: releases are dropped (a release would close "any key" screens); a drag ends at the next press.
 * A paste (Config paste, on for xterm) is one key: 'paste:' and the text, line breaks as "\n"; Input::paste()
 * gives the text, Input::typed() the keys that type it. Text fields insert it, so a pasted Enter submits nothing.
 *
 * With an idle timeout (Config idle, through Terminal::input()), poll() throws IdleTimeout once that long has
 * passed without a key; idle() and left() tell you in time to warn.
 *
 * Input is read as UTF-8, or as CP437 when the Terminal's Config charset is that; keys are UTF-8 either way.
 *
 * Needs Terminal::enter() first. Ctrl-C does not arrive as a key: it is a signal (restore needs ext-pcntl).
 */
final class Input
{
    private const ESC_WAIT = 0.025; // how long a lone ESC waits to see if it starts a sequence
    private const PASTE_MAX = 1048576; // a paste longer than this (its end marker lost?) is let go as it is

    private const CURSOR = ['A' => 'up', 'B' => 'down', 'C' => 'right', 'D' => 'left', 'H' => 'home', 'F' => 'end'];
    private const SS3 = ['P' => 'f1', 'Q' => 'f2', 'R' => 'f3', 'S' => 'f4'] + self::CURSOR;
    /** ANSI-BBS keys (SyncTERM, NetRunner, ANSI.SYS-era clients): CSI V/U page up/down, CSI K end. */
    private const BBS = ['V' => 'pageup', 'U' => 'pagedown', 'K' => 'end'];
    private const TILDE = [
        1 => 'home', 2 => 'insert', 3 => 'delete', 4 => 'end', 5 => 'pageup', 6 => 'pagedown', 7 => 'home',
        8 => 'end', 11 => 'f1', 12 => 'f2', 13 => 'f3', 14 => 'f4', 15 => 'f5', 17 => 'f6', 18 => 'f7',
        19 => 'f8', 20 => 'f9', 21 => 'f10', 23 => 'f11', 24 => 'f12',
    ];

    private $in;
    private $telnet;
    /** @var \Closure|null says whether the bytes are CP437; asked each time, as Terminal::enter() can change it */
    private $cp437;
    private $buf = '';
    /** @var float|null seconds without a key before poll() throws IdleTimeout */
    private $timeout;
    /** @var float when the last key came (or when listening started) */
    private $last;

    /**
     * On a network connection take Terminal::input(), which reads the terminal's stream with its telnet filter.
     *
     * @param resource|null $stream  defaults to STDIN
     * @param float|null    $timeout seconds without a key before poll() throws IdleTimeout; null = never
     * @param \Closure|null $cp437   returns true when the stream sends CP437 bytes; null = UTF-8
     */
    public function __construct($stream = null, ?Telnet $telnet = null, ?float $timeout = null, ?\Closure $cp437 = null)
    {
        $this->cp437 = $cp437;
        $this->in = $stream ?? STDIN;
        $this->telnet = $telnet;
        $this->timeout = $timeout;
        $this->last = microtime(true);
    }

    /** Seconds since the last key (or since listening started). */
    public function idle(): float
    {
        return microtime(true) - $this->last;
    }

    /** @return float|null seconds left before the idle timeout (0 when it has passed), null without one */
    public function left(): ?float
    {
        return $this->timeout === null ? null : max(0.0, $this->timeout - $this->idle());
    }

    /**
     * Wait up to $timeout seconds (null = until a key arrives) for input.
     *
     * @return string[] keys, possibly empty
     * @throws IdleTimeout when the idle timeout has passed without a key
     */
    public function poll(?float $timeout = 0.0): array
    {
        $this->fill($timeout);
        $cp437 = $this->cp437 !== null && ($this->cp437)();
        [$keys, $this->buf] = self::parse($this->buf, false, $cp437);
        if ($this->buf !== '') { // partial sequence: give the rest a moment to arrive
            $got = $this->fill(self::ESC_WAIT);
            [$more, $this->buf] = self::parse($this->buf, !$got, $cp437);
            $keys = array_merge($keys, $more);
        }
        if ($keys !== []) {
            $this->last = microtime(true);
        } elseif ($this->left() === 0.0) {
            throw new IdleTimeout('No key for ' . $this->timeout . ' seconds');
        }

        return $keys;
    }

    /** The character a key types ('a' => 'a', 'space' => ' '), or null for keys like 'up' or 'ctrl-c'. */
    public static function char(string $key): ?string
    {
        if ($key === 'space') {
            return ' ';
        }

        return preg_match('/^.$/su', $key) === 1 ? $key : null;
    }

    /**
     * A mouse key taken apart, or null for any other key.
     *
     * @return array{0: string, 1: int, 2: int, 3: string}|null
     *   [button with its modifier prefixes ('left', 'ctrl-right'), x, y, 'press' or 'drag']
     */
    public static function mouse(string $key): ?array
    {
        $re = '/^((?:ctrl-)?(?:alt-)?(?:shift-)?)mouse-(drag-)?(left|middle|right):(\d+),(\d+)$/';
        if (preg_match($re, $key, $m) !== 1) {
            return null;
        }

        return [$m[1] . $m[3], (int) $m[4], (int) $m[5], $m[2] === '' ? 'press' : 'drag'];
    }

    /** The text of a paste key, or null for any other key. */
    public static function paste(string $key): ?string
    {
        return strncmp($key, 'paste:', 6) === 0 ? (string) substr($key, 6) : null;
    }

    /**
     * The keys that type pasted text: characters as themselves, tabs as spaces, control characters left out, and
     * line breaks as 'enter' when $lines (a TextArea), else as spaces (a line never submits itself).
     *
     * @return string[]
     */
    public static function typed(string $text, bool $lines = false): array
    {
        $keys = [];
        foreach (self::chars($text) as $ch) {
            if ($ch === "\n") {
                $keys[] = $lines ? 'enter' : ' ';
            } elseif ($ch === "\t") {
                $keys[] = ' ';
            } elseif (preg_match('/^[\x00-\x1F\x7F]$/', $ch) !== 1) {
                $keys[] = $ch;
            }
        }

        return $keys;
    }

    /**
     * Pure parser. $final = no more bytes are coming, so a lone ESC is the Escape key.
     * $cp437 = bytes above 0x7F are CP437 characters, not UTF-8.
     *
     * @return array{0: string[], 1: string} keys and the unconsumed rest
     */
    public static function parse(string $buf, bool $final = false, bool $cp437 = false): array
    {
        $keys = [];
        $n = strlen($buf);
        $i = 0;
        while ($i < $n) {
            [$key, $used] = self::one($buf, $i, $final, $cp437);
            if ($used === 0) {
                break;
            }
            if ($key !== null) {
                $keys[] = $key;
            }
            $i += $used;
        }

        return [$keys, (string) substr($buf, $i)];
    }

    private function fill(?float $timeout): bool
    {
        $r = [$this->in];
        $w = $e = null;
        $sec = $timeout === null ? null : (int) $timeout;
        $usec = $timeout === null ? 0 : (int) (($timeout - (int) $timeout) * 1000000);
        if (@stream_select($r, $w, $e, $sec, $usec) < 1) {
            return false;
        }
        $d = fread($this->in, 8192); // big read: PHP's own buffer must not hold bytes select can't see
        if ($d === false || $d === '') {
            throw new \RuntimeException('Input closed');
        }
        $this->buf .= $this->telnet ? $this->telnet->filter($d) : $d;

        return true;
    }

    /** @return array{0: ?string, 1: int} key (null = nothing to report) and bytes used (0 = need more) */
    private static function one(string $b, int $i, bool $final, bool $cp437): array
    {
        $c = ord($b[$i]);
        $left = strlen($b) - $i;
        if ($c === 0x1b) {
            if ($left === 1) {
                return $final ? ['esc', 1] : [null, 0];
            }
            if ($b[$i + 1] === '[') {
                return self::csi($b, $i, $final, $cp437);
            }
            if ($b[$i + 1] === 'O') {
                if ($left < 3) {
                    return $final ? ['alt-O', 2] : [null, 0];
                }

                return [self::SS3[$b[$i + 2]] ?? null, 3];
            }
            [$key, $used] = self::one($b, $i + 1, $final, $cp437);
            if ($used === 0) {
                return $final ? ['esc', 1] : [null, 0];
            }

            return [$key === null ? null : 'alt-' . $key, $used + 1];
        }
        if ($c === 0x0d || $c === 0x0a) {
            // ponytail: CR LF split across two reads is two enters; raw connections send it in one piece
            return ['enter', $c === 0x0d && $left > 1 && $b[$i + 1] === "\n" ? 2 : 1];
        }
        if ($c === 0x09) {
            return ['tab', 1];
        }
        if ($c === 0x7f || $c === 0x08) {
            return ['backspace', 1];
        }
        if ($c === 0x20) {
            return ['space', 1];
        }
        if ($c === 0) {
            return ['ctrl-space', 1];
        }
        if ($c < 0x20) {
            return ['ctrl-' . chr($c < 0x1b ? $c + 96 : $c + 64), 1];
        }
        if ($c < 0x7f) {
            return [chr($c), 1];
        }
        if ($cp437) {
            return [Cp437::glyph($c), 1];
        }
        $len = $c >= 0xF0 && $c < 0xF8 ? 4 : ($c >= 0xE0 ? 3 : ($c >= 0xC0 ? 2 : 0));
        if ($len === 0 || $c >= 0xF8) {
            return [null, 1]; // stray continuation or invalid byte
        }
        if ($left < $len) {
            return $final ? [null, $left] : [null, 0];
        }
        $ch = substr($b, $i, $len);

        return [preg_match('//u', $ch) === 1 ? $ch : null, $len];
    }

    /** @return array{0: ?string, 1: int} */
    private static function csi(string $b, int $i, bool $final, bool $cp437): array
    {
        $n = strlen($b);
        $j = $i + 2;
        while ($j < $n && ord($b[$j]) >= 0x20 && ord($b[$j]) <= 0x3F) {
            $j++;
        }
        if ($j >= $n) {
            return $final ? ['esc', 1] : [null, 0];
        }
        $len = $j - $i + 1;
        $f = $b[$j];
        $params = substr($b, $i + 2, $j - $i - 2);
        if (($f === 'M' || $f === 'm') && preg_match('/^<(\d+);(\d+);(\d+)$/', $params, $m) === 1) {
            return [self::click((int) $m[1], (int) $m[2] - 1, (int) $m[3] - 1, $f === 'm'), $len]; // SGR form
        }
        if ($f === 'M' && $params === '') { // the old form: three bytes, each the value + 32
            if ($n - $j - 1 < 3) {
                return $final ? [null, $n - $i] : [null, 0];
            }
            [$cb, $cx, $cy] = [ord($b[$j + 1]) - 32, ord($b[$j + 2]) - 33, ord($b[$j + 3]) - 33];

            return [self::click($cb, $cx, $cy, ($cb & 3) === 3 && ($cb & 64) === 0), $len + 3];
        }
        if ($f === '~' && $params === '200') { // a paste: everything up to ESC[201~ is one key
            $end = strpos($b, "\e[201~", $j + 1);
            if ($end === false) {
                $all = $n - $i > self::PASTE_MAX;

                return $all ? ['paste:' . self::lines(substr($b, $j + 1), $cp437), $n - $i] : [null, 0];
            }

            return ['paste:' . self::lines(substr($b, $j + 1, $end - $j - 1), $cp437), $end + 6 - $i];
        }
        $parts = explode(';', $params);
        $num = (int) $parts[0];
        $mod = isset($parts[1]) && ctype_digit($parts[1]) ? max(1, (int) $parts[1]) - 1 : 0;

        if ($f === 'Z') {
            return ['shift-tab', $len];
        }
        if ($f === '~') {
            $key = self::TILDE[$num] ?? null;
        } elseif ($f >= 'P' && $f <= 'S' && $num === 1) {
            $key = self::SS3[$f]; // "1;5P" = ctrl-f1; plain "R" would be a cursor report, so num is required
        } else {
            $key = self::CURSOR[$f] ?? self::BBS[$f] ?? null;
        }
        if ($key === null) {
            return [null, $len];
        }
        $prefix = ($mod & 4 ? 'ctrl-' : '') . ($mod & 2 ? 'alt-' : '') . ($mod & 1 ? 'shift-' : '');

        return [$prefix . $key, $len];
    }

    /** Pasted bytes as UTF-8, line breaks of any kind as "\n". */
    private static function lines(string $s, bool $cp437): string
    {
        if ($cp437) {
            $s = (string) preg_replace_callback('/[\x80-\xFF]/', function (array $m): string {
                return Cp437::glyph(ord($m[0]));
            }, $s);
        }

        return str_replace(["\r\n", "\r"], "\n", $s);
    }

    /** @return string[] */
    private static function chars(string $s): array
    {
        return preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /** A mouse report as a key: a press, a drag, or the wheel as arrow keys; null for releases and plain moves. */
    private static function click(int $code, int $x, int $y, bool $release): ?string
    {
        $prefix = ($code & 16 ? 'ctrl-' : '') . ($code & 8 ? 'alt-' : '') . ($code & 4 ? 'shift-' : '');
        if ($code & 64) {
            return $code & 128 ? null : $prefix . ['up', 'down', 'left', 'right'][$code & 3];
        }
        if ($release || $code & 128 || ($code & 3) === 3 || $x < 0 || $y < 0) {
            return null;
        }
        $drag = $code & 32 ? 'drag-' : '';

        return $prefix . 'mouse-' . $drag . ['left', 'middle', 'right'][$code & 3] . ':' . $x . ',' . $y;
    }
}
