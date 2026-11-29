<?php

declare(strict_types=1);

namespace Nitzer\Widget;

use Nitzer\Canvas;
use Nitzer\Color;
use Nitzer\Input;
use Nitzer\Text;

/**
 * A tree view of a multidimensional array: a key with an array is a branch titled by the key, any other value
 * is a leaf titled by the value (a string key with a value that is not an array: titled by the key).
 *
 *   $tree = new Tree(2, 3, 40, 15, ['Files' => ['Uploads' => ['demo.zip', 'tune.mod'], 'readme.txt'], 'Messages']);
 *   // each key:  if ($tree->handle($key)) { $id = $tree->selectedId(); }   // ['Files', 'Uploads', 0]
 *   $tree->draw($canvas);
 *
 * Keys: up/down, home/end, pageup/pagedown move; right opens a branch (or steps into an open one), left closes
 * it (or steps out to its parent); space toggles a branch; enter toggles a branch or picks a leaf (handle()
 * returns true). Branches start closed unless $open is true. It scrolls when there are more rows than $height.
 *
 * The guide lines and the open/closed markers are public (UTF8 by default, ASCII below), and so are the colors.
 * Give it a Scrollbar and it takes the last column.
 *
 * Mouse (Config mouse): a click focuses a row; a click on the focused row toggles a branch or picks a leaf
 * (handle() returns true), and a click on a branch's marker toggles it at once. A press on the scrollbar, and
 * dragging, moves through the rows.
 *
 * A static tree, fully open: on a Canvas, new Tree(..., true) with $active = false and no handle() calls; as
 * text, Tree::lines($items) (Console::tree() prints it).
 */
final class Tree
{
    /** [branch, last branch, line through, blank, closed, open] */
    public const UTF8 = ['├─ ', '└─ ', '│  ', '   ', '▸ ', '▾ '];
    public const ASCII = ['|- ', '`- ', '|  ', '   ', '+ ', '- '];

    /** @var string[] see UTF8 */
    public $guides = self::UTF8;
    /** @var Color|null */
    public $guideFg;
    /** @var Color|null */
    public $branchFg;
    /** @var Color|null */
    public $leafFg;
    /** @var Color|null */
    public $bg;
    /** @var Color|null */
    public $focusFg;
    /** @var Color|null */
    public $focusBg;
    /** @var bool show the highlight (turn off when another widget has the focus) */
    public $active = true;
    /** @var Scrollbar|null */
    public $scrollbar;

    private $x;
    private $y;
    /** @var int */
    private $width;
    /** @var int */
    private $height;
    /** @var array[] [title, children (null for a leaf), its key in the array] */
    private $nodes;
    /** @var bool[] open branches, keyed by their position (a path of indexes: duplicate titles are fine) */
    private $opened = [];
    /** @var string the focused row's path key */
    private $focus = '';
    private $top = 0;
    /** @var bool a press on the scrollbar: drags move through the rows until the next press */
    private $dragging = false;

    /** @param array $items see the class comment */
    public function __construct(int $x, int $y, int $width, int $height, array $items, bool $open = false)
    {
        $this->x = $x;
        $this->y = $y;
        $this->width = max(1, $width);
        $this->height = max(1, $height);
        $this->nodes = self::nodes($items);
        if ($this->nodes === []) {
            throw new \InvalidArgumentException('A tree needs at least one item');
        }
        if ($open) {
            $this->openAll($this->nodes, []);
        }
        $this->focus = $this->rows()[0]['key'];
        $this->guideFg = Color::ansi(Color::DARK_GRAY);
        $this->branchFg = Color::ansi(Color::YELLOW);
        $this->leafFg = Color::ansi(Color::LIGHT_GRAY);
        $this->focusFg = Color::ansi(Color::WHITE);
        $this->focusBg = Color::ansi(Color::BLUE);
    }

    /**
     * The focused node's unique id: the keys that lead to it in the array, so $items[$id[0]][$id[1]]... is it.
     * ['File areas', 'Uploads', 1] is the second item under 'Uploads', whatever its title.
     *
     * @return array<int, int|string>
     */
    public function selectedId(): array
    {
        $nodes = $this->nodes;
        $id = [];
        foreach ($this->row()['ids'] as $i) {
            [, $children, $key] = $nodes[$i];
            $id[] = $key;
            $nodes = $children ?? [];
        }

        return $id;
    }

