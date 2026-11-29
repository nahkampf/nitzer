<?php

declare(strict_types=1);

namespace Nitzer\Widget;

use Nitzer\Canvas;
use Nitzer\Color;
use Nitzer\Input;
use Nitzer\Text;

/**
 * Lightbar menu. handle() takes key names from Input and returns the chosen index on Enter,
 * or when a letter matching the first letter of an item is typed (the classic BBS hotkey); else null.
 *
 * A separator is a row of characters across the menu's width that the highlight skips:
 *
 *   new Menu(4, 4, ['Read', 'Post', Menu::separator(), 'Files', Menu::separator(['-', '=']), 'Goodbye']);
 *
 * It takes the characters to repeat (default ─). A heading, Menu::heading('Files'), is skipped the same way
 * but is text, drawn once in its own color. Both keep their place in the indexes: handle() above returns
 * 0, 1, 3 or 5.
 *
 * Set $hotkeys to false for a list rather than a menu: a letter then moves to the next item starting with it,
 * and only enter picks. Give it a Scrollbar and it is drawn in an extra column on the right.
 *
 * Mouse (Config mouse): a click picks an item (in a list: the first click highlights, the second picks); the
 * wheel moves like up/down; a press on the scrollbar, and dragging, moves through the list.
 */
final class Menu
{
    /** @var Color|null */
    public $fg;
    /** @var Color|null */
    public $bg;
    /** @var Color|null */
    public $selFg;
    /** @var Color|null */
    public $selBg;
    /** @var Color|null the separators */
    public $separatorFg;
    /** @var Color|null the headings */
    public $headingFg;
    /** @var bool show the highlight (turn off when another widget has the focus) */
    public $active = true;
    /** @var bool a letter picks the first item starting with it; false: moves to the next one, enter picks */
    public $hotkeys = true;
    /** @var Scrollbar|null drawn in a column right of the items */
    public $scrollbar;

    private $x;
    private $y;
    private $items;
    /** @var int */
    private $width;
    /** @var int */
    private $height;
    private $selected = 0;
    private $top = 0;
    /** @var bool a press on the scrollbar: drags move through the list until the next press */
    private $dragging = false;

    /**
     * @param array<int, string|array> $items labels, separators (see separator()) and headings (heading())
     * @param int|null $height visible rows (scrolls if fewer than items); default all
     * @param int|null $width  cells, the space either side included (longer labels are cut); default the widest
     */
    public function __construct(int $x, int $y, array $items, ?int $height = null, ?int $width = null)
    {
        $this->items = array_map(function ($item) {
            if (!is_array($item)) {
                return (string) $item;
            }

            return isset($item['heading']) ? ['heading' => (string) $item['heading']]
                : ['separator' => array_values($item) ?: ['─']];
        }, array_values($items));
        $labels = array_filter($this->items, 'is_string');
        if ($labels === []) {
            throw new \InvalidArgumentException('A menu needs at least one item');
        }
        $this->x = $x;
        $this->y = $y;
        $this->height = max(1, min($height ?? count($items), count($items)));
        $texts = array_merge($labels, array_column(array_filter($this->items, 'is_array'), 'heading'));
        $this->width = $width === null ? 2 + max(array_map([Text::class, 'width'], $texts)) : max(2, $width);
        $this->selected = (int) key($labels); // the first label
        $this->fg = Color::ansi(Color::LIGHT_GRAY);
        $this->separatorFg = Color::ansi(Color::DARK_GRAY);
        $this->headingFg = Color::ansi(Color::YELLOW);
        $this->select($this->selected); // scrolls it into view when headings above it fill the rows
        $this->selFg = Color::ansi(Color::WHITE);
        $this->selBg = Color::ansi(Color::BLUE);
    }

    /**
     * A separator row for the items: these characters repeated across the menu's width.
     *
     * @param string[] $chars
     * @return string[]
     */
    public static function separator(array $chars = ['─']): array
    {
        return $chars;
    }

    /** A heading row for the items: text the highlight skips, drawn once. */
    public static function heading(string $text): array
    {
        return ['heading' => $text];
    }

    public function isSeparator(int $index): bool
    {
        return isset($this->items[$index]['separator']);
    }

    public function isHeading(int $index): bool
    {
        return isset($this->items[$index]['heading']);
    }

    /** Cells wide, as drawn: the widest label plus a space on each side (and the scrollbar). */
    public function width(): int
    {
        return $this->width + ($this->scrollbar ? 1 : 0);
    }


    public function selected(): int
    {
        return $this->selected;
    }

    /** An item's label (a heading's text; '' for a separator). */
    public function label(int $index): string
    {
        $item = $this->items[$index];

        return is_string($item) ? $item : ($item['heading'] ?? '');
    }

    /** Highlight an item; on a separator or heading, the next item after it (or before, at the end). */
    public function select(int $index): void
    {
        $index = max(0, min(count($this->items) - 1, $index));
        $this->selected = $this->nearest($index, 1) ?? $this->nearest($index, -1) ?? $this->selected;
        // scrolling up, bring the headings and separators right above the item into view (they belong to it);
        // at the end, the ones after the last item
        $from = $this->selected;
        while ($from > 0 && !is_string($this->items[$from - 1])) {
            $from--;
        }
        $to = $this->nearest($this->selected + 1, 1) === null ? count($this->items) - 1 : $this->selected;
        $top = max(min($this->top, $from), $to - $this->height + 1);
        $this->top = max(min($top, $this->selected), $this->selected - $this->height + 1); // the item always shows
    }

