<?php

declare(strict_types=1);

namespace Nitzer\Effect;

use Nitzer\Canvas;
use Nitzer\Color;

/**
 * Shared by FadeIn and FadeOut: the whole text steps through background -> $colors -> its own color
 * (the $fg you draw with), one color per step. FadeIn goes that way, FadeOut goes back again.
 * The text is drawn in the background color at the invisible end, so $background should be the color
 * behind the text (default black) and the cells should be drawn on it.
 */
abstract class Fade
{
    /** Color steps per second. */
    private const SPEEDS = ['slow' => 4.0, 'medium' => 10.0, 'fast' => 24.0];

    private $lines;
    private $colors;
    private $background;
    private $rate;
    private $elapsed = 0.0;

    /**
     * @param array<int, Color|null> $colors   the steps between the background and the text color, starting
     *                                         nearest the background (null = the default color)
     * @param Color|null             $background the color to fade from (to, for FadeOut); default black
     * @param string                 $speed    'slow', 'medium' or 'fast'
     */
    public function __construct(
        string $text,
        array $colors,
        ?Color $background = null,
        string $speed = 'medium'
    ) {
        if (!isset(self::SPEEDS[$speed])) {
            throw new \InvalidArgumentException("Unknown fade speed '$speed' (slow, medium or fast)");
        }
        $this->lines = explode("\n", $text);
        $this->colors = array_values($colors);
        $this->background = $background ?? Color::ansi(Color::BLACK);
        $this->rate = self::SPEEDS[$speed];
    }

    public function advance(float $dt): void
    {
        $this->elapsed += max(0.0, $dt);
    }

    /** The last step has been reached. */
    public function done(): bool
    {
        return $this->step() >= $this->last();
    }

    public function draw(Canvas $c, int $x, int $y, ?Color $fg = null, ?Color $bg = null, int $attrs = 0): void
    {
        $ramp = array_merge([$this->background], $this->colors, [$fg]);
        $color = $ramp[$this->reversed() ? $this->last() - $this->step() : $this->step()];
        foreach ($this->lines as $row => $line) {
            $c->text($x, $y + $row, $line, $color, $bg, $attrs);
        }
    }

    /** true = fade from the text color to the background. */
    abstract protected function reversed(): bool;

    private function last(): int
    {
        return count($this->colors) + 1;
    }

    private function step(): int
    {
        return min($this->last(), (int) floor($this->elapsed * $this->rate));
    }
}
