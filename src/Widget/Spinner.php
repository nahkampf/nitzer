<?php

declare(strict_types=1);

namespace Nitzer\Widget;

use Nitzer\Canvas;
use Nitzer\Color;

/**
 * A waiting indicator: one cell that shows its frames in a loop, each for $interval microseconds.
 *
 *   $spin = new Spinner(10, 5);                                       // ASCIISpin: - \ | /
 *   $spin = new Spinner(10, 5, Spinner::BLOCK, Color::ansi(Color::LIGHT_CYAN), null, 150000);
 *   // each tick:
 *   $spin->advance($dt);   // seconds since the last tick, as the Loop gives them
 *   $spin->draw($canvas);
 *
 * Any list of characters works as frames; Spinner::pingpong($frames) makes one run forwards, then backwards
 * (BLOCK is built that way). Every argument is a public property.
 */
final class Spinner
{
    public const ASCII_SPIN = ['-', '\\', '|', '/'];
    /** ping-pong: up to █ and back down, see pingpong() */
    public const BLOCK = ['░', '▒', '▓', '█', '▓', '▒'];
    // from sindresorhus/cli-spinners (MIT, notice in LICENSE)
    // their intervals: flip 70000, star2 80000, dots 80000, arc 100000
    public const FLIP = ['_', '_', '_', '-', '`', '`', "'", '´', '-', '_', '_', '_'];
    public const STAR2 = ['+', 'x', '*'];
    public const DOTS = ['⠋', '⠙', '⠹', '⠸', '⠼', '⠴', '⠦', '⠧', '⠇', '⠏'];
    public const ARC = ['◜', '◠', '◝', '◟', '◡', '◞']; // cli-spinners' order with the lower two swapped
    public const ARC_QUADRANTS = ['◜', '◝', '◟', '◞']; // ARC without the half circles

    /** @var int */
    public $x;
    /** @var int */
    public $y;
    /** @var string[] */
    public $frames;
    /** @var Color|null */
    public $fg;
    /** @var Color|null */
    public $bg;
    /** @var int microseconds each frame is shown */
    public $interval;

    /** @var float microseconds into the loop */
    private $elapsed = 0.0;

    /** @param string[] $frames */
    public function __construct(
        int $x,
        int $y,
        array $frames = self::ASCII_SPIN,
        ?Color $fg = null,
        ?Color $bg = null,
        int $interval = 100000
    ) {
        if ($frames === []) {
            throw new \InvalidArgumentException('A spinner needs at least one frame');
        }
        $this->x = $x;
        $this->y = $y;
        $this->frames = array_values($frames);
        $this->fg = $fg;
        $this->bg = $bg;
        $this->interval = max(1, $interval);
    }

    /**
     * The frames forwards, then backwards without repeating the ends: [a, b, c, d] gives [a, b, c, d, c, b].
     *
     * @param string[] $frames
     * @return string[]
     */
    public static function pingpong(array $frames): array
    {
        $frames = array_values($frames);

        return array_merge($frames, array_reverse(array_slice($frames, 1, -1)));
    }

    /** @param float $dt seconds */
    public function advance(float $dt): void
    {
        $this->elapsed = fmod($this->elapsed + $dt * 1e6, $this->interval * count($this->frames));
    }

    /** The character shown now. */
    public function frame(): string
    {
        return $this->frames[(int) ($this->elapsed / $this->interval) % count($this->frames)];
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

    public function draw(Canvas $c): void
    {
        $c->put($this->x, $this->y, $this->frame(), $this->fg, $this->bg);
    }
}
