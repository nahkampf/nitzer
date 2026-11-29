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
 *
 * Timers run a function later, or again and again, just before a tick (so to within a frame):
 *
 *   $id = $loop->after(3.0, function () use (&$toast) { $toast = null; });   // once, in 3 seconds
 *   $loop->every(5.0, function () use ($log) { $log->add(newMail()); });     // every 5; return false to stop
 *   $loop->cancel($id);
 *
 * Timers belong to the Loop, not to a screen: cancel a screen's timers when it is left. They keep counting
 * between run() calls. A repeating timer that fell behind (a slow frame) runs once, not once for each time missed.
 */
final class Loop
{
    private $screen;
    private $input;
    private $frame;
    /** @var array<int, array{0: float, 1: float|null, 2: callable}> id => [when, every (null: once), function] */
    private $timers = [];
    private $nextId = 1;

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
            $this->fire($now);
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

    /** Run $fn once, $seconds from now. @return int the timer, for cancel() */
    public function after(float $seconds, callable $fn): int
    {
        $this->timers[$this->nextId] = [microtime(true) + $seconds, null, $fn];

        return $this->nextId++;
    }

    /** Run $fn every $seconds, the first time $seconds from now, until it returns false or is cancelled. */
    public function every(float $seconds, callable $fn): int
    {
        $this->timers[$this->nextId] = [microtime(true) + $seconds, max(0.0, $seconds), $fn];

        return $this->nextId++;
    }

    /** Stop a timer; one that has run (after()) or was cancelled already is fine too. */
    public function cancel(int $id): void
    {
        unset($this->timers[$id]);
    }

    /** Run the timers that are due at $now. Run calls it before every tick. */
    public function fire(float $now): void
    {
        foreach ($this->timers as $id => [$when, $every, $fn]) { // a copy: timers added now wait for the next
            if ($when > $now || !isset($this->timers[$id])) { // not yet, or cancelled by one that just ran
                continue;
            }
            if ($every === null) {
                unset($this->timers[$id]);
                $fn();
            } else {
                $this->timers[$id][0] = max($when + $every, $now); // no burst to catch up after a slow frame
                if ($fn() === false) {
                    unset($this->timers[$id]);
                }
            }
        }
    }
}
