<?php

declare(strict_types=1);

namespace Nitzer\Widget;

use Nitzer\Canvas;
use Nitzer\Color;
use Nitzer\Input;
use Nitzer\Text;

/**
 * A column of checkboxes ($multiple = true: any number on) or radio buttons (false: exactly one on).
 * Each row is: left border, marker, right border, a space, the label. Up/down move the highlight, space or
 * enter toggles (checkboxes) or picks (radio buttons); handle() returns true when that changed something.
 *
 * The four characters are arguments, default [ ] with ' ' off and 'X' on. The presets below give the classic
 * formats, unpacked into the constructor:
 *
 *   new Choices(4, 5, ['Ansi', 'Avatar'], true);                          // [X] Ansi
 *   new Choices(4, 5, ['Ansi', 'Avatar'], true, ...Choices::UTF8_BOX);    // ☑ Ansi
 *   new Choices(4, 5, ['300', '2400'], false, ...Choices::ASCII_RADIO);   // (∙) 300
 *   new Choices(4, 5, ['300', '2400'], false, ...Choices::UTF8_RADIO);    // ◉ 300
 *
 * Every part has its own color (public, change them freely); the highlighted label uses focusFg on focusBg
 * while $active is true.
 */
final class Choices
{
    public const ASCII_BOX = ['[', ']', ' ', 'X'];
    public const UTF8_BOX = ['', '', '☐', '☑'];
    public const ASCII_RADIO = ['(', ')', ' ', '∙'];
    public const UTF8_RADIO = ['', '', '○', '◉'];

    /** @var Color|null */
    public $leftFg;
    /** @var Color|null */
    public $rightFg;
    /** @var Color|null */
    public $offFg;
    /** @var Color|null */
    public $onFg;
    /** @var Color|null */
    public $labelFg;
    /** @var Color|null background of every row */
    public $bg;
    /** @var Color|null */
    public $focusFg;
    /** @var Color|null */
    public $focusBg;
    /** @var bool show the highlight (turn off when another field has the focus) */
    public $active = true;

    private $x;
    private $y;
    private $items;
    private $multiple;
    private $left;
    private $right;
    private $off;
    private $on;
    private $checked = [];
    private $focus = 0;

    /** @param string[] $items labels, drawn one per row */
    public function __construct(
        int $x,
        int $y,
        array $items,
        bool $multiple = true,
        string $left = '[',
        string $right = ']',
        string $off = ' ',
        string $on = 'X'
    ) {
        if ($items === []) {
            throw new \InvalidArgumentException('Choices needs at least one item');
        }
        $this->x = $x;
        $this->y = $y;
        $this->items = array_values($items);
        $this->multiple = $multiple;
        [$this->left, $this->right, $this->off, $this->on] = [$left, $right, $off, $on];
        $this->checked = $multiple ? [] : [0]; // a radio group always has one on
        $this->leftFg = $this->rightFg = Color::ansi(Color::CYAN);
        $this->offFg = Color::ansi(Color::DARK_GRAY);
        $this->onFg = Color::ansi(Color::LIGHT_GREEN);
        $this->labelFg = Color::ansi(Color::LIGHT_GRAY);
        $this->focusFg = Color::ansi(Color::WHITE);
        $this->focusBg = Color::ansi(Color::BLUE);
    }

    /** @return int[] the indexes that are on, in order (one for radio buttons) */
    public function checked(): array
    {
        return $this->checked;
    }

    public function isChecked(int $index): bool
    {
        return in_array($index, $this->checked, true);
    }

    /** Turn an item on or off. Radio buttons: turning one on turns the others off; off is ignored. */
    public function set(int $index, bool $on = true): void
    {
        if (!isset($this->items[$index])) {
            return;
        }
        if (!$this->multiple) {
            $this->checked = $on ? [$index] : $this->checked;
        } elseif ($on && !$this->isChecked($index)) {
            $this->checked[] = $index;
            sort($this->checked);
        } elseif (!$on) {
            $this->checked = array_values(array_diff($this->checked, [$index]));
        }
    }

    /** The highlighted row. */
    public function focus(): int
    {
        return $this->focus;
    }

    /** @return bool true when an item was turned on or off */
    public function handle(string $key): bool
    {
        $mouse = Input::mouse($key);
        if ($mouse !== null) {
            [$button, $x, $y, $action] = $mouse;
            if ($button !== 'left' || $action !== 'press' || !$this->contains($x, $y)) {
                return false;
            }
            $this->focus = $y - $this->y;
            $key = 'space'; // a click toggles the row, like space
        }
        $n = count($this->items);
        if ($key === 'up' || $key === 'down') {
            $this->focus = ($this->focus + ($key === 'up' ? $n - 1 : 1)) % $n;
        } elseif ($key === 'space' || $key === 'enter') {
            $before = $this->checked;
            $this->set($this->focus, !$this->multiple || !$this->isChecked($this->focus));

            return $before !== $this->checked;
        }

        return false;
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

    /** Is the cell at x, y part of it (for mouse clicks: a click on a row toggles it)? */
    public function contains(int $x, int $y): bool
    {
        $i = $y - $this->y;
        $box = Text::width($this->left . $this->right) + max(Text::width($this->on), Text::width($this->off));

        return isset($this->items[$i]) && $x >= $this->x && $x <= $this->x + $box + Text::width($this->items[$i]);
    }

    public function draw(Canvas $c): void
    {
        foreach ($this->items as $i => $label) {
            $x = $this->x;
            $y = $this->y + $i;
            $parts = [
                [$this->left, $this->leftFg],
                $this->isChecked($i) ? [$this->on, $this->onFg] : [$this->off, $this->offFg],
                [$this->right, $this->rightFg],
                [' ', null],
            ];
            foreach ($parts as [$text, $fg]) {
                $c->text($x, $y, $text, $fg, $this->bg);
                $x += Text::width($text);
            }
            $focused = $this->active && $i === $this->focus;
            $c->text($x, $y, $label, $focused ? $this->focusFg : $this->labelFg, $focused ? $this->focusBg : $this->bg);
        }
    }
}
