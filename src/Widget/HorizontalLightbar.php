<?php

declare(strict_types=1);

namespace Nitzer\Widget;

use Nitzer\Canvas;
use Nitzer\Color;
use Nitzer\Input;
use Nitzer\Text;

/**
 * The simplest horizontal lightbar: a few strings placed next to each other, and the background color
 * changes as you move between them. Colors: normal and background, then active and active background.
 * handle() takes key names from Input: left/right (wrapping), home/end; Enter, or a first letter of a string,
 * returns the chosen index; otherwise null. For a bar with fold-out submenus see MenuBar.
 */
final class HorizontalLightbar
{
    /** @var Color|null */
    public $fg;
    /** @var Color|null */
    public $bg;
    /** @var Color|null */
    public $activeFg;
    /** @var Color|null */
    public $activeBg;
    /** @var bool show the highlight (turn off when another widget has the focus) */
    public $active = true;

    private $x;
    private $y;
    private $items;
    private $gap;
    private $selected = 0;

    /**
     * @param string[]   $items
     * @param Color|null $fg       text color (null = the terminal default)
     * @param Color|null $bg       background of the strings that aren't selected
     * @param Color|null $activeFg text color of the selected string (default white)
     * @param Color|null $activeBg background of the selected string (default blue)
     * @param int        $gap      blank cells between the strings (not drawn over)
     */
    public function __construct(
        int $x,
        int $y,
        array $items,
        ?Color $fg = null,
        ?Color $bg = null,
        ?Color $activeFg = null,
        ?Color $activeBg = null,
        int $gap = 1
    ) {
        if ($items === []) {
            throw new \InvalidArgumentException('A lightbar needs at least one item');
        }
        $this->x = $x;
        $this->y = $y;
        $this->items = array_values($items);
        $this->fg = $fg;
        $this->bg = $bg;
        $this->activeFg = $activeFg ?? Color::ansi(Color::WHITE);
        $this->activeBg = $activeBg ?? Color::ansi(Color::BLUE);
        $this->gap = max(0, $gap);
    }

    public function selected(): int
    {
        return $this->selected;
    }

    public function select(int $index): void
    {
        $this->selected = max(0, min(count($this->items) - 1, $index));
    }

    public function label(int $index): string
    {
        return $this->items[$index];
    }

    /** Total width in cells, gaps included. */
    public function width(): int
    {
        return array_sum(array_map([Text::class, 'width'], $this->items)) + $this->gap * (count($this->items) - 1);
    }

    /** @return int|null the activated index (also on a click) */
    public function handle(string $key): ?int
    {
        $mouse = Input::mouse($key);
        if ($mouse !== null) {
            [$button, $x, $y, $action] = $mouse;
            $at = $this->x;
            foreach ($this->items as $i => $label) {
                $w = Text::width($label);
                if ($button === 'left' && $action === 'press' && $y === $this->y && $x >= $at && $x < $at + $w) {
                    $this->select($i);

                    return $i;
                }
                $at += $w + $this->gap;
            }

            return null;
        }
        $n = count($this->items);
        switch ($key) {
            case 'left':
                $this->select(($this->selected + $n - 1) % $n);
                break;
            case 'right':
                $this->select(($this->selected + 1) % $n);
                break;
            case 'home':
                $this->select(0);
                break;
            case 'end':
                $this->select($n - 1);
                break;
            case 'enter':
                return $this->selected;
            default:
                $ch = Input::char($key);
                foreach ($this->items as $i => $label) {
                    if ($ch !== null && strtolower(Text::chars($label)[0]) === strtolower($ch)) {
                        $this->select($i);

                        return $i;
                    }
                }
        }

        return null;
    }

    /**
     * Put it somewhere else: at x, y. Its size comes from what it shows, so a width and height (from a
     * Layout rectangle: ->move(...$rect)) are ignored.
     */
    public function move(int $x, int $y, ?int $width = null, ?int $height = null): void
    {
        $this->x = $x;
        $this->y = $y;
    }

    /** Is the cell at x, y part of it (for mouse clicks)? */
    public function contains(int $x, int $y): bool
    {
        return $y === $this->y && $x >= $this->x && $x < $this->x + $this->width();
    }

    public function draw(Canvas $c): void
    {
        $x = $this->x;
        foreach ($this->items as $i => $label) {
            $on = $this->active && $i === $this->selected;
            $c->text($x, $this->y, $label, $on ? $this->activeFg : $this->fg, $on ? $this->activeBg : $this->bg);
            $x += Text::width($label) + $this->gap;
        }
    }
}
