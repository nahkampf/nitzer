<?php

declare(strict_types=1);

namespace Nitzer\Widget;

use Nitzer\Ansi;
use Nitzer\Canvas;
use Nitzer\Color;
use Nitzer\Input;
use Nitzer\Text;

/**
 * A number between $min and $max, stepped with the arrows or typed: "Label: [  42]▲▼".
 *
 *   $lines = new NumberField(4, 5, 'Lines:', 10, 50, 25);
 *   if ($lines->handle($key)) { $n = $lines->value(); }
 *
 * Keys: up or + / down or - step by $step, pageup/pagedown by ten steps, home/end jump to min/max. Digits type
 * a new number (backspace takes one back); enter, a step key or losing the focus takes it, kept between min and
 * max. handle() returns true on enter and whenever the value changed. In a Focus, enter moves on to the next widget.
 *
 * ponytail: integers only; add decimals when something needs them.
 */
final class NumberField
{
    /** @var Color|null */
    public $labelFg;
    /** @var Color|null */
    public $fg;
    /** @var Color|null */
    public $bg;
    /** @var string drawn after the field, a hint that the arrows step it ('' for none); $fg while focused */
    public $arrows = '▲▼';
    /** @var Color|null */
    public $arrowFg;
    /** @var bool show the cursor (turn off when another widget has the focus) */
    public $active = true;

    private $x;
    private $y;
    private $label;
    private $min;
    private $max;
    private $step;
    private $value;
    /** @var string|null digits being typed, null when not typing */
    private $typed;

    public function __construct(int $x, int $y, string $label, int $min, int $max, ?int $value = null, int $step = 1)
    {
        if ($min > $max) {
            throw new \InvalidArgumentException('min must not be above max');
        }
        $this->x = $x;
        $this->y = $y;
        $this->label = $label;
        $this->min = $min;
        $this->max = $max;
        $this->step = max(1, $step);
        $this->set($value ?? $min);
        $this->labelFg = Color::ansi(Color::LIGHT_CYAN);
        $this->fg = Color::ansi(Color::WHITE);
        $this->bg = Color::ansi(Color::BLUE);
        $this->arrowFg = Color::ansi(Color::DARK_GRAY);
    }

    public function value(): int
    {
        return $this->value;
    }

    /** Set the value, kept between min and max. */
    public function set(int $value): void
    {
        $this->value = max($this->min, min($this->max, $value));
        $this->typed = null;
    }

    /** @return bool true on enter, and when the value changed */
    public function handle(string $key): bool
    {
        $paste = Input::paste($key);
        if ($paste !== null) {
            $changed = false;
            foreach (Input::typed($paste) as $k) {
                $changed = $this->handle($k) || $changed;
            }

            return $changed;
        }
        $mouse = Input::mouse($key);
        if ($mouse !== null) {
            [$button, $x, $y, $action] = $mouse;
            $arrow = $x - ($this->x + Text::width($this->label) + 1 + $this->width()); // 0: the first arrow, 1: second
            $hit = $y === $this->y && $this->arrows !== '' && $arrow >= 0 && $arrow <= 1;
            if ($button !== 'left' || $action !== 'press' || !$hit) {
                return false;
            }
            $key = $arrow === 0 ? 'up' : 'down'; // ▲ steps up, ▼ down
        }
        $before = $this->value;
        $steps = ['up' => 1, '+' => 1, 'down' => -1, '-' => -1, 'pageup' => 10, 'pagedown' => -10];
        if (isset($steps[$key])) {
            $this->take();
            $this->set($this->value + $steps[$key] * $this->step);
        } elseif ($key === 'home' || $key === 'end') {
            $this->set($key === 'home' ? $this->min : $this->max);
        } elseif (ctype_digit($key) && strlen((string) $this->typed) < $this->width()) {
            $this->typed = ($this->typed ?? '') . $key;
        } elseif ($key === 'backspace' && $this->typed !== null) {
            $this->typed = substr($this->typed, 0, -1);
        } elseif ($key === 'esc') {
            $this->typed = null;
        } elseif ($key === 'enter') {
            $this->take();

            return true;
        }

        return $this->value !== $before;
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

    /** Is the cell at x, y part of it (for mouse clicks: ▲ and ▼ step it)? */
    public function contains(int $x, int $y): bool
    {
        $end = $this->x + Text::width($this->label) + 1 + $this->width() + Text::width($this->arrows);

        return $y === $this->y && $x >= $this->x && $x < $end;
    }

    public function draw(Canvas $c): void
    {
        if (!$this->active) {
            $this->take(); // focus moved on: what was typed counts
        }
        $width = $this->width();
        $shown = $this->typed ?? (string) $this->value;
        $fx = $this->x + Text::width($this->label) + 1;
        $c->text($this->x, $this->y, $this->label, $this->labelFg);
        $c->text($fx, $this->y, str_pad($shown, $width, ' ', STR_PAD_LEFT), $this->fg, $this->bg);
        $c->text($fx + $width, $this->y, $this->arrows, $this->active ? $this->fg : $this->arrowFg);
        if ($this->active && $this->typed !== null) {
            $last = substr($shown, -1) ?: ' ';
            $c->put($fx + $width - 1, $this->y, $last, $this->fg, $this->bg, Ansi::REVERSE | Ansi::BLINK);
        }
    }

    /** Cells for the number: as many as min or max has characters. */
    private function width(): int
    {
        return max(strlen((string) $this->min), strlen((string) $this->max));
    }

    /** What was typed becomes the value. */
    private function take(): void
    {
        if ($this->typed !== null) {
            $this->set($this->typed === '' ? $this->value : (int) $this->typed);
        }
    }
}
