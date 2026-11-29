<?php

declare(strict_types=1);

namespace Nitzer\Widget;

use Nitzer\Canvas;
use Nitzer\Color;
use Nitzer\Input;
use Nitzer\Text;

/**
 * A row of tabs with a line under it; the page under the line is yours to draw for selected().
 *
 *    Files  Messages  Users
 *   ▀▀▀▀▀▀▀───────────────────────
 *
 *   $tabs = new Tabs(2, 2, ['Files', 'Messages', 'Users'], 76);
 *   $tabs->handle($key);                 // the new index when it changed, else null
 *   $tabs->draw($canvas);
 *   if ($tabs->selected() === 0) { ... draw the files page ... }
 *
 * Keys: left/right (wrapping), home/end. The selected tab is $focusFg on $focusBg while $active, else
 * $currentFg on $currentBg; the line is $lineChar, with $markChar under the selected tab in its background.
 */
final class Tabs
{
    /** @var Color|null */
    public $fg;
    /** @var Color|null */
    public $bg;
    /** @var Color|null the selected tab while the tabs have the focus */
    public $focusFg;
    /** @var Color|null */
    public $focusBg;
    /** @var Color|null the selected tab otherwise */
    public $currentFg;
    /** @var Color|null */
    public $currentBg;
    /** @var string */
    public $lineChar = '─';
    /** @var string under the selected tab, drawn in its background color */
    public $markChar = '▀';
    /** @var Color|null */
    public $lineFg;
    /** @var bool */
    public $active = true;

    private $x;
    private $y;
    private $labels;
    private $width;
    private $selected = 0;

    /**
     * @param string[] $labels
     * @param int|null $width of the line; default as wide as the tabs
     */
    public function __construct(int $x, int $y, array $labels, ?int $width = null)
    {
        if ($labels === []) {
            throw new \InvalidArgumentException('Tabs need at least one label');
        }
        $this->x = $x;
        $this->y = $y;
        $this->labels = array_values($labels);
        $this->width = $width;
        $this->fg = Color::ansi(Color::LIGHT_GRAY);
        $this->focusFg = Color::ansi(Color::WHITE);
        $this->focusBg = Color::ansi(Color::BLUE);
        $this->currentFg = Color::ansi(Color::WHITE);
        $this->currentBg = Color::ansi(Color::DARK_GRAY);
        $this->lineFg = Color::ansi(Color::DARK_GRAY);
    }

    public function selected(): int
    {
        return $this->selected;
    }

    public function select(int $index): void
    {
        $this->selected = max(0, min(count($this->labels) - 1, $index));
    }

    /** @return int|null the newly selected index, null when it stayed */
    public function handle(string $key): ?int
    {
        $mouse = Input::mouse($key);
        if ($mouse !== null) {
            [$button, $x, $y, $action] = $mouse;
            $at = $this->x;
            foreach ($this->labels as $i => $label) {
                $w = Text::width($label) + 2;
                if ($button === 'left' && $action === 'press' && $y === $this->y && $x >= $at && $x < $at + $w) {
                    $was = $this->selected;
                    $this->selected = $i;

                    return $i === $was ? null : $i;
                }
                $at += $w;
            }

            return null;
        }
        $n = count($this->labels);
        $to = ['left' => ($this->selected + $n - 1) % $n, 'right' => ($this->selected + 1) % $n,
            'home' => 0, 'end' => $n - 1][$key] ?? $this->selected;
        if ($to === $this->selected) {
            return null;
        }
        $this->selected = $to;

        return $to;
    }

    /**
     * Put it somewhere else (a Layout rectangle: ->move(...$rect)): x, y and the width of the line; null
     * keeps it. Its height is the two rows it draws, so a height is ignored.
     */
    public function move(int $x, int $y, ?int $width = null, ?int $height = null): void
    {
        $this->x = $x;
        $this->y = $y;
        $this->width = $width ?? $this->width;
    }

    /** Is the cell at x, y part of it (for mouse clicks: a click on a tab selects it)? */
    public function contains(int $x, int $y): bool
    {
        $tabs = 0;
        foreach ($this->labels as $label) {
            $tabs += Text::width($label) + 2;
        }

        $w = max($tabs, (int) $this->width);

        return ($y === $this->y || $y === $this->y + 1) && $x >= $this->x && $x < $this->x + $w;
    }

    public function draw(Canvas $c): void
    {
        $tabs = array_sum(array_map(function (string $l): int {
            return Text::width($l) + 2;
        }, $this->labels));
        $c->fill($this->x, $this->y + 1, $this->width ?? $tabs, 1, $this->lineChar, $this->lineFg);
        $x = $this->x;
        foreach ($this->labels as $i => $label) {
            $w = Text::width($label) + 2;
            if ($i === $this->selected) {
                [$fg, $bg] = $this->active ? [$this->focusFg, $this->focusBg] : [$this->currentFg, $this->currentBg];
                $c->text($x, $this->y, ' ' . $label . ' ', $fg, $bg);
                $c->fill($x, $this->y + 1, $w, 1, $this->markChar, $bg);
            } else {
                $c->text($x, $this->y, ' ' . $label . ' ', $this->fg, $this->bg);
            }
            $x += $w;
        }
    }
}
