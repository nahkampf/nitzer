<?php

declare(strict_types=1);

namespace Nitzer;

/**
 * Double-buffered full-screen output: draw on canvas(), then flush() sends only what changed.
 * The first flush paints every cell (there is no screen clear in the ansi profile).
 */
final class Screen
{
    private const BLINK_HALF_PERIOD = 0.266; // VGA text mode blinked at ~1.9 Hz

    private $term;
    private $canvas;
    private $front;

    public function __construct(Terminal $term)
    {
        $this->term = $term;
        [$w, $h] = $term->size();
        $this->canvas = new Canvas($w, $h);
    }

    public function canvas(): Canvas
    {
        return $this->canvas;
    }

    /**
     * A copy of the frame: everything drawn on the canvas (flush first if that should be what is on screen).
     * Works on every terminal, unlike xterm's alternate screen (Console::saveScreen()).
     */
    public function save(): Canvas
    {
        return clone $this->canvas;
    }

    /** Put a saved frame back and resend all of it; a frame of another size is cut or padded with blanks. */
    public function restore(Canvas $saved): void
    {
        $this->canvas->clear();
        for ($y = 0; $y < min($saved->height(), $this->canvas->height()); $y++) {
            for ($x = 0; $x < min($saved->width(), $this->canvas->width()); $x++) {
                $this->canvas->put($x, $y, ...$saved->cell($x, $y));
            }
        }
        $this->invalidate();
        $this->flush();
    }

    /** Force the next flush to repaint everything (after a resize or a stray write). */
    public function invalidate(): void
    {
        $this->front = null;
    }

    /**
     * Send what changed. Cells with the BLINK attribute blink to their background (like DOS) unless the
     * config says blink=native; that needs flush() to keep being called, which Loop does.
     *
     * @param float|null $time seconds, for the blink phase; defaults to now
     */
    public function flush(?float $time = null): void
    {
        $a = $this->term->ansi();
        $xterm = $this->term->config()->terminal() === 'xterm';
        $soft = $this->term->config()->blink() === 'software';
        $off = ((int) floor(($time ?? microtime(true)) / self::BLINK_HALF_PERIOD) & 1) === 1;
        $w = $this->canvas->width();
        $h = $this->canvas->height();
        $cells = $this->canvas->cells();
        $out = '';
        $style = null;
        $cx = $cy = -1;

        foreach ($cells as $i => $cell) {
            if ($soft && $cell[3] & Ansi::BLINK) {
                $cell[3] &= ~Ansi::BLINK;
                if ($off) {
                    $cell[0] = ' ';
                    $cell[3] &= ~Ansi::UNDERLINE;
                }
                $cells[$i] = $cell; // what's on screen is the rendered cell, so the diff sees phase flips
            }
            $x = $i % $w;
            $y = intdiv($i, $w);
            // ponytail: != on cell arrays is simple but slowish; intern colors if big effects stutter.
            if ($this->front !== null && $this->front[$i] == $cell) {
                continue;
            }
            // ANSI.SYS-style terminals scroll when the bottom-right cell is written
            if (!$xterm && $x === $w - 1 && $y === $h - 1) {
                continue;
            }
            if ($cx !== $x || $cy !== $y) {
                $out .= $a->moveTo($x + 1, $y + 1);
            }
            $s = [$cell[1], $cell[2], $cell[3]];
            if ($style === null || $style != $s) {
                $out .= $a->sgr($cell[1], $cell[2], $cell[3]);
                $style = $s;
            }
            $out .= $cell[0];
            $cx = $x + 1;
            $cy = $y;
            if ($cx >= $w) {
                $cy = -1; // pending-wrap state differs per terminal: move explicitly next time
            }
        }

        $this->front = $cells;
        if ($out === '') {
            return;
        }
        $out .= $a->reset();
        if (!$xterm) {
            $out .= $a->moveTo($w, $h); // park the cursor (no hide sequence in the ansi profile)
        }
        $this->term->write($out);
    }
}
