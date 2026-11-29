<?php

declare(strict_types=1);

namespace Nitzer\Widget;

use Nitzer\Canvas;
use Nitzer\Color;
use Nitzer\Input;

/**
 * Which widget gets the keys. Holds widgets (and groups: other Focus objects) in tab order; only the focused one
 * gets handle() calls and shows its cursor or highlight ($active), the rest are drawn without it.
 *
 *   $form = new Focus([$name, $password, new Focus([$ok, $cancel])]);
 *   // each key:
 *   $event = $form->handle($key);           // null, or [the widget, what its handle() returned]
 *   if ($event !== null && $event[0] === $ok) { ... }
 *   $form->draw($canvas);
 *
 * Keys: tab / shift-tab move to the next / previous widget (wrapping around). On a single-line text field
 * (Prompt, MaskedField) up / down move too. An enter that a field accepts (those two, NumberField, and a pick in
 * Dropdown or DatePicker) moves on to the next widget, and is reported. Every other key goes to the focused
 * widget, which reports back with anything but null or false.
 *
 * Mouse (Config mouse): a click focuses the widget under it (one with contains($x, $y)) and then goes to it,
 * so the click also does what it does there; drags go to the focused widget, where they started.
 *
 * Groups: tab runs through a group's widgets in order and then on to what comes after it, so a group is a part
 * of the form that can be disabled (or built and reused) as a whole. disable() takes a widget or a group:
 * tab skips it, and it is drawn dimmed in $disabledFg.
 */
final class Focus
{
    /** @var bool this group has the focus: set by the Focus it is in (at the top, leave it true) */
    public $active = true;
    /** @var Color|null what disabled widgets are dimmed to */
    public $disabledFg;

    /** @var array the widgets and groups, in tab order */
    private $items;
    /** @var int the focused item, -1 when nothing can take the focus */
    private $at = -1;
    /** @var bool[] disabled items, by index */
    private $disabled = [];

    /** @param array $items widgets (anything with handle($key) and draw($canvas)) and Focus groups */
    public function __construct(array $items)
    {
        $this->items = array_values($items);
        $this->disabledFg = Color::ansi(Color::DARK_GRAY);
        $this->enter(1);
    }

    /** @return array|null [widget, result] when the focused widget reported something */
    public function handle(string $key): ?array
    {
        $mouse = Input::mouse($key);
        if ($mouse !== null && $mouse[3] === 'press') { // a click gives the widget under it the focus first
            $under = $this->under($mouse[1], $mouse[2]);
            if ($under !== null && $under !== $this->focused()) {
                $this->focus($under);
            }
        }
        $widget = $this->focused();
        if ($widget === null) {
            return null;
        }
        $line = $widget instanceof Prompt || $widget instanceof MaskedField;
        $moves = ['tab' => 1, 'shift-tab' => -1] + ($line ? ['down' => 1, 'up' => -1] : []);
        $field = $line || $widget instanceof NumberField || $widget instanceof Dropdown
            || $widget instanceof DatePicker;
        if (isset($moves[$key])) {
            $this->move($moves[$key]);

            return null;
        }
        $result = $widget->handle($key);
        if ($result === null || $result === false) {
            return null;
        }
        if ($field && $key === 'enter') {
            $this->move(1);
        }

        return [$widget, $result];
    }

    /** @return mixed the widget with the focus (inside groups too), null when everything is disabled */
    public function focused()
    {
        $item = $this->items[$this->at] ?? null;

        return $item instanceof self ? $item->focused() : $item;
    }

    /**
     * Give a widget (or a group) the focus, wherever it is in here.
     *
     * @param mixed $widget
     * @return bool false when it isn't here or is disabled
     */
    public function focus($widget): bool
    {
        foreach ($this->items as $i => $item) {
            if (isset($this->disabled[$i])) {
                continue;
            }
            $found = $item === $widget
                ? !($item instanceof self) || $item->enter(1)            // a group: its first enabled widget
                : $item instanceof self && $item->focus($widget);
            if ($found) {
                $this->at = $i;

                return true;
            }
        }

        return false;
    }

