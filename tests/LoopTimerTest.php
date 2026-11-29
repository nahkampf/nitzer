<?php

declare(strict_types=1);

namespace Nitzer\Tests;

use Nitzer\Canvas;
use Nitzer\Headless;
use Nitzer\Input;
use Nitzer\Loop;
use PHPUnit\Framework\TestCase;

/** Timers in Loop: once, again and again, cancelled. */
final class LoopTimerTest extends TestCase
{
    public function testTimersRunWhenDueAndCanBeCancelled(): void
    {
        $in = fopen('php://memory', 'r');
        $this->assertNotFalse($in);
        $loop = new Loop((new Headless(10, 2))->screen(), new Input($in));
        $t0 = microtime(true);
        $ran = [];
        $loop->after(1.0, function () use (&$ran) {
            $ran[] = 'once';
        });
        $count = 0;
        $loop->every(0.5, function () use (&$ran, &$count) {
            $ran[] = 'every';

            return ++$count < 3;                                     // false the third time: stops
        });
        $gone = $loop->after(0.1, function () use (&$ran) {
            $ran[] = 'cancelled';
        });
        $loop->cancel($gone);
        $loop->cancel($gone);                                        // twice is fine

        $loop->fire($t0 + 0.4);
        $this->assertSame([], $ran);
        $loop->fire($t0 + 0.6);
        $loop->fire($t0 + 0.7);                                      // next one at 1.1, not before
        $this->assertSame(['every'], $ran);
        $loop->fire($t0 + 5.0);                                      // late: each runs once, no catching up
        $this->assertSame(['every', 'once', 'every'], $ran);
        $loop->fire($t0 + 9.0);
        $loop->fire($t0 + 20.0);                                     // stopped after the third
        $this->assertSame(['every', 'once', 'every', 'every'], $ran);
    }

    public function testRunFiresTimersBeforeTheTick(): void
    {
        $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP); // input that never comes
        $this->assertNotFalse($pair);
        $loop = new Loop((new Headless(10, 2))->screen(), new Input($pair[0]), 100);
        $done = false;
        $loop->after(0.05, function () use (&$done) {
            $done = true;
        });
        $start = microtime(true);
        $loop->run(function (float $dt, array $keys, Canvas $c) use (&$done, $start) {
            return !$done && microtime(true) - $start < 2;
        });
        $this->assertTrue($done);
        $this->assertLessThan(1.0, microtime(true) - $start);
    }
}
