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

    private $x;
    private $y;
    private $items;
    private $width;
    private $height;
    private $selected = 0;
    private $top = 0;

    /**
     * @param array<int, string|array> $items labels, separators (see separator()) and headings (heading())
     * @param int|null $height visible rows (scrolls if fewer than items); default all
     */
    public function __construct(int $x, int $y, array $items, ?int $height = null)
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
        $this->width = 2 + max(array_map([Text::class, 'width'], $texts));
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

    /** Cells wide, as drawn: the widest label plus a space on each side. */
    public function width(): int
    {
        return $this->width;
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
                foreach ($this->items as $i => $label) {
                    $first = is_string($label) ? (Text::chars($label)[0] ?? '') : '';
                    if ($ch !== null && $first !== '' && strtolower($first) === strtolower($ch)) {
                        $this->select($i);

                        return $i;
                    }
                }
        }

        return null;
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
            $on = $i === $this->selected;
            $c->text(
                $this->x,
                $this->y + $row,
                ' ' . Text::pad($item, $this->width - 1),
                $on ? $this->selFg : $this->fg,
                $on ? $this->selBg : $this->bg
            );
        }
    }
}
