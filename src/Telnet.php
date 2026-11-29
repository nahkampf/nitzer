<?php

declare(strict_types=1);

namespace Nitzer;

/**
 * The telnet protocol on a raw connection (Config input 'telnet'): Terminal sends hello() when it enters, and
 * every byte read goes through filter(), which takes out the protocol and keeps the window size the client
 * reports (NAWS), first and after every resize, and the name of its terminal (TTYPE: 'xterm-256color', 'ANSI',
 * 'syncterm'), which Terminal uses to decide the Config options left on 'auto'.
 *
 * ponytail: just what a full-screen app needs (echo, go-ahead, binary, window size, terminal type).
 */
final class Telnet
{
    private const IAC = "\xff";
    private const SE = 240;
    private const IP = 244;
    private const SB = 250;
    private const WILL = 251;
    private const WONT = 252;
    private const DO = 253;
    private const DONT = 254;
    private const BINARY = 0;
    private const ECHO = 1;
    private const SGA = 3;
    private const TTYPE = 24;
    private const NAWS = 31;

    /** @var int[]|null [cols, rows] the client last reported, null until it has */
    public $size;
    /** @var string|null the client's terminal type; null until it answers, '' when it won't say */
    public $type;

    private $out;
    private $pending = '';
    private $afterCr = false;

    /** @param resource $out where refusals of options we don't do are sent */
    public function __construct($out)
    {
        $this->out = $out;
    }

    /**
     * We echo and the client sends each key at once (no line mode), 8-bit both ways, and tell us the window size
     * and its terminal type.
     */
    public static function hello(): string
    {
        return self::cmd(self::WILL, self::ECHO) . self::cmd(self::WILL, self::SGA) . self::cmd(self::DO, self::SGA)
            . self::cmd(self::WILL, self::BINARY) . self::cmd(self::DO, self::BINARY) . self::cmd(self::DO, self::NAWS)
            . self::cmd(self::DO, self::TTYPE);
    }

    /** Output with the 0xFF byte doubled, as telnet wants it. */
    public static function escape(string $s): string
    {
        return str_replace(self::IAC, self::IAC . self::IAC, $s);
    }

    /** The keyboard bytes in $bytes; a command cut off at the end waits for the next call. */
    public function filter(string $bytes): string
    {
        $b = $this->pending . $bytes;
        $this->pending = '';
        $n = strlen($b);
        $data = '';
        for ($i = 0; $i < $n;) {
            if ($b[$i] !== self::IAC) {
                $data .= $this->text($b[$i]);
                $i++;
                continue;
            }
            $used = $this->command($b, $i, $data);
            if ($used === 0) {
                $this->pending = substr($b, $i);
                break;
            }
            $i += $used;
        }

        return $data;
    }

    /** Enter arrives as CR LF or CR NUL: one CR. */
    private function text(string $ch): string
    {
        $skip = $this->afterCr && ($ch === "\n" || $ch === "\0");
        $this->afterCr = $ch === "\r";

        return $skip ? '' : $ch;
    }

    /** @return int bytes used, 0 when the command is not all there yet */
    private function command(string $b, int $i, string &$data): int
    {
        $n = strlen($b);
        if ($i + 1 >= $n) {
            return 0;
        }
        $op = ord($b[$i + 1]);
        if ($op === 255) {
            $data .= $this->text(self::IAC);

            return 2;
        }
        if ($op === self::IP) {
            $data .= "\x03"; // interrupt: the ctrl-c key

            return 2;
        }
        if ($op >= self::WILL && $op <= self::DONT) {
            if ($i + 2 >= $n) {
                return 0;
            }
            $this->answer($op, ord($b[$i + 2]));

            return 3;
        }
        if ($op === self::SB) {
            $body = '';
            for ($j = $i + 2; $j + 1 < $n; $j++) {
                if ($b[$j] === self::IAC) {
                    if (ord($b[$j + 1]) === self::SE) {
                        $this->sub($body);

                        return $j + 2 - $i;
                    }
                    $j++; // IAC IAC is a 255 in the data
                }
                $body .= $b[$j];
            }

            return 0;
        }

        return 2; // NOP, GA, AYT and the rest: nothing to do
    }

    /** Agree to what we asked for, refuse anything else (and never answer a refusal: no loops). */
    private function answer(int $op, int $opt): void
    {
        $ours = $op === self::DO ? [self::ECHO, self::SGA, self::BINARY]
            : [self::SGA, self::BINARY, self::NAWS, self::TTYPE];
        if (($op === self::DO || $op === self::WILL) && !in_array($opt, $ours, true)) {
            fwrite($this->out, self::cmd($op === self::DO ? self::WONT : self::DONT, $opt));
        } elseif ($opt === self::TTYPE && $op === self::WILL && $this->type === null) {
            $send = "\x01";
            fwrite($this->out, self::IAC . chr(self::SB) . chr(self::TTYPE) . $send . self::IAC . chr(self::SE));
        } elseif ($opt === self::TTYPE && $op === self::WONT) {
            $this->type = '';
        }
    }

    private function sub(string $body): void
    {
        if (strlen($body) >= 2 && ord($body[0]) === self::TTYPE && $body[1] === "\x00") { // IS
            $this->type = substr($body, 2);

            return;
        }
        if (strlen($body) === 5 && ord($body[0]) === self::NAWS) {
            $v = unpack('ncols/nrows', substr($body, 1));
            if ($v !== false && $v['cols'] > 0 && $v['rows'] > 0) { // 0 = the client doesn't know
                $this->size = [$v['cols'], $v['rows']];
            }
        }
    }

    private static function cmd(int $op, int $opt): string
    {
        return self::IAC . chr($op) . chr($opt);
    }
}
