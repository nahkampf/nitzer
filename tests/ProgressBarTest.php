<?php

declare(strict_types=1);

namespace Nitzer\Tests;

use Nitzer\Ansi;
use Nitzer\Color;
use Nitzer\Config;
use Nitzer\ProgressBar;
use Nitzer\Text;
use PHPUnit\Framework\TestCase;

final class ProgressBarTest extends TestCase
{
    public function testRender(): void
    {
        $bar = new ProgressBar(10, 10);
        $this->assertSame('[░░░░░░░░░░]   0%', $bar->render());
        $bar->set(4, 'jobs');
        $this->assertSame('[████░░░░░░]  40% jobs', $bar->render());
        $bar->set(10);
        $this->assertSame('[██████████] 100% jobs', $bar->render()); // a null label keeps the old one
        $bar->fillChar = '#';
        $bar->emptyChar = '.';
        $bar->set(5);
        $this->assertSame('[#####.....]  50% jobs', $bar->render());
    }

    public function testClampsAndAdvances(): void
    {
        $bar = new ProgressBar(4, 4);
        $this->assertSame(1, $bar->advance()->value());
        $this->assertSame(4, $bar->advance(99)->value());
        $this->assertSame(0, $bar->set(-5)->value());
        $this->assertSame(25, $bar->advance()->percent());
        $this->assertFalse($bar->done());
        $this->assertTrue($bar->finish()->done());
    }

    public function testZeroTotalIsDone(): void
    {
        $bar = new ProgressBar(0, 4);
        $this->assertSame(100, $bar->percent());
        $this->assertTrue($bar->done());
        $this->assertSame('[████] 100%', $bar->render());
        $this->assertSame(0, (new ProgressBar(-3))->total());
    }

    public function testRenderFitsTheLineAndCutsTheLabel(): void
    {
        $bar = new ProgressBar(10, 50);
        $bar->set(5, 'a rather long label that cannot possibly fit');
        $this->assertLessThanOrEqual(30, Text::width($bar->render(null, 30)));
        $this->assertSame('[██░░░]  40%', (new ProgressBar(5, 5))->set(2)->render(null, 12));
        $this->assertSame('[░]   0%', (new ProgressBar(5, 50))->render(null, 3)); // never below one cell
    }

    public function testStylesTheFillAndEmptyParts(): void
    {
        $ansi = new Ansi(new Config(['terminal' => 'xterm', 'colors' => 16]));
        $bar = new ProgressBar(2, 2);
        $bar->set(1);
        $this->assertSame("[\e[0;92m█\e[0m\e[0;90m░\e[0m]  50%", $bar->render($ansi));
        $bar->textFg = Color::ansi(Color::YELLOW);
        $this->assertStringContainsString("\e[0;93m[\e[0m", $bar->render($ansi));
    }

    public function testAttachedBarRedrawsOnlyWhenChangedAndEndsTheLineOnce(): void
    {
        $out = [];
        $bar = new ProgressBar(4, 4);
        $bar->attach(function (string $s) use (&$out): void {
            $out[] = $s;
        }, null, 40, '  ');
        $this->assertSame(["\r  [░░░░]   0%\e[K"], $out);          // drawn at once, indented
        $bar->set(0);
        $this->assertCount(1, $out);                                // nothing changed: nothing written
        $bar->advance();
        $this->assertSame("\r  [█░░░]  25%\e[K", $out[1]);
        $bar->advance(2, 'x');
        $bar->advance();
        $this->assertSame("\r  [████] 100% x\e[K\n", $out[3]);       // the line ends with the newline
        $bar->advance();
        $bar->set(1);
        $bar->finish();
        $this->assertCount(4, $out);                                // and never again
    }

    public function testAttachingAFinishedBarWritesTheNewlineOnce(): void
    {
        $out = [];
        (new ProgressBar(0, 3))->attach(function (string $s) use (&$out): void {
            $out[] = $s;
        }, null, 40);
        $this->assertSame(["\r[███] 100%\e[K\n"], $out);
    }
}
