<?php

declare(strict_types=1);

namespace Nitzer\Tests;

use Nitzer\Canvas;
use Nitzer\Color;
use Nitzer\Effect\FadeIn;
use Nitzer\Effect\FadeOut;
use Nitzer\Effect\Pulse;
use PHPUnit\Framework\TestCase;

final class PulseFadeTest extends TestCase
{
    /** @param object $effect a Pulse, FadeIn or FadeOut: the color its text is drawn in */
    private function colorOf($effect, ?Color $fg): ?Color
    {
        $c = new Canvas(3, 2);
        $effect->draw($c, 0, 0, $fg);

        return $c->cell(0, 0)[1];
    }

    public function testPulseFlashesThroughTheColorsThenBack(): void
    {
        $r = Color::ansi(Color::RED);
        $g = Color::ansi(Color::GREEN);
        $base = Color::ansi(Color::WHITE);
        $make = function (float $t) use ($r, $g): Pulse {
            $p = new Pulse('ab', [$r, $g], 'slow', false); // slow = 3 steps/s; a flash is 3 steps = 1 second
            $p->advance($t);

            return $p;
        };
        $this->assertSame($r, $this->colorOf($make(0.1), $base));
        $this->assertSame($g, $this->colorOf($make(0.4), $base));
        $this->assertSame($base, $this->colorOf($make(0.7), $base)); // back at the original color
        $this->assertFalse($make(0.9)->done());
        $this->assertTrue($make(1.0)->done());
        $this->assertSame($base, $this->colorOf($make(5.0), $base));
    }

    public function testPulseLoopsAfterThePause(): void
    {
        $r = Color::ansi(Color::RED);
        $base = Color::ansi(Color::WHITE);
        $make = function (float $t) use ($r): Pulse {
            $p = new Pulse('x', [$r], 'slow', true, 1.0); // flash = 2 steps = 2/3 s, then 1 s pause: cycle 5/3 s
            $p->advance($t);

            return $p;
        };
        $this->assertSame($r, $this->colorOf($make(0.1), $base));
        $this->assertSame($base, $this->colorOf($make(0.5), $base));  // back to the original
        $this->assertSame($base, $this->colorOf($make(1.2), $base));  // pausing
        $this->assertSame($r, $this->colorOf($make(5 / 3 + 0.1), $base)); // the next flash
        $this->assertFalse($make(100.0)->done());
    }

    public function testPulseAndFadeValidateTheirArguments(): void
    {
        $bad = [
            function () {
                new Pulse('x', [], 'slow');
            },
            function () {
                new Pulse('x', [Color::ansi(1)], 'warp');
            },
            function () {
                new Pulse('x', [Color::ansi(1)], 'slow', true, -1.0);
            },
            function () {
                new FadeIn('x', [], null, 'warp');
            },
        ];
        foreach ($bad as $make) {
            try {
                $make();
                $this->fail('expected an InvalidArgumentException');
            } catch (\InvalidArgumentException $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }
    }

    public function testFadeInStepsFromTheBackgroundToTheTextColor(): void
    {
        $a = Color::ansi(Color::DARK_GRAY);
        $b = Color::ansi(Color::LIGHT_GRAY);
        $fg = Color::ansi(Color::WHITE);
        $black = Color::ansi(Color::BLACK);
        $make = function (float $t) use ($a, $b): FadeIn {
            $f = new FadeIn('hi', [$a, $b], null, 'slow'); // slow = 4 steps/s; background, a, b, text: 4 states
            $f->advance($t);

            return $f;
        };
        $this->assertEquals($black, $this->colorOf($make(0.1), $fg)); // starts invisible: the default background
        $this->assertSame($a, $this->colorOf($make(0.3), $fg));
        $this->assertSame($b, $this->colorOf($make(0.55), $fg));
        $this->assertFalse($make(0.7)->done());
        $this->assertSame($fg, $this->colorOf($make(0.8), $fg));
        $this->assertTrue($make(0.8)->done());
        $this->assertSame($fg, $this->colorOf($make(10.0), $fg)); // stays put
    }

    public function testFadeOutRetracesTheSteps(): void
    {
        $a = Color::ansi(Color::DARK_GRAY);
        $b = Color::ansi(Color::LIGHT_GRAY);
        $fg = Color::ansi(Color::WHITE);
        $bg = Color::ansi(Color::BLUE);
        $make = function (float $t) use ($a, $b, $bg): FadeOut {
            $f = new FadeOut("hi\nthere", [$a, $b], $bg, 'slow');
            $f->advance($t);

            return $f;
        };
        $this->assertSame($fg, $this->colorOf($make(0.1), $fg));
        $this->assertSame($b, $this->colorOf($make(0.3), $fg));
        $this->assertSame($a, $this->colorOf($make(0.55), $fg));
        $this->assertSame($bg, $this->colorOf($make(0.8), $fg)); // ends in the background color, invisible
        $this->assertTrue($make(0.8)->done());
        $c = new Canvas(6, 2);
        $make(0.8)->draw($c, 0, 0, $fg);
        $this->assertSame('there', $c->cell(0, 1)[0] . $c->cell(1, 1)[0] . $c->cell(2, 1)[0]
            . $c->cell(3, 1)[0] . $c->cell(4, 1)[0]); // every line is drawn
    }
}
