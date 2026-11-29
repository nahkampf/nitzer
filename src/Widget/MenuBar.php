<?php

declare(strict_types=1);

namespace Nitzer\Widget;

use Nitzer\Canvas;
use Nitzer\Color;
use Nitzer\Input;
use Nitzer\Text;

/**
 * A menu bar whose entries can fold out into submenus. Items are labels; give a label a list of strings to
 * make it a dropdown ('-' in that list is a separator):
 *
 *   new MenuBar(0, 0, ['File' => ['New', 'Open', '-', 'Exit'], 'Edit' => ['Undo'], 'Help']);
 *
 * Each label is padded with a space either side. handle() takes key names from Input and returns the
 * activated entry as a path, 'Help' or 'File/Open', otherwise null.
 *
 *   closed: left/right/home/end move; Enter or Down opens a dropdown (or activates a plain label);
 *           a label's first letter selects it and opens it or activates it
 *   open:   up/down/home/end move in the dropdown, Enter activates, left/right switch dropdown,
 *           a letter activates the entry starting with it, Esc closes (see isOpen())
 *
 * Mouse (Config mouse): a click on a label opens its dropdown (or activates a plain label; a second click
 * closes it), a click on an entry activates it, a click anywhere else closes the dropdown.
 *
 * The bar draws only its labels, so put your own background behind it for a full-width bar. The dropdown is
 * drawn last (call draw() after the rest of the screen) and slides left to stay on the canvas.
 * ponytail: one level of submenus, no scrolling; a bar wider than the canvas is clipped.
 */
final class MenuBar
{
    // top and bottom tee glyphs for separators; styles without them just get the line inside the frame
    private const TEES = ['single' => ['├', '┤'], 'double' => ['╟', '╢'], 'turbo' => ['╟', '╢']];

    /** @var Color|null bar label */
    public $fg;
    /** @var Color|null */
    public $bg;
    /** @var Color|null selected label */
    public $selFg;
    /** @var Color|null */
    public $selBg;
    /** @var Color|null dropdown text */
    public $dropFg;
    /** @var Color|null dropdown background */
    public $dropBg;
    /** @var Color|null highlighted dropdown entry */
    public $dropSelFg;
    /** @var Color|null */
    public $dropSelBg;
    /** @var Color|null dropdown frame */
    public $borderFg;
    /** @var string a Canvas::styles() name for the dropdown frame */
    public $style = 'single';
    /** @var bool */
    public $shadow = true;
    /** @var Color|null null = classic dark gray on black */
    public $shadowFg;
    /** @var Color|null */
    public $shadowBg;

    private $x;
    private $y;
    private $labels = [];
    private $subs = [];
    private $gap;
    private $selected = 0;
    private $open = false;
    private $sub = 0;
    /** @var int[]|null [x, y, w, h] of the open dropdown as last drawn */
    private $drop;

    /**
     * @param array<int|string, mixed> $items 'Label' for a plain entry, or 'Label' => ['entry', '-', ...]
     * @param int                      $gap   blank cells between the labels
     */
    public function __construct(int $x, int $y, array $items, int $gap = 0)
    {
        foreach ($items as $key => $value) {
            if (is_string($key)) {
                $this->labels[] = $key;
                $this->subs[] = array_values((array) $value);
            } else {
                $this->labels[] = (string) $value;
                $this->subs[] = [];
            }
        }
        if ($this->labels === []) {
            throw new \InvalidArgumentException('A menu bar needs at least one item');
        }
        $this->x = $x;
        $this->y = $y;
        $this->gap = max(0, $gap);
        $this->fg = Color::ansi(Color::LIGHT_GRAY);
        $this->selFg = Color::ansi(Color::WHITE);
        $this->selBg = Color::ansi(Color::BLUE);
        $this->dropFg = Color::ansi(Color::BLACK);
        $this->dropBg = Color::ansi(Color::LIGHT_GRAY);
        $this->dropSelFg = Color::ansi(Color::BLACK);
        $this->dropSelBg = Color::ansi(Color::GREEN);
        $this->borderFg = Color::ansi(Color::WHITE);
    }

    public function selected(): int
    {
        return $this->selected;
    }

    public function select(int $index): void
    {
        $this->selected = max(0, min(count($this->labels) - 1, $index));
        $this->open = false;
    }

    public function label(int $index): string
    {
        return $this->labels[$index];
    }

    public function isOpen(): bool
    {
        return $this->open;
    }

    public function close(): void
    {
        $this->open = false;
    }

    /** Width of the bar in cells, gaps included. */
    public function width(): int
    {
        return array_sum(array_map(function (string $label): int {
            return Text::width($label) + 2;
        }, $this->labels)) + $this->gap * (count($this->labels) - 1);
    }

