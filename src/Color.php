<?php

declare(strict_types=1);

namespace Nitzer;

/**
 * Immutable color: one of the 16 classic colors, an xterm-256 index, or truecolor.
 *
 * The 16 are numbered in DOS/BIOS order everywhere in Nitzer: 0 black, 1 blue, 2 green, 3 cyan, 4 red,
 * 5 magenta, 6 brown, 7 light gray, and 8-15 their bright twins (9 light blue ... 14 yellow, 15 white).
 * ANSI escape codes use another order (1 red, 4 blue); sgrIndex() gives that one, for building sequences.
 * xterm-256 indexes are xterm's own, so Color::xterm(1) is red, as every terminal has it.
 */
final class Color
{
    public const BLACK = 0;
    public const BLUE = 1;
    public const GREEN = 2;
    public const CYAN = 3;
    public const RED = 4;
    public const MAGENTA = 5;
    public const BROWN = 6;
    public const LIGHT_GRAY = 7;
    public const DARK_GRAY = 8;
    public const LIGHT_BLUE = 9;
    public const LIGHT_GREEN = 10;
    public const LIGHT_CYAN = 11;
    public const LIGHT_RED = 12;
    public const LIGHT_MAGENTA = 13;
    public const YELLOW = 14;
    public const WHITE = 15;

    /** DOS order <-> ANSI (SGR) order: the swap is its own inverse (blue 1 <-> 4, cyan 3 <-> 6, and bright). */
    private const SWAP = [0, 4, 2, 6, 1, 5, 3, 7, 8, 12, 10, 14, 9, 13, 11, 15];

    public const DEPTH_16 = 16;
    public const DEPTH_256 = 256;
    public const DEPTH_TRUE = 16777216;

    // VGA values in ANSI order (1 = red, 4 = blue), as xterm's first 16; index them with sgrIndex().
    private const PALETTE = [
        0x000000, 0xAA0000, 0x00AA00, 0xAA5500, 0x0000AA, 0xAA00AA, 0x00AAAA, 0xAAAAAA,
        0x555555, 0xFF5555, 0x55FF55, 0xFFFF55, 0x5555FF, 0xFF55FF, 0x55FFFF, 0xFFFFFF,
    ];

    // What people mean by "red", "gray"... in ANSI order: used only to pick the nearest of the 16 (VGA's #AA0000
    // would make pure #FF0000 land on dark red).
    private const MATCH = [
        0x000000, 0x800000, 0x008000, 0x808000, 0x000080, 0x800080, 0x008080, 0xC0C0C0,
        0x808080, 0xFF0000, 0x00FF00, 0xFFFF00, 0x0000FF, 0xFF00FF, 0x00FFFF, 0xFFFFFF,
    ];

    private const CUBE = [0, 95, 135, 175, 215, 255];

    /** @var int[]|null xterm-256 index => 0xRRGGBB */
    private static $table;

    private $kind;
    private $value;

    private function __construct(int $kind, int $value)
    {
        $this->kind = $kind;
        $this->value = $value;
    }

    /** One of the 16, in DOS order: Color::ansi(Color::BLUE), Color::ansi(1). */
    public static function ansi(int $index): self
    {
        return new self(self::DEPTH_16, self::range($index, 15));
    }

    /** One of the 16 by its ANSI escape-code number: 1 is red, as in ESC[31m. For reading ANSI. */
    public static function fromSgr(int $index): self
    {
        return new self(self::DEPTH_16, self::SWAP[self::range($index, 15)]);
    }

    public static function xterm(int $index): self
    {
        return new self(self::DEPTH_256, self::range($index, 255));
    }

    public static function rgb(int $r, int $g, int $b): self
    {
        return new self(
            self::DEPTH_TRUE,
            (self::range($r, 255) << 16) | (self::range($g, 255) << 8) | self::range($b, 255)
        );
    }

    /** One of the DEPTH_* constants: what this color needs to be shown exactly. */
    public function kind(): int
    {
        return $this->kind;
    }

    /** The index (16 colors: DOS order; 256: xterm's) or 0xRRGGBB (truecolor). */
    public function value(): int
    {
        return $this->value;
    }

    /** One of the 16 by its ANSI escape-code number (1 red, 4 blue), for building sequences. */
    public function sgrIndex(): int
    {
        return self::SWAP[$this->value];
    }

    /** @return int[] [r, g, b] */
    public function toRgb(): array
    {
        $v = $this->kind === self::DEPTH_TRUE ? $this->value
            : self::table()[$this->kind === self::DEPTH_16 ? $this->sgrIndex() : $this->value];

        return [$v >> 16, ($v >> 8) & 255, $v & 255];
    }

    /** The nearest color the given depth can show (self if it already fits). */
    public function downgrade(int $depth): self
    {
        if ($this->kind <= $depth) {
            return $this;
        }
        if ($depth === self::DEPTH_256) {
            return new self(self::DEPTH_256, $this->nearest(self::table(), 16, 255));
        }
        if ($this->kind === self::DEPTH_256 && $this->value < 16) {
            return self::fromSgr($this->value);
        }

        return self::fromSgr($this->nearest(self::MATCH, 0, 15));
    }

    /**
     * @param int[] $palette
     */
    // ponytail: brute-force nearest by squared RGB distance, add a cache if a hot loop needs it.
    private function nearest(array $palette, int $from, int $to): int
    {
        [$r, $g, $b] = $this->toRgb();
        $best = $from;
        $bestDist = PHP_INT_MAX;
        for ($i = $from; $i <= $to; $i++) {
            $c = $palette[$i];
            $d = (($c >> 16) - $r) ** 2 + ((($c >> 8) & 255) - $g) ** 2 + (($c & 255) - $b) ** 2;
            if ($d < $bestDist) {
                $bestDist = $d;
                $best = $i;
            }
        }

        return $best;
    }

    private static function table(): array
    {
        if (self::$table === null) {
            $t = self::PALETTE;
            for ($i = 0; $i < 216; $i++) {
                $t[] = (self::CUBE[intdiv($i, 36)] << 16) | (self::CUBE[intdiv($i, 6) % 6] << 8)
                    | self::CUBE[$i % 6];
            }
            for ($i = 0; $i < 24; $i++) {
                $g = 8 + 10 * $i;
                $t[] = ($g << 16) | ($g << 8) | $g;
            }
            self::$table = $t;
        }

        return self::$table;
    }

    private static function range(int $n, int $max): int
    {
        if ($n < 0 || $n > $max) {
            throw new \InvalidArgumentException("Color component $n out of range 0-$max");
        }

        return $n;
    }
}
