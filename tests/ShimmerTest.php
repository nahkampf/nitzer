<?php

declare(strict_types=1);

namespace Nitzer\Tests;

use Nitzer\Canvas;
use Nitzer\Color;
use Nitzer\Effect\Shimmer;
use PHPUnit\Framework\TestCase;

final class ShimmerTest extends TestCase
{
    private $base;

    /** One shared instance: the tests compare cell colors by identity. */
    private function base(): Color
    {
        return $this->base ?? ($this->base = Color::ansi(Color::DARK_GRAY));
    }

    private function colors(Shimmer $s, int $width, int $height = 1): array
    {
        $c = new Canvas($width, $height);
        $s->draw($c, 0, 0, $this->base());

        return array_column($c->cells(), 1);
    }

    /** @var array<string, float> elapsed time already fed to each shimmer */
    private $fed = [];

    /** Move to an exact step ('slow' is 6 steps/second; +0.5 keeps clear of rounding). */
    private function stepTo(Shimmer $s, int $steps): void
    {
        $key = spl_object_hash($s);
        $target = ($steps + 0.5) / 6;
        $s->advance($target - ($this->fed[$key] ?? 0.0));
        $this->fed[$key] = $target;
    }

    public function testSweepsRightLikeTheFrames(): void
    {
        $w = Color::ansi(Color::WHITE);
        $m = Color::ansi(Color::LIGHT_GRAY);
        $b = $this->base();
        $s = new Shimmer('Hello', [$w, $m], 'slow', 'right', false);

        $this->assertSame([$b, $b, $b, $b, $b], $this->colors($s, 5));      // frame 1: rest
        $this->stepTo($s, 1);
        $this->assertSame([$m, $b, $b, $b, $b], $this->colors($s, 5));      // the highlight enters
        $this->stepTo($s, 2);
        $this->assertSame([$w, $m, $b, $b, $b], $this->colors($s, 5));
        $this->stepTo($s, 3);
        $this->assertSame([$m, $w, $m, $b, $b], $this->colors($s, 5));
        $this->stepTo($s, 6);
        $this->assertSame([$b, $b, $b, $m, $w], $this->colors($s, 5));
        $this->stepTo($s, 7);
        $this->assertSame([$b, $b, $b, $b, $m], $this->colors($s, 5));      // the last frame of the pass
        $this->assertFalse($s->done());
        $this->stepTo($s, 8);
        $this->assertSame([$b, $b, $b, $b, $b], $this->colors($s, 5));
        $this->assertTrue($s->done());
    }

    public function testSweepsLeft(): void
    {
        $w = Color::ansi(Color::WHITE);
        $m = Color::ansi(Color::LIGHT_GRAY);
        $b = $this->base();
        $s = new Shimmer('Hello', [$w, $m], 'slow', 'left', false);
        $this->stepTo($s, 1);
        $this->assertSame([$b, $b, $b, $b, $m], $this->colors($s, 5));
        $this->stepTo($s, 2);
        $this->assertSame([$b, $b, $b, $m, $w], $this->colors($s, 5));
    }

    public function testLoopRestartsAfterOneRestFrame(): void
    {
        $w = Color::ansi(Color::WHITE);
        $b = $this->base();
        $s = new Shimmer('ab', [$w], 'slow', 'right', true); // one color: period = 2 + 1 = 3
        $this->stepTo($s, 0);
        $this->assertSame([$b, $b], $this->colors($s, 2));
        $this->stepTo($s, 1);
        $this->assertSame([$w, $b], $this->colors($s, 2));
        $this->stepTo($s, 2);
        $this->assertSame([$b, $w], $this->colors($s, 2));
        $this->stepTo($s, 3); // wrapped: the rest frame again
        $this->assertSame([$b, $b], $this->colors($s, 2));
        $this->stepTo($s, 4);
        $this->assertSame([$w, $b], $this->colors($s, 2));
        $this->stepTo($s, 300);
        $this->assertFalse($s->done()); // never done while looping
    }

    public function testFollowsTheTextAcrossLinesAndSkipsNewlines(): void
    {
        $w = Color::ansi(Color::WHITE);
        $b = $this->base();
        $s = new Shimmer("ab\ncd", [$w], 'slow', 'right', false);
        $this->stepTo($s, 3); // peak on the 3rd visible character: 'c' (the newline doesn't count)
        $cells = $this->colors($s, 2, 2);
        $this->assertSame([$b, $b, $w, $b], $cells);
    }

    public function testSpeedsAndValidation(): void
    {
        $fast = new Shimmer('abcdefghij', [Color::ansi(Color::WHITE)], 'fast', 'right', false);
        $fast->advance(1.0); // 30 steps a second: the whole pass (10 + 1) is over well within a second
        $this->assertTrue($fast->done());
        foreach ([[[], 'slow', 'left'], [[Color::ansi(1)], 'warp', 'left'], [[Color::ansi(1)], 'slow', 'up']] as $bad) {
            try {
                new Shimmer('x', $bad[0], $bad[1], $bad[2]);
                $this->fail('expected an InvalidArgumentException');
            } catch (\InvalidArgumentException $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }
    }
}
