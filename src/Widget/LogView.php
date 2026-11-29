<?php

declare(strict_types=1);

namespace Nitzer\Widget;

use Nitzer\Canvas;
use Nitzer\Color;
use Nitzer\Input;
use Nitzer\Text;

/**
 * Lines that keep coming: a chat, a sysop log, a build's output. New lines go at the bottom and the view follows
 * them; scroll up to read back and it stays where you are while more arrive, until end (or scrolling back to the
 * bottom) follows again. Long lines wrap at a space, or mid-word when there is none.
 *
 *   $log = new LogView(0, 2, 80, 20);
 *   $log->add('Caller 42 logged on', Color::ansi(Color::LIGHT_GREEN));
 *   $log->addLines($json->lines($data));       // lines in more than one color: [[text, ?Color], ...] each
 *   $log->handle($key);
 *   $log->draw($canvas);
 *
 * Keys: up/down, pageup/pagedown, home/end (end follows again). The wheel scrolls; a click or a drag on the
 * scrollbar scrolls there. Only the last $max lines (as added, before wrapping) are kept.
 *
 * ponytail: a wrapped line starts again at the left edge, not under its own indent.
 */
final class LogView
{
    /** @var Color|null for add() without a color */
    public $fg;
    /** @var Color|null */
    public $bg;
    /** @var Scrollbar|null drawn in the last column when set */
    public $scrollbar;
    /** @var int lines kept */
    public $max;

    /** @var int */
    private $x;
    /** @var int */
    private $y;
    /** @var int */
    private $width;
    /** @var int */
    private $height;
    /** @var array[] the lines added: each a list of [text, ?Color] */
    private $lines = [];
    /** @var array[] the screen rows they wrap to, in the same form */
    private $rows = [];
    /** @var int[] how many rows each line took */
    private $rowsOf = [];
    /** @var int the width $rows were wrapped to */
    private $wrapped = 0;
    private $top = 0;
    private $follow = true;
    private $dragging = false;

    public function __construct(int $x, int $y, int $width, int $height, int $max = 1000)
    {
        $this->x = $x;
        $this->y = $y;
        $this->width = max(2, $width);
        $this->height = max(1, $height);
        $this->max = max(1, $max);
        $this->fg = Color::ansi(Color::LIGHT_GRAY);
        $this->scrollbar = new Scrollbar();
        $this->wrapped = $this->textWidth();
    }

    /** Add text at the bottom; a "\n" in it starts a new line. */
    public function add(string $text, ?Color $fg = null): void
    {
        $this->addLines(array_map(function (string $line) use ($fg): array {
            return [[$line, $fg ?? $this->fg]];
        }, explode("\n", $text)));
    }

    /** @param array[] $lines each a list of [text, ?Color] parts (what Json::lines() gives) */
    public function addLines(array $lines): void
    {
        $this->rewrap();
        foreach ($lines as $line) {
            $this->lines[] = $line;
            $rows = self::wrap($line, $this->textWidth());
            $this->rowsOf[] = count($rows);
            array_push($this->rows, ...$rows);
        }
        $drop = count($this->lines) - $this->max;
        if ($drop > 0) {
            $gone = array_sum(array_splice($this->rowsOf, 0, $drop));
            array_splice($this->lines, 0, $drop);
            array_splice($this->rows, 0, $gone);
            $this->top = max(0, $this->top - $gone); // what you were reading stays in view
        }
    }

    public function clear(): void
    {
        $this->lines = $this->rows = $this->rowsOf = [];
        $this->top = 0;
        $this->follow = true;
    }

    /** @return string[] the lines kept, as plain text */
    public function lines(): array
    {
        return array_map(function (array $line): string {
            return implode('', array_column($line, 0));
        }, $this->lines);
    }

    /** Is it showing the newest lines as they come? */
    public function following(): bool
    {
        return $this->follow;
    }

    /** The first row in view (after wrapping). */
    public function top(): int
    {
        return $this->follow ? $this->maxTop() : $this->top;
    }

    /** Scroll so row $top is at the top; at the bottom it follows again. */
    public function scrollTo(int $top): void
    {
        $this->top = max(0, min($this->maxTop(), $top));
        $this->follow = $this->top >= $this->maxTop();
    }

