<?php

declare(strict_types=1);

namespace Nitzer\Widget;

use Nitzer\Canvas;
use Nitzer\Color;
use Nitzer\Input;
use Nitzer\Text;

/**
 * A push button, drawn [ OK ]. Enter or space presses it: handle() returns true. Highlighted while $active.
 *
 *   $ok = new Button(4, 14, 'OK');
 *   if ($ok->handle($key)) { save(); }   // or put it in a Focus with the fields it belongs to
 */
final class Button
{
    /** @var string */
    public $label;
    /** @var Color|null */
    public $fg;
    /** @var Color|null */
    public $bg;
    /** @var Color|null */
    public $focusFg;
    /** @var Color|null */
    public $focusBg;
    /** @var bool show the highlight (turn off when another widget has the focus) */
    public $active = true;

    private $x;
    private $y;

    public function __construct(int $x, int $y, string $label)
    {
        $this->x = $x;
        $this->y = $y;
        $this->label = $label;
        $this->fg = Color::ansi(Color::LIGHT_GRAY);
        $this->focusFg = Color::ansi(Color::WHITE);
        $this->focusBg = Color::ansi(Color::BLUE);
    }

    /** Cells it takes: the label plus '[ ' and ' ]'. */
    public function width(): int
    {
        return Text::width($this->label) + 4;
    }

    /** @return bool true when pressed: enter, space, or a click on it */
    public function handle(string $key): bool
    {
        $mouse = Input::mouse($key);
        if ($mouse !== null) {
            return $mouse[0] === 'left' && $mouse[3] === 'press' && $this->contains($mouse[1], $mouse[2]);
        }
        return $key === 'enter' || $key === 'space';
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

    /** Is the cell at x, y part of it (for mouse clicks)? */
    public function contains(int $x, int $y): bool
    {
        return $y === $this->y && $x >= $this->x && $x < $this->x + $this->width();
    }

    public function draw(Canvas $c): void
    {
        $c->text(
            $this->x,
            $this->y,
            '[ ' . $this->label . ' ]',
            $this->active ? $this->focusFg : $this->fg,
            $this->active ? $this->focusBg : $this->bg
        );
    }
}
