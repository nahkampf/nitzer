<?php

declare(strict_types=1);

namespace Nitzer;

/**
 * Non-blocking keypresses. Keys are plain strings:
 *   printable characters as themselves ('a', 'A', 'é', '5'), 'space', 'enter', 'tab', 'backspace', 'esc',
 *   'up' 'down' 'left' 'right' 'home' 'end' 'insert' 'delete' 'pageup' 'pagedown', 'f1'..'f12',
 *   with modifier prefixes in this order: 'ctrl-', 'alt-', 'shift-' ('ctrl-c', 'alt-x', 'ctrl-shift-left',
 *   'shift-tab'). Anything unrecognized (mouse reports, unknown sequences) is dropped.
 * Needs Terminal::enter() first. Ctrl-C does not arrive as a key: it is a signal (restore needs ext-pcntl).
 */
final class Input
{
    private const ESC_WAIT = 0.025; // how long a lone ESC waits to see if it starts a sequence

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
    private $buf = '';

    /** @param resource|null $stream defaults to STDIN */
    public function __construct($stream = null)
    {
        $this->in = $stream ?? STDIN;
    }

    /**
     * Wait up to $timeout seconds (null = until a key arrives) for input.
     *
     * @return string[] keys, possibly empty
     */
    public function poll(?float $timeout = 0.0): array
    {
        $this->fill($timeout);
        [$keys, $this->buf] = self::parse($this->buf);
        if ($this->buf !== '') { // partial sequence: give the rest a moment to arrive
            $got = $this->fill(self::ESC_WAIT);
            [$more, $this->buf] = self::parse($this->buf, !$got);
            $keys = array_merge($keys, $more);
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
     * Pure parser. $final = no more bytes are coming, so a lone ESC is the Escape key.
     *
     * @return array{0: string[], 1: string} keys and the unconsumed rest
     */
    public static function parse(string $buf, bool $final = false): array
    {
        $keys = [];
        $n = strlen($buf);
        $i = 0;
        while ($i < $n) {
            [$key, $used] = self::one($buf, $i, $final);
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
        $this->buf .= $d;

        return true;
    }

    /** @return array{0: ?string, 1: int} key (null = nothing to report) and bytes used (0 = need more) */
    private static function one(string $b, int $i, bool $final): array
    {
        $c = ord($b[$i]);
        $left = strlen($b) - $i;
        if ($c === 0x1b) {
            if ($left === 1) {
                return $final ? ['esc', 1] : [null, 0];
            }
            if ($b[$i + 1] === '[') {
                return self::csi($b, $i, $final);
            }
            if ($b[$i + 1] === 'O') {
                if ($left < 3) {
                    return $final ? ['alt-O', 2] : [null, 0];
                }

                return [self::SS3[$b[$i + 2]] ?? null, 3];
            }
            [$key, $used] = self::one($b, $i + 1, $final);
            if ($used === 0) {
                return $final ? ['esc', 1] : [null, 0];
            }

            return [$key === null ? null : 'alt-' . $key, $used + 1];
        }
        if ($c === 0x0d || $c === 0x0a) {
            return ['enter', 1];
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
    private static function csi(string $b, int $i, bool $final): array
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
        $parts = explode(';', substr($b, $i + 2, $j - $i - 2));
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
}
