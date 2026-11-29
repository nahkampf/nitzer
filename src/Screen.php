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
        self::copy($saved, $this->canvas);
        $this->invalidate();
        $this->flush();
    }

    /**
     * Follow the terminal's size (Config size 'dynamic'): when it changed, the canvas becomes the new size,
     * keeping what fits, and the next flush repaints everything. Loop calls this before every tick.
     *
     * @return bool true when the size changed
     */
    public function sync(): bool
    {
        [$w, $h] = $this->term->liveSize();
        if ($w === $this->canvas->width() && $h === $this->canvas->height()) {
            return false;
        }
        $old = $this->canvas;
        $this->canvas = new Canvas($w, $h);
        self::copy($old, $this->canvas);
        $this->invalidate();

        return true;
    }

    private static function copy(Canvas $from, Canvas $to): void
    {
        for ($y = 0; $y < min($from->height(), $to->height()); $y++) {
            for ($x = 0; $x < min($from->width(), $to->width()); $x++) {
                $to->put($x, $y, ...$from->cell($x, $y));
            }
        }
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
        $wideOk = $this->term->config()->charset() !== 'cp437'; // a CP437 client gets one '?' and a space
        $out = '';
        $style = null;
        $link = null; // the URL of the link being written, if any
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
            // a wide character is sent whole from its left cell; the right one ('') is sent as nothing. Half of
            // one (the other half drawn over, or cut off at the edge) is a space.
            if ($cell[0] === '') {
                $left = $x > 0 ? $cells[$i - 1][0] : ' ';
                if ($wideOk && $left !== '' && $left !== ' ' && Text::cells($left) === 2) {
                    $cells[$i] = $cell; // sent with its left half, if that changed
                    continue;
                }
                $cell[0] = ' ';
                $cells[$i] = $cell;
            } elseif (
                strlen($cell[0]) > 1 && Text::cells($cell[0]) === 2
                && (!$wideOk || $x === $w - 1 || $cells[$i + 1][0] !== '')
            ) {
                $cell[0] = $wideOk ? ' ' : '?';
                $cells[$i] = $cell;
            }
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
            if (($cell[4] ?? null) !== $link) {
                $link = $cell[4] ?? null;
                $out .= $a->linkStart((string) $link);
            }
            $s = [$cell[1], $cell[2], $cell[3]];
            if ($style === null || $style != $s) {
                $out .= $a->sgr($cell[1], $cell[2], $cell[3]);
                $style = $s;
            }
            $out .= $cell[0];
            $cx = $x + (strlen($cell[0]) > 1 ? Text::cells($cell[0]) : 1);
            $cy = $y;
            if ($cx >= $w) {
                $cy = -1; // pending-wrap state differs per terminal: move explicitly next time
            }
        }

        $this->front = $cells;
        if ($out === '') {
            return;
        }
        $out .= ($link !== null ? $a->linkStart('') : '') . $a->reset();
        if (!$xterm) {
            $out .= $a->moveTo($w, $h); // park the cursor (no hide sequence in the ansi profile)
        }
        if ($this->term->config()->baud() === null) { // at a baud rate it is meant to be seen arriving
            $out = $a->syncStart() . $out . $a->syncEnd(); // drawn at once, no tearing
        }
        $this->term->write($out);
    }
}
