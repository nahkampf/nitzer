<?php

declare(strict_types=1);

namespace Nitzer;

/**
 * A progress bar for line-oriented output:  [██████░░░░░░░░]  43% label
 *
 *   $bar = $console->progress(200);        // draws at once; the bar redraws itself on one line
 *   foreach ($jobs as $job) { ...; $bar->advance(1, $job->name); }
 *
 * set() and advance() clamp to 0..total, redraw only when the line actually changed, and end the line with a
 * newline once the total is reached (exactly once). A total of 0 counts as done. render() builds the line
 * without drawing it, which is also how to use the bar somewhere else (a Canvas, a log).
 * The colors, characters and width are public properties.
 *
 * ponytail: it redraws with "\r" and an erase-to-end-of-line, so output must be an ANSI terminal; piped to a
 * file it logs every redraw.
 */
final class ProgressBar
{
    /** @var Color|null the filled part (default bright green) */
    public $fillFg;
    /** @var Color|null the empty part (default dark gray) */
    public $emptyFg;
    /** @var Color|null the brackets, percentage and label */
    public $textFg;
    /** @var string */
    public $fillChar = '█';
    /** @var string */
    public $emptyChar = '░';
    /** @var int the bar itself in cells; it shrinks to fit the line when needed */
    public $width;

    private $total;
    private $value = 0;
    private $label = '';
    private $write;
    private $ansi;
    private $maxWidth = 0;
    private $indent = '';
    private $lastDrawn;
    private $finished = false;

    public function __construct(int $total, int $width = 30)
    {
        $this->total = max(0, $total);
        $this->width = max(1, $width);
        $this->fillFg = Color::ansi(Color::LIGHT_GREEN);
        $this->emptyFg = Color::ansi(Color::DARK_GRAY);
    }

    /**
     * Draw on a terminal: every change redraws this line. Console::progress() does this for you.
     *
     * @param callable  $write    receives the string to write
     * @param int       $maxWidth the line is cut to this many cells (leave one free so it never wraps)
     * @param string    $indent   printed at the start of every redraw
     */
    public function attach(callable $write, ?Ansi $ansi, int $maxWidth, string $indent = ''): self
    {
        $this->write = $write;
        $this->ansi = $ansi;
        $this->maxWidth = max(1, $maxWidth);
        $this->indent = $indent;
        $this->redraw();

        return $this;
    }

    public function total(): int
    {
        return $this->total;
    }

    public function value(): int
    {
        return $this->value;
    }

    public function percent(): int
    {
        return $this->total === 0 ? 100 : intdiv($this->value * 100, $this->total);
    }

    public function done(): bool
    {
        return $this->value >= $this->total;
    }

    /** Jump to $value (clamped). A null label keeps the current one. */
    public function set(int $value, ?string $label = null): self
    {
        $this->value = max(0, min($this->total, $value));
        if ($label !== null) {
            $this->label = $label;
        }
        $this->redraw();

        return $this;
    }

    public function advance(int $step = 1, ?string $label = null): self
    {
        return $this->set($this->value + $step, $label);
    }

    /** Go to 100% and end the line. */
    public function finish(): self
    {
        return $this->set($this->total);
    }

    /**
     * The bar as a string, shortened to $maxWidth cells (default: no limit). Styled when $ansi is given.
     */
    public function render(?Ansi $ansi = null, ?int $maxWidth = null): string
    {
        $percent = sprintf('%3d%%', $this->percent());
        $bar = $this->width;
        if ($maxWidth !== null) {
            $bar = max(1, min($bar, $maxWidth - 2 - 1 - 4)); // brackets, a space, the percentage
        }
        $filled = $this->total === 0 ? $bar : intdiv($bar * $this->value, $this->total);
        $label = $this->label === '' ? '' : ' ' . $this->label;
        if ($maxWidth !== null) {
            $room = max(0, $maxWidth - ($bar + 2 + 1 + 4));
            $label = implode('', array_slice(Text::chars($label), 0, $room));
        }
        $paint = function (string $text, ?Color $fg) use ($ansi): string {
            return $ansi === null || $fg === null || $text === '' ? $text : $ansi->wrap($text, $fg);
        };

        return $paint('[', $this->textFg)
            . $paint(str_repeat($this->fillChar, $filled), $this->fillFg)
            . $paint(str_repeat($this->emptyChar, $bar - $filled), $this->emptyFg)
            . $paint('] ' . $percent . $label, $this->textFg);
    }

    private function redraw(): void
    {
        if ($this->write === null || $this->finished) {
            return;
        }
        $line = $this->indent . $this->render($this->ansi, $this->maxWidth - Text::width($this->indent));
        if ($line === $this->lastDrawn && !$this->done()) {
            return;
        }
        $out = '';
        if ($line !== $this->lastDrawn) {
            $out = "\r" . $line . "\e[K";
        }
        $this->lastDrawn = $line;
        if ($this->done()) {
            $this->finished = true;
            $out .= "\n";
        }
        ($this->write)($out);
    }
}