    /**
     * The titles from the top down to the focused row: for showing, not for finding it (titles can repeat;
     * selectedId() can not).
     *
     * @return string[]
     */
    public function selected(): array
    {
        return $this->row()['path'];
    }

    /** @return bool true when enter picked a leaf */
    public function handle(string $key): bool
    {
        $mouse = Input::mouse($key);
        if ($mouse !== null) {
            return $this->click(...$mouse);
        }
        $rows = $this->rows();
        $i = $this->index($rows);
        $row = $rows[$i];
        $n = count($rows);
        $moves = ['up' => -1, 'down' => 1, 'pageup' => -$this->height, 'pagedown' => $this->height,
            'home' => -$n, 'end' => $n];
        if (isset($moves[$key])) {
            $this->focus = $rows[max(0, min($n - 1, $i + $moves[$key]))]['key'];
        } elseif ($key === 'right' && $row['branch']) {
            if (isset($this->opened[$row['key']]) && isset($rows[$i + 1]) && $rows[$i + 1]['depth'] > $row['depth']) {
                $this->focus = $rows[$i + 1]['key'];
            }
            $this->opened[$row['key']] = true;
        } elseif ($key === 'left') {
            if ($row['branch'] && isset($this->opened[$row['key']])) {
                unset($this->opened[$row['key']]);
            } elseif ($row['depth'] > 0) {
                $this->focus = self::key(array_slice($row['ids'], 0, -1));
            }
        } elseif (($key === 'space' || $key === 'enter') && $row['branch']) {
            $this->toggle($row['key']);
        } elseif ($key === 'enter') {
            return true;
        }

        return false;
    }

    /**
     * The whole tree, every branch open, as plain lines: for line-oriented output.
     *
     * @param string[] $guides see UTF8
     * @return string[]
     */
    public static function lines(array $items, array $guides = self::UTF8): array
    {
        if ($items === []) {
            return [];
        }
        $tree = new self(0, 0, 1, 1, $items, true);
        $tree->guides = $guides;

        return array_map(function (array $row) use ($tree): string {
            return $tree->guide($row) . $tree->label($row);
        }, $tree->rows());
    }

    /**
     * Put it somewhere else (a Layout rectangle: ->move(...$rect)): x, y, width and height; null keeps them.
     */
    public function move(int $x, int $y, ?int $width = null, ?int $height = null): void
    {
        $this->x = $x;
        $this->y = $y;
        $this->width = max(1, $width ?? $this->width);
        $this->height = max(1, $height ?? $this->height);
    }

    /** Is the cell at x, y part of it (for mouse clicks)? */
    public function contains(int $x, int $y): bool
    {
        return $x >= $this->x && $x < $this->x + $this->width && $y >= $this->y && $y < $this->y + $this->height;
    }

    private function click(string $button, int $x, int $y, string $action): bool
    {
        if ($button !== 'left') {
            return false;
        }
        $rows = $this->rows();
        if ($action === 'press') {
            $bar = $this->scrollbar !== null && $x === $this->x + $this->width - 1;
            $this->dragging = $bar && $this->contains($x, $y);
        }
        if ($this->dragging) {
            $at = max(0, min(1, ($y - $this->y) / max(1, $this->height - 1)));
            $this->focus = $rows[(int) round($at * (count($rows) - 1))]['key'];

            return false;
        }
        $row = $rows[$this->top + $y - $this->y] ?? null;
        if ($action !== 'press' || $row === null || !$this->contains($x, $y)) {
            return false;
        }
        $from = $this->x + Text::width($this->guide($row));
        $marker = $row['branch'] && $x >= $from && $x < $from + Text::width($this->guides[4]);
        $again = $row['key'] === $this->focus;
        $this->focus = $row['key'];
        if ($row['branch'] && ($again || $marker)) {
            $this->toggle($row['key']);

            return false;
        }

        return $again && !$row['branch'];
    }

