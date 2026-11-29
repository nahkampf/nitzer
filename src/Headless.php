<?php

declare(strict_types=1);

namespace Nitzer;

/**
 * A screen without a terminal, for tests: run the same tick function you give Loop, with the keys you choose, then
 * read what is on screen. No tty, no waiting: each key is one tick (dt 1/30 s, the clock moves on with it).
 *
 *   $h = new Headless(80, 25);
 *   $h->run($tick, 'down', 'down', 'enter');             // a tick with no keys, then one for each key
 *   $this->assertStringContainsString('Saved', $h->line(10));
 *   [$x, $y] = $h->find('OK');                            // where it is, to click it
 *   $h->run($tick, "mouse-left:$x,$y");
 *
 * $options are Config options; by default the xterm profile, UTF-8 and 256 colors. Code that takes a Terminal or a
 * Screen gets terminal() and screen(); output() has the bytes the screen sent (escape sequences and all).
 */
final class Headless
{
    private const DT = 1 / 30;

    private $out;
    private $term;
    private $screen;
    private $clock = 0.0;

    /** @param array<string, mixed> $options Config options ('size' is $width x $height) */
    public function __construct(int $width = 80, int $height = 25, array $options = [])
    {
        $out = fopen('php://memory', 'w+');
        if ($out === false) {
            throw new \RuntimeException('No memory stream');
        }
        $this->out = $out;
        $options = ['size' => [$width, $height]] + $options
            + ['terminal' => 'xterm', 'charset' => 'utf-8', 'colors' => '256'];
        $this->term = new Terminal(new Config($options), $out, $out);
        $this->screen = new Screen($this->term);
    }

    public function terminal(): Terminal
    {
        return $this->term;
    }

    public function screen(): Screen
    {
        return $this->screen;
    }

    public function canvas(): Canvas
    {
        return $this->screen->canvas();
    }

    /**
     * Tick once with no keys, as Loop starts, then once for each key, flushing after each, like Loop.
     *
     * @param callable(float, string[], Canvas, bool): mixed $tick
     * @return bool true when the tick returned false (it would have stopped the Loop); the keys after it are not sent
     */
    public function run(callable $tick, string ...$keys): bool
    {
        foreach (
            array_merge([[]], array_map(function (string $k): array {
                return [$k];
            }, $keys)) as $batch
        ) {
            $this->clock += self::DT;
            if ($tick(self::DT, $batch, $this->screen->canvas(), false) === false) {
                return true;
            }
            $this->screen->flush($this->clock);
        }

        return false;
    }

    /** Row $y as text, trailing spaces taken off. */
    public function line(int $y): string
    {
        $c = $this->canvas();
        $s = '';
        for ($x = 0; $x < $c->width(); $x++) {
            $s .= $c->cell($x, $y)[0];
        }

        return rtrim($s, ' ');
    }

    /** The whole screen as text, a line a row, trailing spaces and empty rows at the end taken off. */
    public function text(): string
    {
        return rtrim(implode("\n", array_map([$this, 'line'], range(0, $this->canvas()->height() - 1))), "\n");
    }

    /**
     * Where $text first is on screen (within a row), top to bottom.
     *
     * @return int[]|null [x, y], or null when it isn't there
     */
    public function find(string $text): ?array
    {
        for ($y = 0; $y < $this->canvas()->height(); $y++) {
            $at = strpos($this->line($y), $text);
            if ($at !== false) {
                $x = 0;
                for ($bytes = 0; $bytes < $at; $x++) { // cells, not bytes: count the cells before it
                    $bytes += strlen($this->canvas()->cell($x, $y)[0]);
                }
                while ($x < $this->canvas()->width() && $this->canvas()->cell($x, $y)[0] === '') {
                    $x++; // the right half of a wide character before it
                }

                return [$x, $y];
            }
        }

        return null;
    }

    /** The cell at x, y: [char, ?Color fg, ?Color bg, attrs] (and the URL in a link). */
    public function cell(int $x, int $y): array
    {
        return $this->canvas()->cell($x, $y);
    }

    /** Everything sent to the terminal so far. */
    public function output(): string
    {
        rewind($this->out);

        return (string) stream_get_contents($this->out);
    }
}
