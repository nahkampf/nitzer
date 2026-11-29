<?php

declare(strict_types=1);

namespace Nitzer\Widget;

use Nitzer\Canvas;
use Nitzer\Color;
use Nitzer\Input;

/**
 * A knob on a track for a number between $min and $max: ──────■─────.
 *
 *   $volume = new Slider(4, 5, 20, 0, 100, 50, 5);
 *   if ($volume->handle($key)) { $v = $volume->value(); }
 *
 * Keys: left/right step by $step, pageup/pagedown by a tenth of the range (at least a step), home/end go to
 * min/max. handle() returns true when the value changed. The value isn't drawn: put it where you like.
 * The characters and colors are public; the knob is $focusFg while $active.
 *
 * ponytail: integers only; add decimals when something needs them.
 */
final class Slider
{
    /** @var string */
    public $trackChar = '─';
    /** @var string */
    public $knobChar = '■';
    /** @var Color|null */
    public $trackFg;
    /** @var Color|null */
    public $knobFg;
    /** @var Color|null the knob while it has the focus */
    public $focusFg;
    /** @var Color|null */
    public $bg;
    /** @var bool show the focus (turn off when another widget has it) */
    public $active = true;

    private $x;
    private $y;
    /** @var int */
    private $width;
    private $min;
    private $max;
    private $step;
    private $value;
    /** @var bool a press on the track: drags move the knob until the next press */
    private $dragging = false;

    public function __construct(int $x, int $y, int $width, int $min, int $max, ?int $value = null, int $step = 1)
    {
        if ($min > $max) {
            throw new \InvalidArgumentException('min must not be above max');
        }
        $this->x = $x;
        $this->y = $y;
        $this->width = max(2, $width);
        $this->min = $min;
        $this->max = $max;
        $this->step = max(1, $step);
        $this->set($value ?? $min);
        $this->trackFg = Color::ansi(Color::DARK_GRAY);
        $this->knobFg = Color::ansi(Color::LIGHT_GRAY);
        $this->focusFg = Color::ansi(Color::WHITE);
    }

    public function value(): int
    {
        return $this->value;
    }

    /** Set the value, kept between min and max. */
    public function set(int $value): void
    {
        $this->value = max($this->min, min($this->max, $value));
    }

    /** @return bool true when the value changed */
    public function handle(string $key): bool
    {
        $mouse = Input::mouse($key);
        if ($mouse !== null) {
            [$button, $x, $y, $action] = $mouse;
            if ($action === 'press') {
                $this->dragging = $button === 'left' && $this->contains($x, $y);
            }
            if (!$this->dragging) {
                return false;
            }
            $before = $this->value;
            $at = max(0, min(1, ($x - $this->x) / ($this->width - 1)));
            $this->set($this->min + (int) round($at * ($this->max - $this->min) / $this->step) * $this->step);

            return $this->value !== $before;
        }
        $before = $this->value;
        $page = max($this->step, intdiv($this->max - $this->min, 10));
        $moves = ['left' => -$this->step, 'right' => $this->step, 'pagedown' => -$page, 'pageup' => $page];
        if (isset($moves[$key])) {
            $this->set($this->value + $moves[$key]);
        } elseif ($key === 'home' || $key === 'end') {
            $this->set($key === 'home' ? $this->min : $this->max);
        }

        return $this->value !== $before;
    }

    /**
     * Put it somewhere else (a Layout rectangle: ->move(...$rect)): x, y and the width of the track; null keeps it.
     * It is one row high, so a height is ignored.
     */
    public function move(int $x, int $y, ?int $width = null, ?int $height = null): void
    {
        $this->x = $x;
        $this->y = $y;
        $this->width = max(2, $width ?? $this->width);
    }

    /** Is the cell at x, y part of it (for mouse clicks: a click or drag on the track moves the knob there)? */
    public function contains(int $x, int $y): bool
    {
        return $y === $this->y && $x >= $this->x && $x < $this->x + $this->width;
    }

    public function draw(Canvas $c): void
    {
        $range = $this->max - $this->min;
        $at = $range === 0 ? 0 : (int) round(($this->value - $this->min) / $range * ($this->width - 1));
        $c->fill($this->x, $this->y, $this->width, 1, $this->trackChar, $this->trackFg, $this->bg);
        $c->put($this->x + $at, $this->y, $this->knobChar, $this->active ? $this->focusFg : $this->knobFg, $this->bg);
    }
}
