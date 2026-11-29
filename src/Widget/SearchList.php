<?php

declare(strict_types=1);

namespace Nitzer\Widget;

use Nitzer\Ansi;
use Nitzer\Canvas;
use Nitzer\Color;
use Nitzer\Input;
use Nitzer\Text;

/**
 * A list with a search line on top: typing narrows it, fuzzy like fzf. 'gc' finds "General chat"; items that
 * hold the text as typed come first (the earlier it starts, the better), then the ones that only have its
 * letters in order (the closer together, the better).
 *
 *   $areas = new SearchList(4, 4, 30, 12, $names);   // 12 rows: the search line and 11 of the list
 *   $i = $areas->handle($key);                       // the index in $names on enter or a click, else null
 *   $areas->draw($canvas);
 *
 * Keys: letters, digits and space type, backspace takes one back, ctrl-u clears; up/down, pageup/pagedown,
 * home/end move; enter picks; esc clears the search (handle() returns null, so esc on an empty search is
 * yours, to leave). A paste types its text. Mouse: a click on an item picks it, the wheel moves, the
 * scrollbar drags.
 *
 * ponytail: the matched letters aren't highlighted; Menu would need per-character colors for that.
 */
final class SearchList
{
    /** @var string before the search text */
    public $prompt = 'Search: ';
    /** @var Color|null the search line */
    public $queryFg;
    /** @var Color|null */
    public $queryBg;
    /** @var Color|null the "3/120" count at the right of the search line */
    public $countFg;
    /** @var Color|null the list */
    public $fg;
    /** @var Color|null */
    public $bg;
    /** @var Color|null the highlighted item */
    public $selFg;
    /** @var Color|null */
    public $selBg;
    /** @var Scrollbar|null drawn when the matches are more than the rows */
    public $scrollbar;
    /** @var bool show the cursor and the highlight */
    public $active = true;

    private $x;
    private $y;
    /** @var int */
    private $width;
    /** @var int */
    private $height;
    /** @var string[] */
    private $items;
    private $query = '';
    /** @var Menu|null the matches; null when there are none */
    private $list;
    /** @var int[] the item indexes in the list, best match first */
    private $shown = [];

    /**
     * @param string[] $items
     * @param int      $height rows in all: the search line, then the list
     */
    public function __construct(int $x, int $y, int $width, int $height, array $items)
    {
        if ($items === []) {
            throw new \InvalidArgumentException('A search list needs at least one item');
        }
        $this->x = $x;
        $this->y = $y;
        $this->width = max(4, $width);
        $this->height = max(2, $height);
        $this->items = array_values(array_map('strval', $items));
        $this->queryFg = Color::ansi(Color::YELLOW);
        $this->countFg = Color::ansi(Color::DARK_GRAY);
        $this->fg = Color::ansi(Color::LIGHT_GRAY);
        $this->selFg = Color::ansi(Color::WHITE);
        $this->selBg = Color::ansi(Color::BLUE);
        $this->scrollbar = new Scrollbar();
        $this->search('');
    }

    /** What has been typed. */
    public function query(): string
    {
        return $this->query;
    }

    /** Search for $query, as if typed. */
    public function search(string $query): void
    {
        $this->query = $query;
        $scores = [];
        foreach ($this->items as $i => $label) {
            $score = self::score($query, $label);
            if ($score !== null) {
                $scores[$i] = $score;
            }
        }
        $this->shown = array_keys($scores);
        usort($this->shown, function (int $a, int $b) use ($scores): int {
            return [$scores[$a], $a] <=> [$scores[$b], $b]; // the list's own order among equals
        });
        $this->list = null;
        if ($this->shown !== []) {
            $labels = array_map(function (int $i): string {
                return $this->items[$i];
            }, $this->shown);
            $rows = $this->height - 1;
            $bar = count($labels) > $rows && $this->scrollbar ? 1 : 0;
            $this->list = new Menu($this->x, $this->y + 1, $labels, $rows, $this->width - $bar);
            $this->list->hotkeys = false;
        }
    }

    /** @return int|null the index (in the items given) of the highlighted match; null with no matches */
    public function selected(): ?int
    {
        return $this->list === null ? null : $this->shown[$this->list->selected()];
    }

    /** @return int[] the indexes of the matching items, best first */
    public function matches(): array
    {
        return $this->shown;
    }