    /** The first item from $index on (not a separator or heading) going $dir (1 or -1), or null. */
    private function nearest(int $index, int $dir): ?int
    {
        for ($i = $index; $i >= 0 && $i < count($this->items); $i += $dir) {
            if (is_string($this->items[$i])) {
                return $i;
            }
        }

        return null;
    }

    /** @return int|null the activated index */
    public function handle(string $key): ?int
    {
        $mouse = Input::mouse($key);
        if ($mouse !== null) {
            return $this->click(...$mouse);
        }
        $last = count($this->items) - 1;
        switch ($key) {
            case 'up':
                $this->select($this->nearest($this->selected - 1, -1) ?? $this->nearest($last, -1) ?? 0);
                break;
            case 'down':
                $this->select($this->nearest($this->selected + 1, 1) ?? $this->nearest(0, 1) ?? 0);
                break;
            case 'home':
                $this->select(0);
                break;
            case 'end':
                $this->select($this->nearest($last, -1) ?? $last);
                break;
            case 'pageup':
                $target = max(0, $this->selected - $this->height);
                $this->select($this->nearest($target, -1) ?? $target);
                break;
            case 'pagedown':
                $this->select($this->selected + $this->height);
                break;
            case 'enter':
                return $this->selected;
            default:
                $ch = Input::char($key);
                $n = count($this->items);
                $from = $this->hotkeys ? 0 : $this->selected + 1; // a list: the next match, round the end
                for ($k = 0; $ch !== null && $k < $n; $k++) {
                    $i = ($from + $k) % $n;
                    $first = is_string($this->items[$i]) ? (Text::chars($this->items[$i])[0] ?? '') : '';
                    if ($first !== '' && strtolower($first) === strtolower($ch)) {
                        $this->select($i);

                        return $this->hotkeys ? $i : null;
                    }
                }
        }

        return null;
    }

    /**
     * Put it somewhere else (a Layout rectangle: ->move(...$rect)): x, y, the width (the scrollbar's column
     * included) and the rows shown; null keeps them. Longer labels are cut.
     */
    public function move(int $x, int $y, ?int $width = null, ?int $height = null): void
    {
        $this->x = $x;
        $this->y = $y;
        $this->width = $width === null ? $this->width : max(2, $width - ($this->scrollbar ? 1 : 0));
        $this->height = $height === null ? $this->height : max(1, min($height, count($this->items)));
        $this->select($this->selected); // keep it in view
    }

    /** Is the cell at x, y part of it (for mouse clicks)? */
    public function contains(int $x, int $y): bool
    {
        return $x >= $this->x && $x < $this->x + $this->width() && $y >= $this->y && $y < $this->y + $this->height;
    }

    /**
     * A click picks the item under it (in a list, $hotkeys false: highlights it, and a second click picks it).
     * A press on the scrollbar, then dragging, moves through the list.
     */
    private function click(string $button, int $x, int $y, string $action): ?int
    {
        if ($button !== 'left') {
            return null;
        }
        if ($action === 'press') {
            $this->dragging = $this->scrollbar !== null && $x === $this->x + $this->width && $this->contains($x, $y);
        }
        if ($this->dragging) {
            $n = count($this->items);
            $this->select((int) round(max(0, min(1, ($y - $this->y) / max(1, $this->height - 1))) * ($n - 1)));

            return null;
        }
        $i = $this->top + $y - $this->y;
        if ($action !== 'press' || !$this->contains($x, $y) || !is_string($this->items[$i] ?? null)) {
            return null;
        }
        $again = $i === $this->selected;
        $this->select($i);

        return $this->hotkeys || $again ? $i : null;
    }

    public function draw(Canvas $c): void
    {
        for ($row = 0; $row < $this->height; $row++) {
            $i = $this->top + $row;
            $item = $this->items[$i];
            if (isset($item['heading'])) {
                $text = ' ' . Text::pad($item['heading'], $this->width - 1);
                $c->text($this->x, $this->y + $row, $text, $this->headingFg, $this->bg);
                continue;
            }
            if (is_array($item)) {
                $line = '';
                for ($n = 0; $n < $this->width; $n++) {
                    $line .= $item['separator'][$n % count($item['separator'])];
                }
                $c->text($this->x, $this->y + $row, $line, $this->separatorFg, $this->bg);
                continue;
            }
            $on = $this->active && $i === $this->selected;
            $label = Text::cut($item, $this->width - 2);
            $c->text(
                $this->x,
                $this->y + $row,
                ' ' . Text::pad($label, $this->width - 1),
                $on ? $this->selFg : $this->fg,
                $on ? $this->selBg : $this->bg
            );
        }
        if ($this->scrollbar) {
            $bar = $this->scrollbar;
            $bar->draw($c, $this->x + $this->width, $this->y, $this->height, count($this->items), $this->top);
        }
    }
}
