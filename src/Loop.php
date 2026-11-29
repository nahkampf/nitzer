<?php

declare(strict_types=1);

namespace Nitzer;

/**
 * Frame loop: tick, flush, then wait out the rest of the frame collecting keys.
 * When the terminal was resized (Config size 'dynamic') the tick gets a canvas of the new size and $resized =
 * true (an optional fourth parameter): lay out again from $canvas->width() and height(). Not a key, so "press
 * any key" screens are not dismissed by it.
 *
 *   (new Loop($screen, $input, 30))->run(function (float $dt, array $keys, Canvas $canvas) {
 *       // update + draw; return false to stop
 *   });
 */
final class Loop
{
    private $screen;
    private $input;
    private $frame;

    public function __construct(Screen $screen, Input $input, int $fps = 30)
    {
        $this->screen = $screen;
        $this->input = $input;
        $this->frame = 1 / max(1, $fps);
    }

    /** @param callable(float, string[], Canvas, bool): mixed $tick $dt = seconds since the previous tick */
    public function run(callable $tick): void
    {
        $prev = microtime(true);
        $keys = [];
        while (true) {
            $now = microtime(true);
            $dt = $now - $prev;
            $prev = $now;
            $resized = $this->screen->sync();
            if ($tick($dt, $keys, $this->screen->canvas(), $resized) === false) {
                return;
            }
            $this->screen->flush();
            $keys = [];
            $deadline = $now + $this->frame;
            do {
                $keys = array_merge($keys, $this->input->poll(max(0.0, $deadline - microtime(true))));
            } while (microtime(true) < $deadline);
        }
    }
}
