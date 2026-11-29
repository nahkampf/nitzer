<?php

declare(strict_types=1);

namespace Nitzer\Widget;

use Nitzer\Canvas;
use Nitzer\Color;

/**
 * A progress bar that grows half a cell at a time: full cells are █, the leading edge is ▌ when the fill ends
 * halfway through a cell. That cell shows the fill as its foreground and the track as its background, so:
 *
 *   ponytail: the track color must work as a background: one of the 8 dark colors, unless iCE is on (a bright
 *   one is clamped to its dark twin there, and the edge cell shows that). The defaults follow the classic look:
 *   light magenta on magenta.
 *
 *   $bar = new HalfStepProgressBar(4, 5, 40, 0, 200);
 *   $bar->value = 101;   // 20.2 cells: 20 █ and a ▌
 *   $bar->draw($canvas);
 *
 * Track cells are █ in trackFg on trackBg (trackBg defaults to the track color). Every argument is a public
 * property. The value is clamped to 0..max; a max of 0 or less draws a full bar.
 */
final class HalfStepProgressBar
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
    /** @var Color|null also the right half of the edge cell */
    public $trackBg;
    /** @var Color|null */
    public $fillFg;
    /** @var Color|null */
    public $fillBg;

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
        ?Color $fillFg = null,
        ?Color $fillBg = null
    ) {
        $this->x = $x;
        $this->y = $y;
        $this->width = max(1, $width);
        $this->value = $value;
        $this->max = $max;
        $this->trackFg = $trackFg ?? Color::ansi(Color::MAGENTA);
        $this->trackBg = $trackBg ?? $this->trackFg;
        $this->fillFg = $fillFg ?? Color::ansi(Color::LIGHT_MAGENTA);
        $this->fillBg = $fillBg;
    }

    /** How many half cells are filled (0 to 2 × width). */
    public function halves(): int
    {
        if ($this->max <= 0) {
            return 2 * $this->width;
        }

        return (int) floor(2 * $this->width * max(0, min($this->max, $this->value)) / $this->max);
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
        $halves = $this->halves();
        $full = intdiv($halves, 2);
        $c->fill($this->x, $this->y, $full, 1, '█', $this->fillFg, $this->fillBg);
        $at = $this->x + $full;
        if ($halves % 2 === 1) {
            $c->put($at++, $this->y, '▌', $this->fillFg, $this->trackBg);
        }
        $c->fill($at, $this->y, $this->x + $this->width - $at, 1, '█', $this->trackFg, $this->trackBg);
    }
}
