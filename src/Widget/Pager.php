<?php

declare(strict_types=1);

namespace Nitzer\Widget;

use Nitzer\Canvas;

/**
 * Shows a window onto a Canvas that is taller than the screen (ANSI art, a long text) and scrolls it.
 * handle() takes key names from Input: up/down, pageup/pagedown, home/end. The window is drawn at ($x, $y),
 * $width by $height cells; art narrower than that leaves the rest of the window alone. A null width or height
 * runs to the edge of the canvas it is drawn on (so new Pager($art, 0, 0) is full screen, at any terminal size).
 */
final class Pager
{
    private $source;
    private $x;
    private $y;
    private $width;
    private $height;
    private $top = 0;

    /** @var int the height last drawn, for paging and maxTop() when $height is null */
    private $shown = 1;

    public function __construct(Canvas $source, int $x = 0, int $y = 0, ?int $width = null, ?int $height = null)
    {
        $this->source = $source;
        $this->x = $x;
        $this->y = $y;
        $this->width = $width === null ? null : max(1, $width);
        $this->height = $height === null ? null : max(1, $height);
        $this->shown = $this->height ?? 1;
    }

    /** The source row shown at the top of the window. */
    public function top(): int
    {
        return $this->top;
    }

    public function maxTop(): int
    {
        return max(0, $this->source->height() - $this->shown);
    }

    public function scrollTo(int $top): void
    {
        $this->top = max(0, min($this->maxTop(), $top));
    }

    public function handle(string $key): void
    {
        switch ($key) {
            case 'up':
                $this->scrollTo($this->top - 1);
                break;
            case 'down':
                $this->scrollTo($this->top + 1);
                break;
            case 'pageup':
                $this->scrollTo($this->top - $this->shown);
                break;
            case 'pagedown':
                $this->scrollTo($this->top + $this->shown);
                break;
            case 'home':
                $this->scrollTo(0);
                break;
            case 'end':
                $this->scrollTo($this->maxTop());
                break;
        }
    }

    public function draw(Canvas $c): void
    {
        $this->shown = max(1, min($this->height ?? PHP_INT_MAX, $c->height() - $this->y));
        $this->scrollTo($this->top); // a taller window (a resize) may have moved maxTop
        $w = min($this->width ?? PHP_INT_MAX, $c->width() - $this->x, $this->source->width());
        $rows = min($this->shown, $this->source->height() - $this->top);
        for ($row = 0; $row < $rows; $row++) {
            for ($col = 0; $col < $w; $col++) {
                [$ch, $fg, $bg, $attrs] = $this->source->cell($col, $this->top + $row);
                $c->put($this->x + $col, $this->y + $row, $ch, $fg, $bg, $attrs);
            }
        }
    }
}