    /**
     * Disable (or enable again) a widget or a group, wherever it is in here. A disabled one is skipped and dimmed;
     * if it had the focus, the next one gets it.
     *
     * @param mixed $widget
     */
    public function disable($widget, bool $disabled = true): void
    {
        foreach ($this->items as $i => $item) {
            if ($item === $widget) {
                if ($disabled) {
                    $this->disabled[$i] = true;
                } else {
                    unset($this->disabled[$i]);
                }
            } elseif ($item instanceof self) {
                $item->disable($widget, $disabled);
            }
        }
        if ($this->focused() === null || isset($this->disabled[$this->at])) {
            $this->move(1);
        }
    }

    /** @param mixed $widget */
    public function isDisabled($widget): bool
    {
        foreach ($this->items as $i => $item) {
            if ($item === $widget) {
                return isset($this->disabled[$i]);
            }
            if ($item instanceof self && $item->contains($widget)) {
                return isset($this->disabled[$i]) || $item->isDisabled($widget);
            }
        }

        return false;
    }

    /** Draws the focused widget last, so what it opens (a dropdown's list) lies on top of the rest. */
    public function draw(Canvas $c): void
    {
        $order = array_diff(array_keys($this->items), [$this->at]);
        if ($this->at >= 0) {
            $order[] = $this->at;
        }
        foreach ($order as $i) {
            $item = $this->items[$i];
            if (property_exists($item, 'active')) {
                $item->active = $this->active && $i === $this->at;
            }
            if (isset($this->disabled[$i])) {
                $this->dimmed($c, $item);
            } else {
                $item->draw($c);
            }
        }
    }

    /**
     * The enabled widget at x, y: the focused one first (what it opened lies on top of the rest), else the first
     * one that says it contains the point.
     *
     * @return mixed
     */
    private function under(int $x, int $y)
    {
        $focused = $this->focused();
        if ($focused !== null && method_exists($focused, 'contains') && $focused->contains($x, $y)) {
            return $focused;
        }
        foreach ($this->items as $i => $item) {
            if (isset($this->disabled[$i])) {
                continue;
            }
            if ($item instanceof self) {
                $hit = $item->under($x, $y);
            } else {
                $hit = method_exists($item, 'contains') && $item->contains($x, $y) ? $item : null;
            }
            if ($hit !== null) {
                return $hit;
            }
        }

        return null;
    }

    /** @param mixed $widget */
    private function contains($widget): bool
    {
        foreach ($this->items as $item) {
            if ($item === $widget || ($item instanceof self && $item->contains($widget))) {
                return true;
            }
        }

        return false;
    }

    /** Move the focus on; at the end of everything, around to the other end. */
    private function move(int $dir): void
    {
        if (!$this->step($dir)) {
            $this->enter($dir);
        }
    }

    /** The next item that can take the focus, into and out of groups; false at the end of this group. */
    private function step(int $dir): bool
    {
        $item = $this->items[$this->at] ?? null;
        if ($item instanceof self && !isset($this->disabled[$this->at]) && $item->step($dir)) {
            return true;
        }
        for ($i = $this->at + $dir; $i >= 0 && $i < count($this->items); $i += $dir) {
            if ($this->takes($i, $dir)) {
                $this->at = $i;

                return true;
            }
        }

        return false;
    }

    /** Focus the first ($dir 1) or last (-1) item that can take it; false when none can. */
    private function enter(int $dir): bool
    {
        $n = count($this->items);
        for ($k = 0; $k < $n; $k++) {
            $i = $dir > 0 ? $k : $n - 1 - $k;
            if ($this->takes($i, $dir)) {
                $this->at = $i;

                return true;
            }
        }
        $this->at = -1;

        return false;
    }

    /** Can item $i take the focus? A group can if it has something enabled, which it then focuses. */
    private function takes(int $i, int $dir): bool
    {
        $item = $this->items[$i];

        return !isset($this->disabled[$i]) && (!($item instanceof self) || $item->enter($dir));
    }

    /** Draw on a blank canvas, then copy every cell it drew in the dimmed color. */
    private function dimmed(Canvas $c, $item): void
    {
        $scratch = new Canvas($c->width(), $c->height());
        $scratch->fill(0, 0, $c->width(), $c->height(), "\0"); // a cell still \0 afterwards was not drawn
        $item->draw($scratch);
        foreach ($scratch->cells() as $i => [$ch, , $bg, $attrs]) {
            if ($ch !== "\0") {
                $c->put($i % $c->width(), intdiv($i, $c->width()), $ch, $this->disabledFg, $bg, $attrs);
            }
        }
    }
}
