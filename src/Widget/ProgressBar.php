<?php

declare(strict_types=1);

namespace Nitzer\Widget;

use Nitzer\Canvas;
use Nitzer\Color;

/**
 * A progress bar on a Canvas: $width cells, the first value/max of them filled.
 *
 *   $bar = new ProgressBar(4, 5, 40, 0, 200);   // track ░ dark gray, fill █ light green
 *   $bar->value = 120;                           // every argument is a public property; change any later
 *   $bar->draw($canvas);
 *
 * The value is clamped to 0..max when drawn; a max of 0 or less draws a full bar.
 * (The line-oriented bar for Console output is Nitzer\ProgressBar.)
 */
final class ProgressBar
{
    /** @var int */
    public $x;
    /** @var int */
    public $y;
    /** @var int cells in total */
    public $width;
    /** @var int|float */
    public $value;
    /** @var int|float */
    public $max;
    /** @var Color|null */
    public $trackFg;
    /** @var Color|null */
    public $trackBg;
    /** @var string */
    public $trackChar;
    /** @var Color|null */
    public $fillFg;
    /** @var Color|null */
    public $fillBg;
    /** @var string */
    public $fillChar;

    /**
     * @param int|float $value
     * @param int|float $max
     */
    public function __construct(
        int $x,
        int $y,
        int $width,
        $value = 0,
        $max = 100,
        ?Color $trackFg = null,
        ?Color $trackBg = null,
        string $trackChar = '░',
        ?Color $fillFg = null,
        ?Color $fillBg = null,
        string $fillChar = '█'
    ) {
        $this->x = $x;
        $this->y = $y;
        $this->width = max(1, $width);
        $this->value = $value;
        $this->max = $max;
        $this->trackFg = $trackFg ?? Color::ansi(Color::DARK_GRAY);
        $this->trackBg = $trackBg;
        $this->trackChar = $trackChar;
        $this->fillFg = $fillFg ?? Color::ansi(Color::LIGHT_GREEN);
        $this->fillBg = $fillBg;
        $this->fillChar = $fillChar;
    }

    /** How many cells are filled. */
    public function filled(): int
    {
        if ($this->max <= 0) {
            return $this->width;
        }

        return (int) floor($this->width * max(0, min($this->max, $this->value)) / $this->max);
    }

    /**
     * Put it somewhere else (a Layout rectangle: ->move(...$rect)): x, y and the width; null keeps it.
     * It is one row high, so a height is ignored.
     */
    public function move(int $x, int $y, ?int $width = null, ?int $height = null): void
    {
        $this->x = $x;
        $this->y = $y;
        $this->width = $width ?? $this->width;
    }

    public function draw(Canvas $c): void
    {
        $filled = $this->filled();
        $c->fill($this->x, $this->y, $filled, 1, $this->fillChar, $this->fillFg, $this->fillBg);
        $rest = $this->width - $filled;
        $c->fill($this->x + $filled, $this->y, $rest, 1, $this->trackChar, $this->trackFg, $this->trackBg);
    }
}