    /**
     * How well $label matches $query, lower is better; null for no match. Case doesn't count. The text as
     * typed scores where it starts in the label (0 to 999); only its letters in order, 1000 and up, more the
     * further apart they are. An empty query matches everything equally.
     *
     * ponytail: the letters are found left to right, first come first; fzf looks for the tightest group.
     */
    public static function score(string $query, string $label): ?int
    {
        $q = self::lower($query);
        $l = self::lower($label);
        $at = $q === '' ? 0 : strpos($l, $q);
        if ($at !== false) {
            return min(999, $at); // bytes, not characters: only the order counts
        }
        $chars = Text::chars($l);
        $first = null;
        $i = 0;
        foreach (Text::chars($q) as $ch) {
            while ($i < count($chars) && $chars[$i] !== $ch) {
                $i++;
            }
            if ($i === count($chars)) {
                return null;
            }
            $first = $first ?? $i;
            $i++;
        }

        return 1000 + $i - (int) $first;
    }

    /** @return int|null the index (in the items given) of the item picked: enter or a click */
    public function handle(string $key): ?int
    {
        $mouse = Input::mouse($key);
        if ($mouse !== null) { // a click on an item picks it at once; the scrollbar and the wheel only move
            if ($this->list === null) {
                return null;
            }
            [, $x, $y, $action] = $mouse;
            $item = $action === 'press' && $this->list->contains($x, $y)
                && !($this->list->scrollbar !== null && $x === $this->x + $this->list->width() - 1);
            $this->list->handle($key);

            return $item && $mouse[0] === 'left' ? $this->shown[$this->list->selected()] : null;
        }
        $paste = Input::paste($key);
        if ($paste !== null) {
            $this->search($this->query . implode('', array_map([Input::class, 'char'], Input::typed($paste))));

            return null;
        }
        $ch = Input::char($key);
        if ($ch !== null) {
            $this->search($this->query . $ch);
        } elseif ($key === 'backspace') {
            $this->search(implode('', array_slice(Text::chars($this->query), 0, -1)));
        } elseif ($key === 'ctrl-u' || $key === 'esc') {
            $this->search('');
        } elseif ($this->list !== null) {
            $r = $this->list->handle($key);

            return $r === null ? null : $this->shown[$r];
        }

        return null;
    }

    /** Put it somewhere else (a Layout rectangle: ->move(...$rect)); null keeps the width or the rows. */
    public function move(int $x, int $y, ?int $width = null, ?int $height = null): void
    {
        $at = $this->list !== null ? $this->list->selected() : 0;
        $this->x = $x;
        $this->y = $y;
        $this->width = max(4, $width ?? $this->width);
        $this->height = max(2, $height ?? $this->height);
        $this->search($this->query);
        if ($this->list !== null) {
            $this->list->select($at);
        }
    }

    /** Is the cell at x, y part of it (for mouse clicks)? */
    public function contains(int $x, int $y): bool
    {
        return $x >= $this->x && $x < $this->x + $this->width && $y >= $this->y && $y < $this->y + $this->height;
    }

    public function draw(Canvas $c): void
    {
        $count = count($this->shown) . '/' . count($this->items);
        $room = max(1, $this->width - Text::width($this->prompt) - Text::width($count) - 2);
        $shown = Text::tail($this->query, $room - 1); // the end of a long search
        $c->text($this->x, $this->y, Text::pad($this->prompt . $shown, $this->width), $this->queryFg, $this->queryBg);
        if ($this->active) {
            $c->put(
                $this->x + Text::width($this->prompt . $shown),
                $this->y,
                ' ',
                $this->queryFg,
                $this->queryBg,
                Ansi::REVERSE | Ansi::BLINK
            );
        }
        $c->text($this->x + $this->width - Text::width($count), $this->y, $count, $this->countFg, $this->queryBg);
        $c->fill($this->x, $this->y + 1, $this->width, $this->height - 1, ' ', $this->fg, $this->bg);
        if ($this->list === null) {
            $c->text($this->x + 1, $this->y + 1, Text::cut('No matches', $this->width - 1), $this->countFg, $this->bg);

            return;
        }
        $this->list->fg = $this->fg;
        $this->list->bg = $this->bg;
        $this->list->selFg = $this->selFg;
        $this->list->selBg = $this->selBg;
        $this->list->active = $this->active;
        $this->list->scrollbar = count($this->shown) > $this->height - 1 ? $this->scrollbar : null;
        $this->list->draw($c);
    }

    private static function lower(string $s): string
    {
        return function_exists('mb_strtolower') ? mb_strtolower($s) : strtolower($s);
    }
}