    public function draw(Canvas $c): void
    {
        $rows = $this->rows();
        $i = $this->index($rows);
        $this->top = max(min($this->top, $i), $i - $this->height + 1, 0);
        $this->top = min($this->top, max(0, count($rows) - $this->height));
        $c->fill($this->x, $this->y, $this->width, $this->height, ' ', null, $this->bg);
        $width = $this->width - ($this->scrollbar ? 1 : 0);
        if ($this->scrollbar) {
            $this->scrollbar->draw($c, $this->x + $width, $this->y, $this->height, count($rows), $this->top);
        }
        foreach (array_slice($rows, $this->top, $this->height) as $n => $row) {
            $y = $this->y + $n;
            $guide = $this->guide($row);
            $c->text($this->x, $y, self::cut($guide, $width), $this->guideFg, $this->bg);
            $title = $this->label($row);
            $focused = $this->active && $row['key'] === $this->focus;
            $room = $width - Text::width($guide);
            if ($room > 0) {
                $c->text(
                    $this->x + Text::width($guide),
                    $y,
                    self::cut($title, $room),
                    $focused ? $this->focusFg : ($row['branch'] ? $this->branchFg : $this->leafFg),
                    $focused ? $this->focusBg : $this->bg
                );
            }
        }
    }

    /** The guide lines in front of a row. */
    private function guide(array $row): string
    {
        $guide = '';
        foreach ($row['lasts'] as $d => $last) {
            $deepest = $d === count($row['lasts']) - 1;
            $guide .= $this->guides[$deepest ? ($last ? 1 : 0) : ($last ? 3 : 2)];
        }

        return $guide;
    }

    /** A row's title, with the open/closed marker in front of a branch. */
    private function label(array $row): string
    {
        return ($row['branch'] ? $this->guides[isset($this->opened[$row['key']]) ? 5 : 4] : '') . $row['title'];
    }

    /**
     * The rows that can be seen: the top level, and inside every open branch.
     *
     * @return array[] each [key, ids, path (titles), title, depth, branch, lasts: per level, is it the last one]
     */
    private function rows(): array
    {
        $rows = [];
        $walk = function (array $nodes, array $ids, array $path, array $lasts) use (&$walk, &$rows): void {
            $count = count($nodes);
            foreach ($nodes as $i => [$title, $children]) {
                $here = array_merge($ids, [$i]);
                $key = self::key($here);
                $flags = array_merge($lasts, [$i === $count - 1]);
                $rows[] = ['key' => $key, 'ids' => $here, 'path' => array_merge($path, [$title]), 'title' => $title,
                    'depth' => count($ids), 'branch' => $children !== null, 'lasts' => array_slice($flags, 1)];
                if ($children !== null && isset($this->opened[$key])) {
                    $walk($children, $here, array_merge($path, [$title]), $flags);
                }
            }
        };
        $walk($this->nodes, [], [], []);

        return $rows;
    }

    private function row(): array
    {
        $rows = $this->rows();

        return $rows[$this->index($rows)];
    }

    /** The focused row's index; when it is inside a branch just closed, the nearest open parent's. */
    private function index(array $rows): int
    {
        $keys = array_column($rows, 'key');
        $path = json_decode($this->focus, true) ?: [];
        while ($path !== []) {
            $at = array_search(self::key($path), $keys, true);
            if ($at !== false) {
                $this->focus = $keys[$at];

                return $at;
            }
            array_pop($path);
        }
        $this->focus = $keys[0];

        return 0;
    }

    private function toggle(string $key): void
    {
        if (isset($this->opened[$key])) {
            unset($this->opened[$key]);
        } else {
            $this->opened[$key] = true;
        }
    }

    private function openAll(array $nodes, array $ids): void
    {
        foreach ($nodes as $i => [, $children]) {
            if ($children !== null) {
                $here = array_merge($ids, [$i]);
                $this->opened[self::key($here)] = true;
                $this->openAll($children, $here);
            }
        }
    }

    /** @return array[] [title, children or null] */
    private static function nodes(array $items): array
    {
        $nodes = [];
        foreach ($items as $k => $v) {
            if (is_array($v)) {
                $nodes[] = [(string) $k, self::nodes($v), $k];
            } else {
                $nodes[] = [is_string($k) ? $k : (string) $v, null, $k];
            }
        }

        return $nodes;
    }

    /** @param int[] $path */
    private static function key(array $path): string
    {
        return (string) json_encode($path, JSON_UNESCAPED_UNICODE);
    }

    private static function cut(string $s, int $width): string
    {
        return Text::cut($s, $width);
    }
}
