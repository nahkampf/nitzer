<?php

declare(strict_types=1);

namespace Nitzer;

/**
 * A grid of cells. A cell is [string $char, ?Color $fg, ?Color $bg, int $attrs], and a fifth element, the URL,
 * in a link (see text()); null color = terminal default.
 * Everything is clipped to the grid, so effects can draw off-screen without checks.
 *
 * A wide character (CJK, emoji: Text::cells() is 2) takes two cells: itself, then a cell holding '' that Screen
 * skips. text() does that; put() puts one character in one cell, whatever its width.
 */
final class Canvas
{
    private const DOUBLE = ['╔', '╗', '╚', '╝', '═', '═', '║', '║'];

    // top-left, top-right, bottom-left, bottom-right corner, then the top, bottom, left, right edge
    private const BOX = [
        'single' => ['┌', '┐', '└', '┘', '─', '─', '│', '│'],
        'double' => self::DOUBLE,
        // thin frame of half blocks hugging the outside of the rectangle: upper halves on top, lower halves
        // at the bottom, left/right halves at the sides (use the box color as bg)
        'block' => ['▛', '▜', '▙', '▟', '▀', '▄', '▌', '▐'],
        'solid' => ['█', '█', '█', '█', '█', '█', '█', '█'],
        // Borland Turbo Vision window: double frame plus close/zoom boxes and a single-line resize corner
        'turbo' => self::DOUBLE,
    ];

    private $width;
    private $height;
    private $cells = [];

    public function __construct(int $width, int $height)
    {
        if ($width < 1 || $height < 1) {
            throw new \InvalidArgumentException('Canvas needs at least 1x1 cells');
        }
        $this->width = $width;
        $this->height = $height;
        $this->clear();
    }

    public function width(): int
    {
        return $this->width;
    }

    public function height(): int
    {
        return $this->height;
    }

    public function clear(): void
    {
        $this->cells = array_fill(0, $this->width * $this->height, [' ', null, null, 0]);
    }

    /** @return array [string, ?Color, ?Color, int] */
    public function cell(int $x, int $y): array
    {
        return $this->cells[$y * $this->width + $x];
    }

    /** @return array[] flat, row-major */
    public function cells(): array
    {
        return $this->cells;
    }

    public function put(
        int $x,
        int $y,
        string $char,
        ?Color $fg = null,
        ?Color $bg = null,
        int $attrs = 0,
        ?string $link = null
    ): void {
        if ($x >= 0 && $y >= 0 && $x < $this->width && $y < $this->height) {
            $this->cells[$y * $this->width + $x] = $link === null ? [$char, $fg, $bg, $attrs]
                : [$char, $fg, $bg, $attrs, $link];
        }
    }

    /**
     * Text from x, y. With $link it is a clickable link to that URL (OSC 8) where the terminal does links (the
     * xterm profile); elsewhere plain text. Underline it (Ansi::UNDERLINE) so it looks like one.
     */
    public function text(
        int $x,
        int $y,
        string $s,
        ?Color $fg = null,
        ?Color $bg = null,
        int $attrs = 0,
        ?string $link = null
    ): void {
        foreach (Text::chars($s) as $ch) {
            $this->put($x, $y, $ch, $fg, $bg, $attrs, $link);
            if (Text::cells($ch) === 2) {
                $this->put(++$x, $y, '', $fg, $bg, $attrs, $link); // its right half
            }
            $x++;
        }
    }

    public function fill(
        int $x,
        int $y,
        int $w,
        int $h,
        string $char = ' ',
        ?Color $fg = null,
        ?Color $bg = null,
        int $attrs = 0
    ): void {
        for ($j = $y; $j < $y + $h; $j++) {
            for ($i = $x; $i < $x + $w; $i++) {
                $this->put($i, $j, $char, $fg, $bg, $attrs);
            }
        }
    }

    /** @return string[] the box style names, for box() */
    public static function styles(): array
    {
        return array_keys(self::BOX);
    }

    /**
     * Border only, inside the given rectangle, with an optional title centered in the top edge.
     * $style: see styles() ('single', 'double', 'block', 'solid', 'turbo').
     */
    public function box(
        int $x,
        int $y,
        int $w,
        int $h,
        string $style = 'single',
        ?Color $fg = null,
        ?Color $bg = null,
        int $attrs = 0,
        string $title = ''
    ): void {
        if (!isset(self::BOX[$style])) {
            throw new \InvalidArgumentException("Unknown box style '$style'");
        }
        if ($w < 2 || $h < 2) {
            return;
        }
        [$tl, $tr, $bl, $br, $top, $bottom, $left, $right] = self::BOX[$style];
        if ($style === 'turbo') {
            $br = '┘'; // the resize corner
        }
        $x2 = $x + $w - 1;
        $y2 = $y + $h - 1;
        for ($i = $x + 1; $i < $x2; $i++) {
            $this->put($i, $y, $top, $fg, $bg, $attrs);
            $this->put($i, $y2, $bottom, $fg, $bg, $attrs);
        }
        for ($j = $y + 1; $j < $y2; $j++) {
            $this->put($x, $j, $left, $fg, $bg, $attrs);
            $this->put($x2, $j, $right, $fg, $bg, $attrs);
        }
        $this->put($x, $y, $tl, $fg, $bg, $attrs);
        $this->put($x2, $y, $tr, $fg, $bg, $attrs);
        $this->put($x, $y2, $bl, $fg, $bg, $attrs);
        $this->put($x2, $y2, $br, $fg, $bg, $attrs);

        $label = $title === '' ? '' : ' ' . $title . ' ';
        $room = $w - 4; // keep clear of the corners
        if (Text::width($label) > $room) {
            $label = Text::cut($label, max(0, $room - 1)) . ' ';
        }
        if ($style === 'turbo' && $w >= Text::width($label) + 14) {
            $this->text($x + 2, $y, '[■]', $fg, $bg, $attrs);
            $this->text($x2 - 4, $y, '[↑]', $fg, $bg, $attrs);
        }
        if ($label !== '') {
            $this->text($x + intdiv($w - Text::width($label), 2), $y, $label, $fg, $bg, $attrs);
        }
    }

    /**
     * Drop shadow: keeps the characters underneath but recolors them. Default is the classic
     * dark gray on black. Draw it offset from the box (the BBS look is x + 2, y + 1) and the box over it.
     */
    public function shadow(int $x, int $y, int $w, int $h, ?Color $fg = null, ?Color $bg = null): void
    {
        $fg = $fg ?? Color::ansi(Color::DARK_GRAY);
        $bg = $bg ?? Color::ansi(Color::BLACK);
        for ($j = max(0, $y); $j < min($this->height, $y + $h); $j++) {
            for ($i = max(0, $x); $i < min($this->width, $x + $w); $i++) {
                $this->put($i, $j, $this->cell($i, $j)[0], $fg, $bg);
            }
        }
    }
}
