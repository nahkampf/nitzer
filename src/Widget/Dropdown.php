<?php

declare(strict_types=1);

namespace Nitzer\Widget;

use Nitzer\Ansi;
use Nitzer\Canvas;
use Nitzer\Color;
use Nitzer\Input;
use Nitzer\Text;

/**
 * A field that opens a list to pick its value from. With $filter it is a combo box: typing goes into the
 * field and the list shows only the items containing what was typed; enter takes the highlighted item, or
 * the text as typed when nothing matches.
 *
 *   $baud = new Dropdown(4, 5, 12, ['300', '1200', '2400', '9600']);
 *   $city = new Dropdown(4, 7, 20, $cities, true);           // a combo box
 *   if ($baud->handle($key)) { $rate = $baud->text(); }      // or put them in a Focus
 *   $baud->draw($canvas);
 *
 * Keys, closed: enter, space or down open the list (a combo box: enter takes the text, space types one);
 * a letter opens it on the next item starting with it. Open: up/down, pageup/pagedown, home/end move, enter
 * picks (handle() returns true), esc closes. Losing the focus ($active false) closes it too.
 *
 * Mouse (Config mouse): a click on the field opens or closes the list, a click on an item picks it, a click
 * elsewhere closes it; the wheel moves like up/down, and the list's scrollbar can be dragged.
 *
 * The list is drawn under the field and over whatever is there: draw the dropdown last, or let a Focus do it
 * (it draws the focused widget last). $height rows show at a time, with $scrollbar when there are more.
 */
final class Dropdown
{
    /** @var Color|null the field */
    public $fg;
    /** @var Color|null */
    public $bg;
    /** @var Color|null the field while it has the focus */
    public $focusFg;
    /** @var Color|null */
    public $focusBg;
    /** @var string drawn at the right end of the field */
    public $arrow = '▼';
    /** @var Color|null the list */
    public $listFg;
    /** @var Color|null */
    public $listBg;
    /** @var Color|null the highlighted item */
    public $selFg;
    /** @var Color|null */
    public $selBg;
    /** @var Scrollbar|null in the list's last column, when it has more items than rows */
    public $scrollbar;
    /** @var bool show the focus; when another widget gets it, the list closes */
    public $active = true;

    private $x;
    private $y;
    /** @var int */
    private $width;
    private $items;
    private $filter;
    private $height;
    private $text = '';
    private $query = '';
    /** @var Menu|null the open list */
    private $list;
    /** @var int[] the item indexes in the open list */
    private $shown = [];

    /**
     * @param string[] $items
     * @param bool     $filter a combo box: type to narrow the list, or to enter a value that isn't in it
     * @param int      $height list rows shown at a time
     */
    public function __construct(int $x, int $y, int $width, array $items, bool $filter = false, int $height = 8)
    {
        if ($items === []) {
            throw new \InvalidArgumentException('A dropdown needs at least one item');
        }
        $this->x = $x;
        $this->y = $y;
        $this->width = max(3, $width);
        $this->items = array_values(array_map('strval', $items));
        $this->filter = $filter;
        $this->height = max(1, $height);
        if (!$filter) {
            $this->select(0);
        }
        $this->fg = Color::ansi(Color::WHITE);
        $this->bg = Color::ansi(Color::BLUE);
        $this->focusFg = Color::ansi(Color::BLACK);
        $this->focusBg = Color::ansi(Color::CYAN);
        $this->listFg = Color::ansi(Color::BLACK);
        $this->listBg = Color::ansi(Color::LIGHT_GRAY);
        $this->selFg = Color::ansi(Color::WHITE);
        $this->selBg = Color::ansi(Color::BLUE);
        $this->scrollbar = new Scrollbar('░', '█', Color::ansi(Color::DARK_GRAY), Color::ansi(Color::BLUE));
    }

    /** The value in the field. */
    public function text(): string
    {
        return $this->text;
    }

    /** @return int|null the index of the item in the field; null when a combo box holds text of its own */
    public function selected(): ?int
    {
        $i = array_search($this->text, $this->items, true);

        return $i === false ? null : $i;
    }

    public function select(int $index): void
    {
        if (isset($this->items[$index])) {
            $this->text = $this->items[$index];
        }
    }

    public function isOpen(): bool
    {
        return $this->list !== null;
    }

