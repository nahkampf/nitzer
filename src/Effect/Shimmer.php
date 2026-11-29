<?php

declare(strict_types=1);

namespace Nitzer\Effect;

use Nitzer\Canvas;
use Nitzer\Color;
use Nitzer\Text;

/**
 * A highlight that sweeps along a text. Cell by cell it moves one step per tick: the cell under the
 * peak gets $colors[0] (the brightest), its neighbours on both sides $colors[1], then $colors[2], and so on
 * down to the darkest; everything further away keeps the base color (the $fg you draw the text with).
 *
 * The sweep starts and ends off the text, so a pass begins and ends with every character at the base color.
 * With $loop the next pass follows straight away; without, done() turns true after one pass.
 * "\n" starts a new line; the sweep follows the characters in reading order, across lines.
 */
final class Shimmer
{
    /** Steps (characters) per second. */
    private const SPEEDS = ['slow' => 6.0, 'medium' => 14.0, 'fast' => 30.0];

    private $chars;
    private $visible;
    private $colors;
    private $rate;
    private $right;
    private $loop;
    private $elapsed = 0.0;

    /**
     * @param array<int, Color|null> $colors brightest to darkest (null = the default color)
     * @param string                 $speed  'slow', 'medium' or 'fast'
     * @param string                 $direction 'right' or 'left'
     */
    public function __construct(
        string $text,
        array $colors,
        string $speed = 'medium',
        string $direction = 'right',
        bool $loop = true
    ) {
        if ($colors === []) {
            throw new \InvalidArgumentException('Shimmer needs at least one color');
        }
        if (!isset(self::SPEEDS[$speed])) {
            throw new \InvalidArgumentException("Unknown shimmer speed '$speed' (slow, medium or fast)");
        }
        if ($direction !== 'left' && $direction !== 'right') {
            throw new \InvalidArgumentException("Unknown shimmer direction '$direction' (left or right)");
        }
        $this->chars = Text::chars($text);
        $this->visible = count($this->chars) - count(array_keys($this->chars, "\n", true));
        $this->colors = array_values($colors);
        $this->rate = self::SPEEDS[$speed];
        $this->right = $direction === 'right';
        $this->loop = $loop;
    }

    public function advance(float $dt): void
    {
        $this->elapsed += max(0.0, $dt);
    }

    /** One pass is over (never true when looping). */
    public function done(): bool
    {
        return !$this->loop && $this->rawStep() >= $this->period();
    }

    public function draw(Canvas $c, int $x, int $y, ?Color $fg = null, ?Color $bg = null, int $attrs = 0): void
    {
        $n = count($this->colors);
        $step = $this->rawStep();
        $peak = ($this->loop ? $step % $this->period() : $step) - $n; // step 0 is a rest frame
        $col = $row = $i = 0;
        foreach ($this->chars as $ch) {
            if ($ch === "\n") {
                $row++;
                $col = 0;
                continue;
            }
            $d = abs(($this->right ? $i : $this->visible - 1 - $i) - $peak);
            $c->text($x + $col, $y + $row, $ch, $d < $n ? $this->colors[$d] : $fg, $bg, $attrs); // wide: two cells
            $col += Text::cells($ch);
            $i++;
        }
    }

    /** Steps in one pass: the peak runs from just before the first character to just past the last. */
    private function period(): int
    {
        return $this->visible + 2 * count($this->colors) - 1;
    }

    private function rawStep(): int
    {
        return (int) floor($this->elapsed * $this->rate);
    }
}
