<?php

declare(strict_types=1);

namespace Nitzer\Widget;

use Nitzer\Canvas;
use Nitzer\Input;

/**
 * Shows a window onto a Canvas that is taller or wider than it (ANSI art, a long text) and scrolls it.
 * handle() takes key names from Input: up/down, left/right (when wider), pageup/pagedown, home/end.
 * The window is drawn at ($x, $y), $width by $height cells; art narrower than that leaves the rest of the window
 * alone. A null width or height runs to the edge of the canvas it is drawn on (so new Pager($art, 0, 0) is full
 * screen, at any terminal size).
 * Give it a Scrollbar and it takes the window's last column; with the mouse on (Config mouse), a click or a drag on
 * it scrolls there, and the wheel scrolls like up/down.
 */
final class Pager
{
    /** @var Scrollbar|null */
    public $scrollbar;

    private $source;
    private $x;
    private $y;
    private $width;
    private $height;
    private $top = 0;
    private $left = 0;

    /** @var int the height last drawn, for paging and maxTop() when $height is null */
    private $shown = 1;
    /** @var int the columns of source last in view (the window less the scrollbar), for maxLeft() */
    private $columns = 1;
    /** @var int|null the scrollbar's column as last drawn */
    private $barX;
    /** @var int the window's width as last drawn */
    private $drawn = 0;
    /** @var bool a press on the scrollbar: drags scroll until the next press */
    private $dragging = false;

    public function __construct(Canvas $source, int $x = 0, int $y = 0, ?int $width = null, ?int $height = null)
    {
        $this->source = $source;
        $this->x = $x;
        $this->y = $y;
        $this->width = $width === null ? null : max(1, $width);
        $this->height = $height === null ? null : max(1, $height);
        $this->shown = $this->height ?? 1;
        $this->columns = $this->width ?? 1;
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

    /** The source column shown at the left edge of the window. */
    public function left(): int
    {
        return $this->left;
    }

    public function maxLeft(): int
    {
        return max(0, $this->source->width() - $this->columns);
    }

    public function scrollLeftTo(int $left): void
    {
        $this->left = max(0, min($this->maxLeft(), $left));
    }

    public function handle(string $key): void
    {
        $mouse = Input::mouse($key);
        if ($mouse !== null) {
            [$button, $x, $y, $action] = $mouse;
            if ($action === 'press') {
                $this->dragging = $button === 'left' && $x === $this->barX && $y >= $this->y
                    && $y < $this->y + $this->shown;
            }
            if ($this->dragging) {
                $this->scrollTo(Scrollbar::top($y - $this->y, $this->shown, $this->source->height()));
            }

            return;
        }
        switch ($key) {
            case 'up':
                $this->scrollTo($this->top - 1);
                break;
            case 'down':
                $this->scrollTo($this->top + 1);
                break;
            case 'left':
                $this->scrollLeftTo($this->left - 1);
                break;
            case 'right':
                $this->scrollLeftTo($this->left + 1);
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

    /**
     * Put the window somewhere else (a Layout rectangle: ->move(...$rect)): x, y, width and height; null
     * keeps them (a window made to run to the canvas edge keeps doing so).
     */
    public function move(int $x, int $y, ?int $width = null, ?int $height = null): void
    {
        $this->x = $x;
        $this->y = $y;
        $this->width = $width === null ? $this->width : max(1, $width);
        $this->height = $height === null ? $this->height : max(1, $height);
        $this->shown = $this->height ?? $this->shown;
        $this->columns = $this->width ?? $this->columns;
    }

    /** Is the cell at x, y in the window (as last drawn; for mouse clicks)? */
    public function contains(int $x, int $y): bool
    {
        return $x >= $this->x && $x < $this->x + $this->drawn && $y >= $this->y && $y < $this->y + $this->shown;
    }

    public function draw(Canvas $c): void
    {
        $this->shown = max(1, min($this->height ?? PHP_INT_MAX, $c->height() - $this->y));
        $this->scrollTo($this->top); // a taller window (a resize) may have moved maxTop
        $window = min($this->width ?? PHP_INT_MAX, $c->width() - $this->x);
        $this->drawn = $window;
        $this->barX = null;
        if ($this->scrollbar) {
            $window--;
            $this->barX = $this->x + $window;
            $this->scrollbar->draw($c, $this->barX, $this->y, $this->shown, $this->source->height(), $this->top);
        }
        $this->columns = max(1, $window);
        $this->scrollLeftTo($this->left);
        $w = min($window, $this->source->width() - $this->left);
        $rows = min($this->shown, $this->source->height() - $this->top);
        for ($row = 0; $row < $rows; $row++) {
            for ($col = 0; $col < $w; $col++) {
                [$ch, $fg, $bg, $attrs] = $this->source->cell($this->left + $col, $this->top + $row);
                $c->put($this->x + $col, $this->y + $row, $ch, $fg, $bg, $attrs);
            }
        }
    }
}