    /** @return bool true when a value was picked */
    public function handle(string $key): bool
    {
        $mouse = Input::mouse($key);
        if ($mouse !== null) {
            return $this->click($key, ...$mouse);
        }
        $paste = Input::paste($key);
        if ($paste !== null) { // a combo box types it; a plain dropdown has nothing to type into
            foreach ($this->filter ? Input::typed($paste) : [] as $k) {
                $this->handle($k);
            }

            return false;
        }
        $ch = Input::char($key);
        if ($this->filter && ($ch !== null || $key === 'backspace' || ($key === 'esc' && !$this->isOpen()))) {
            $this->text = $key === 'esc' ? '' : ($ch !== null ? $this->text . $ch
                : implode('', array_slice(Text::chars($this->text), 0, -1)));
            $this->query = $this->text;
            if ($key !== 'esc') {
                $this->open();
            }

            return false;
        }
        if (!$this->isOpen()) {
            if ($this->filter && $key === 'enter') {
                return true; // the text as typed
            }
            if (in_array($key, ['enter', 'space', 'down'], true) || $ch !== null) {
                $this->query = '';
                $this->open();
                if ($ch !== null && $this->list) {
                    $this->list->handle($key);
                }
            }

            return false;
        }
        if ($key === 'esc') {
            $this->close();
        } elseif ($key === 'enter') {
            if ($this->list !== null && $this->shown !== []) {
                $this->select($this->shown[$this->list->selected()]);
            }
            $this->close();

            return true;
        } elseif ($this->list !== null) {
            $this->list->handle($key);
        }

        return false;
    }

    /**
     * Put it somewhere else (a Layout rectangle: ->move(...$rect)): x, y and the width of the field; null
     * keeps it. The list's rows are a setting of their own, so a height is ignored.
     */
    public function move(int $x, int $y, ?int $width = null, ?int $height = null): void
    {
        $this->x = $x;
        $this->y = $y;
        $this->width = max(3, $width ?? $this->width);
        if ($this->list !== null) {
            $at = $this->list->selected();
            $this->open(); // again, at the new place
            $this->list->select($at);
        }
    }

    /** Is the cell at x, y part of it: the field, or the open list (for mouse clicks)? */
    public function contains(int $x, int $y): bool
    {
        $field = $y === $this->y && $x >= $this->x && $x < $this->x + $this->width;

        return $field || ($this->list !== null && $this->list->contains($x, $y));
    }

    private function click(string $key, string $button, int $x, int $y, string $action): bool
    {
        if ($button !== 'left') {
            return false;
        }
        if ($this->list !== null && ($action === 'drag' || $this->list->contains($x, $y))) {
            $bar = $this->list->scrollbar !== null && $x === $this->x + $this->list->width() - 1;
            $this->list->handle($key); // highlights the item, or (on the scrollbar) scrolls
            if ($action === 'press' && !$bar) {
                $this->select($this->shown[$this->list->selected()]);
                $this->close();

                return true;
            }

            return false;
        }
        if ($action === 'press' && $this->contains($x, $y)) { // the field
            if ($this->list !== null) {
                $this->close();
            } else {
                $this->query = '';
                $this->open();
            }
        } elseif ($action === 'press') {
            $this->close(); // a click somewhere else
        }

        return false;
    }

    public function draw(Canvas $c): void
    {
        if (!$this->active) {
            $this->close();
        }
        $fg = $this->active ? $this->focusFg : $this->fg;
        $bg = $this->active ? $this->focusBg : $this->bg;
        $room = $this->width - 2;
        $cursor = $this->filter && $this->active;
        $shown = Text::tail($this->text, $room - ($cursor ? 1 : 0)); // the end of long text
        $c->text($this->x, $this->y, Text::pad($shown, $room + 1), $fg, $bg);
        $c->text($this->x + $this->width - 1, $this->y, $this->arrow, $fg, $bg);
        if ($cursor) {
            $c->put($this->x + Text::width($shown), $this->y, ' ', $fg, $bg, Ansi::REVERSE | Ansi::BLINK);
        }
        if ($this->list === null) {
            return;
        }
        $this->list->fg = $this->listFg;
        $this->list->bg = $this->listBg;
        $this->list->selFg = $this->selFg;
        $this->list->selBg = $this->selBg;
        $bar = $this->scrollbar;
        if ($bar && $bar->trackBg === null) {
            $bar->trackBg = $bar->thumbBg = $this->listBg; // not a strip of the terminal's own background
        }
        $this->list->scrollbar = count($this->shown) > $this->height ? $bar : null;
        $this->list->draw($c);
    }

    /** Open the list on the items matching the query (all of them without one). */
    private function open(): void
    {
        $this->shown = [];
        foreach ($this->items as $i => $label) {
            if ($this->query === '' || stripos($label, $this->query) !== false) {
                $this->shown[] = $i;
            }
        }
        if ($this->shown === []) {
            $this->list = null;

            return;
        }
        $rows = min($this->height, count($this->shown));
        $bar = count($this->shown) > $rows && $this->scrollbar ? 1 : 0;
        $labels = array_map(function (int $i): string {
            return $this->items[$i];
        }, $this->shown);
        $this->list = new Menu($this->x, $this->y + 1, $labels, $rows, $this->width - $bar);
        $this->list->hotkeys = false;
        $at = array_search($this->selected(), $this->shown, true);
        if ($this->query === '' && $at !== false) {
            $this->list->select($at);
        }
    }

    private function close(): void
    {
        $this->list = null;
    }
}