    /** @return string|null the activated entry: 'Help' or 'File/Open' */
    public function handle(string $key): ?string
    {
        $mouse = Input::mouse($key);
        if ($mouse !== null) {
            return $this->click(...$mouse);
        }
        return $this->open ? $this->handleOpen($key) : $this->handleClosed($key);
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

    /** Is the cell at x, y part of it: a label, or the open dropdown (for mouse clicks)? */
    public function contains(int $x, int $y): bool
    {
        if ($this->drop !== null) {
            [$dx, $dy, $dw, $dh] = $this->drop;
            if ($x >= $dx && $x < $dx + $dw && $y >= $dy && $y < $dy + $dh) {
                return true;
            }
        }
        $w = $this->gap * (count($this->labels) - 1);
        foreach ($this->labels as $label) {
            $w += Text::width($label) + 2;
        }

        return $y === $this->y && $x >= $this->x && $x < $this->x + $w;
    }

    private function click(string $button, int $x, int $y, string $action): ?string
    {
        if ($button !== 'left' || $action !== 'press') {
            return null;
        }
        if ($this->open && $this->drop !== null) {
            [$dx, $dy, $dw, $dh] = $this->drop;
            $i = $y - $dy - 1;
            if ($x > $dx && $x < $dx + $dw - 1 && $i >= 0 && $i < $dh - 2) {
                return $this->subs[$this->selected][$i] === '-' ? null : $this->finish($i);
            }
        }
        $at = $this->x;
        foreach ($this->labels as $i => $label) {
            $w = Text::width($label) + 2;
            if ($y === $this->y && $x >= $at && $x < $at + $w) {
                $again = $this->open && $this->selected === $i;
                $this->open = false;
                $this->selected = $i;

                return $again ? null : $this->activate();
            }
            $at += $w + $this->gap;
        }
        $this->open = false; // a click somewhere else

        return null;
    }

    public function draw(Canvas $c): void
    {
        $x = $this->x;
        $dropX = $x;
        foreach ($this->labels as $i => $label) {
            $on = $i === $this->selected;
            $c->text($x, $this->y, ' ' . $label . ' ', $on ? $this->selFg : $this->fg, $on ? $this->selBg : $this->bg);
            if ($on) {
                $dropX = $x;
            }
            $x += Text::width($label) + 2 + $this->gap;
        }
        $this->drop = null;
        if ($this->open) {
            $this->drawDropdown($c, $dropX);
        }
    }

    private function handleClosed(string $key): ?string
    {
        $n = count($this->labels);
        switch ($key) {
            case 'left':
                $this->selected = ($this->selected + $n - 1) % $n;
                break;
            case 'right':
                $this->selected = ($this->selected + 1) % $n;
                break;
            case 'home':
                $this->selected = 0;
                break;
            case 'end':
                $this->selected = $n - 1;
                break;
            case 'enter':
                return $this->activate();
            case 'down':
                return $this->subs[$this->selected] === [] ? null : $this->activate();
            default:
                $ch = Input::char($key);
                foreach ($this->labels as $i => $label) {
                    if ($ch !== null && strtolower(Text::chars($label)[0]) === strtolower($ch)) {
                        $this->selected = $i;

                        return $this->activate();
                    }
                }
        }

        return null;
    }

    private function handleOpen(string $key): ?string
    {
        $items = $this->selectable();
        $at = (int) array_search($this->sub, $items, true);
        switch ($key) {
            case 'esc':
                $this->open = false;
                break;
            case 'left':
            case 'right':
                $n = count($this->labels);
                $this->selected = ($this->selected + ($key === 'left' ? $n - 1 : 1)) % $n;
                $this->open = false;
                if ($this->subs[$this->selected] !== []) { // stay open, on the new dropdown
                    $this->activate();
                }
                break;
            case 'up':
                $this->sub = $items[($at + count($items) - 1) % count($items)];
                break;
            case 'down':
                $this->sub = $items[($at + 1) % count($items)];
                break;
            case 'home':
                $this->sub = $items[0];
                break;
            case 'end':
                $this->sub = $items[count($items) - 1];
                break;
            case 'enter':
                return $this->finish($this->sub);
            default:
                $ch = Input::char($key);
                foreach ($items as $i) {
                    $first = Text::chars($this->subs[$this->selected][$i])[0];
                    if ($ch !== null && strtolower($first) === strtolower($ch)) {
                        return $this->finish($i);
                    }
                }
        }

        return null;
    }

    /** Enter on the bar: open the dropdown, or for a plain label report it. */
    private function activate(): ?string
    {
        if ($this->subs[$this->selected] === []) {
            return $this->labels[$this->selected];
        }
        $items = $this->selectable();
        if ($items !== []) {
            $this->open = true;
            $this->sub = $items[0];
        }

        return null;
    }

    private function finish(int $entry): string
    {
        $this->open = false;

        return $this->labels[$this->selected] . '/' . $this->subs[$this->selected][$entry];
    }

    /** @return int[] indexes of the current dropdown's entries that aren't separators */
    private function selectable(): array
    {
        return array_keys(array_filter($this->subs[$this->selected], function (string $entry): bool {
            return $entry !== '-';
        }));
    }

    private function drawDropdown(Canvas $c, int $x): void
    {
        $entries = $this->subs[$this->selected];
        $inner = max(array_map([Text::class, 'width'], $entries));
        $w = $inner + 4;
        $h = count($entries) + 2;
        $x = max(0, min($x, $c->width() - $w - ($this->shadow ? 2 : 0))); // stay on the canvas
        $y = $this->y + 1;
        $this->drop = [$x, $y, $w, $h];
        if ($this->shadow) {
            $c->shadow($x + 2, $y + 1, $w, $h, $this->shadowFg, $this->shadowBg);
        }
        $c->fill($x, $y, $w, $h, ' ', $this->dropFg, $this->dropBg);
        $c->box($x, $y, $w, $h, $this->style, $this->borderFg, $this->dropBg);
        foreach ($entries as $i => $entry) {
            $row = $y + 1 + $i;
            if ($entry === '-') {
                $c->text($x + 1, $row, str_repeat('─', $w - 2), $this->borderFg, $this->dropBg);
                if (isset(self::TEES[$this->style])) {
                    $c->put($x, $row, self::TEES[$this->style][0], $this->borderFg, $this->dropBg);
                    $c->put($x + $w - 1, $row, self::TEES[$this->style][1], $this->borderFg, $this->dropBg);
                }
                continue;
            }
            $on = $i === $this->sub;
            $c->text(
                $x + 1,
                $row,
                ' ' . Text::pad($entry, $inner) . ' ',
                $on ? $this->dropSelFg : $this->dropFg,
                $on ? $this->dropSelBg : $this->dropBg
            );
        }
    }
}
