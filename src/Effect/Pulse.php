<?php

declare(strict_types=1);

namespace Nitzer\Effect;

use Nitzer\Canvas;
use Nitzer\Color;

/**
 * Flashes the whole text through a list of colors, then back to its original color.
 * One flash shows each of $colors in order for one step, then the original color for one step; with $loop
 * the flash repeats after $pause seconds at the original color, without it done() turns true after one flash.
 * The original color is the $fg you draw the text with.
 */
final class Pulse
{
    /** Color steps per second. */
    private const SPEEDS = ['slow' => 3.0, 'medium' => 8.0, 'fast' => 20.0];

    private $lines;
    private $colors;
    private $rate;
    private $loop;
    private $pause;
    private $elapsed = 0.0;

    /**
     * @param array<int, Color|null> $colors the colors to flash through, in order (null = the default color)
     * @param string                 $speed  'slow', 'medium' or 'fast'
     * @param float                  $pause  seconds between flashes (only used when looping)
     */
    public function __construct(
        string $text,
        array $colors,
        string $speed = 'medium',
        bool $loop = true,
        float $pause = 1.0
    ) {
        if ($colors === []) {
            throw new \InvalidArgumentException('Pulse needs at least one color');
        }
        if (!isset(self::SPEEDS[$speed])) {
            throw new \InvalidArgumentException("Unknown pulse speed '$speed' (slow, medium or fast)");
        }
        if ($pause < 0) {
            throw new \InvalidArgumentException('The pause between flashes cannot be negative');
        }
        $this->lines = explode("\n", $text);
        $this->colors = array_values($colors);
        $this->rate = self::SPEEDS[$speed];
        $this->loop = $loop;
        $this->pause = $pause;
    }

    public function advance(float $dt): void
    {
        $this->elapsed += max(0.0, $dt);
    }

    /** The single flash is over (never true when looping). */
    public function done(): bool
    {
        return !$this->loop && $this->elapsed >= $this->flash();
    }

    public function draw(Canvas $c, int $x, int $y, ?Color $fg = null, ?Color $bg = null, int $attrs = 0): void
    {
        $t = $this->loop ? fmod($this->elapsed, $this->flash() + $this->pause) : $this->elapsed;
        $i = $t < $this->flash() ? (int) floor($t * $this->rate) : count($this->colors);
        $color = $this->colors[$i] ?? $fg; // the step after the last color is the original color
        foreach ($this->lines as $row => $line) {
            $c->text($x, $y + $row, $line, $color, $bg, $attrs);
        }
    }

    /** Seconds one flash takes: every color, plus one step back at the original color. */
    private function flash(): float
    {
        return (count($this->colors) + 1) / $this->rate;
    }
}
