<?php

declare(strict_types=1);

namespace Nitzer\Widget;

use Nitzer\Color;

/**
 * Marking an input field as invalid. Nitzer doesn't validate: run your own check, then
 *
 *   $field->invalid();                                     // red background, the field's own text color
 *   $field->invalid(Color::ansi(Color::YELLOW));           // yellow text, red background
 *   $field->invalid(null, Color::ansi(Color::MAGENTA));    // only the background
 *   $field->valid();                                       // back to its colors
 *
 * The field is drawn in those colors until valid() is called. area() says where the field is on the screen.
 */
trait Validation
{
    /** @var array{0: ?Color, 1: ?Color}|null fg and bg while invalid */
    private $invalid;

    /**
     * Draw the field in other colors until valid(). A null color keeps the field's own, except that with both
     * null the background turns red.
     */
    public function invalid(?Color $fg = null, ?Color $bg = null): void
    {
        $this->invalid = [$fg, $bg ?? ($fg === null ? Color::ansi(Color::RED) : null)];
    }

    public function valid(): void
    {
        $this->invalid = null;
    }

    public function isInvalid(): bool
    {
        return $this->invalid !== null;
    }

    /** The colors to draw the field's text with: the invalid ones where set. */
    private function fieldFg(?Color $fg): ?Color
    {
        return $this->invalid[0] ?? $fg;
    }

    private function fieldBg(?Color $bg): ?Color
    {
        return $this->invalid[1] ?? $bg;
    }
}