    public function handle(string $key): void
    {
        $mouse = Input::mouse($key);
        if ($mouse !== null) {
            [$button, $x, $y, $action] = $mouse;
            $bar = $this->scrollbar !== null && $x === $this->x + $this->width - 1 && $y >= $this->y
                && $y < $this->y + $this->height;
            if ($action === 'press') {
                $this->dragging = $button === 'left' && $bar;
            }
            if ($this->dragging) {
                $this->scrollTo(Scrollbar::top($y - $this->y, $this->height, count($this->rows)));
            }

            return;
        }
        $moves = ['up' => -1, 'down' => 1, 'pageup' => -$this->height, 'pagedown' => $this->height,
            'home' => -PHP_INT_MAX >> 1, 'end' => PHP_INT_MAX >> 1];
        if (isset($moves[$key])) {
            $this->scrollTo($this->top() + $moves[$key]);
        }
    }

    /** Put it somewhere else (a Layout rectangle: ->move(...$rect)); a new width wraps again. */
    public function move(int $x, int $y, ?int $width = null, ?int $height = null): void
    {
        $this->x = $x;
        $this->y = $y;
        $this->width = max(2, $width ?? $this->width);
        $this->height = max(1, $height ?? $this->height);
        $this->scrollTo($this->top());
    }

    /** Is the cell at x, y part of it (for mouse clicks)? */
    public function contains(int $x, int $y): bool
    {
        return $x >= $this->x && $x < $this->x + $this->width && $y >= $this->y && $y < $this->y + $this->height;
    }

    public function draw(Canvas $c): void
    {
        $this->rewrap();
        $top = $this->top();
        $w = $this->textWidth();
        $c->fill($this->x, $this->y, $w, $this->height, ' ', $this->fg, $this->bg);
        for ($i = 0; $i < $this->height && isset($this->rows[$top + $i]); $i++) {
            $x = $this->x;
            foreach ($this->rows[$top + $i] as [$text, $fg]) {
                $c->text($x, $this->y + $i, $text, $fg, $this->bg);
                $x += Text::width($text);
            }
        }
        if ($this->scrollbar !== null) {
            $this->scrollbar->draw($c, $this->x + $w, $this->y, $this->height, count($this->rows), $top);
        }
    }

    private function textWidth(): int
    {
        return max(1, $this->width - ($this->scrollbar !== null ? 1 : 0));
    }

    private function maxTop(): int
    {
        $this->rewrap();

        return max(0, count($this->rows) - $this->height);
    }

    /** Wrap everything again when the width changed (move(), or the scrollbar taken away). */
    private function rewrap(): void
    {
        $w = $this->textWidth();
        if ($w === $this->wrapped) {
            return;
        }
        $this->wrapped = $w;
        $this->rows = $this->rowsOf = [];
        foreach ($this->lines as $line) {
            $rows = self::wrap($line, $w);
            $this->rowsOf[] = count($rows);
            array_push($this->rows, ...$rows);
        }
        $this->top = min($this->top, max(0, count($this->rows) - $this->height));
    }

    /**
     * One line of parts as rows of parts at most $width cells wide: broken at the last space that fits, or
     * mid-word when there is none.
     *
     * @param array[] $line [text, ?Color] parts
     * @return array[] rows, each a list of [text, ?Color] parts
     */
    private static function wrap(array $line, int $width): array
    {
        $rows = [];
        $row = [];  // [char, ?Color] each
        $cells = 0;
        $space = -1; // where in $row the last space is
        foreach ($line as [$text, $fg]) {
            foreach (Text::chars($text) as $ch) {
                $w = Text::width($ch);
                if ($cells + $w > $width && $row !== []) {
                    $rest = $space > 0 ? array_slice($row, $space + 1) : [];
                    $rows[] = $space > 0 ? array_slice($row, 0, $space) : $row;
                    $row = $rest;
                    $cells = Text::width(implode('', array_column($rest, 0)));
                    $space = -1;
                    if ($ch === ' ' && $row === []) {
                        continue; // the space it broke at
                    }
                }
                $row[] = [$ch, $fg];
                $cells += $w;
                if ($ch === ' ') {
                    $space = count($row) - 1;
                }
            }
        }
        $rows[] = $row;

        // the characters back into parts, a color each
        return array_map(function (array $chars): array {
            $parts = [];
            foreach ($chars as [$ch, $fg]) {
                $last = count($parts) - 1;
                if ($last >= 0 && $parts[$last][1] == $fg) {
                    $parts[$last][0] .= $ch;
                } else {
                    $parts[] = [$ch, $fg];
                }
            }

            return $parts;
        }, $rows);
    }
}
