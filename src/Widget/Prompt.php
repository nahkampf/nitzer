<?php

declare(strict_types=1);

namespace Nitzer\Widget;

use Nitzer\Ansi;
use Nitzer\Canvas;
use Nitzer\Color;
use Nitzer\Input;
use Nitzer\Text;

/**
 * Single-line text input: "Label: [field____]". handle() returns true when Enter is pressed;
 * read the result with text(). Esc clears the field. Supports left/right/home/end/backspace/delete,
 * ctrl-a/e (home/end), ctrl-u (clear), ctrl-k (kill to end), and an optional mask for passwords.
 *
 * Set $allow to a pattern a single character must match, and every other key is dropped before it is drawn:
 *
 *   $p = new Prompt(4, 5, 'Amount:', 10, PHP_INT_MAX);   // any length, scrolls
 *   $p->allow = Prompt::DIGITS;                          // or LETTERS, ALNUM, or a pattern of your own
 *
 * For a fixed layout (exact lengths, punctuation) use MaskedField instead.
 */
final class Prompt
{
    use Validation;

    public const DIGITS = '/^[0-9]$/';
    public const LETTERS = '/^\p{L}$/u';
    public const ALNUM = '/^[\p{L}0-9]$/u';

    /** @var Color|null */
    public $labelFg;
    /** @var Color|null */
    public $fg;
    /** @var Color|null */
    public $bg;
    /** @var bool draw the blinking cursor (turn off when another field has the focus) */
    public $active = true;
    /** @var string|null a regex each typed character must match; null takes everything */
    public $allow;

    private $x;
    private $y;
    private $label;
    private $width;
    private $max;
    private $mask;
    private $chars = [];
    private $pos = 0;
    private $scroll = 0;

    /**
     * @param int         $width visible field width
     * @param int|null    $max   max characters (default: the width)
     * @param string|null $mask  character shown instead of the real ones, e.g. '*'
     */
    public function __construct(
        int $x,
        int $y,
        string $label,
        int $width = 20,
        ?int $max = null,
        ?string $mask = null
    ) {
        $this->x = $x;
        $this->y = $y;
        $this->label = $label;
        $this->width = max(1, $width);
        $this->max = $max ?? $this->width;
        $this->mask = $mask;
        $this->labelFg = Color::ansi(Color::LIGHT_CYAN);
        $this->fg = Color::ansi(Color::WHITE);
        $this->bg = Color::ansi(Color::BLUE);
    }

    public function text(): string
    {
        return implode('', $this->chars);
    }

    /** @return bool true when Enter was pressed */
    public function handle(string $key): bool
    {
        $paste = Input::paste($key);
        if ($paste !== null) {
            foreach (Input::typed($paste) as $k) {
                $this->handle($k);
            }

            return false;
        }
        $mouse = Input::mouse($key);
        if ($mouse !== null) {
            [$button, $x, $y, $action] = $mouse;
            [$fx] = $this->area();
            if ($button === 'left' && $action === 'press' && $this->contains($x, $y) && $x >= $fx) {
                $col = 0;
                $this->pos = $this->scroll;
                $n = count($this->chars);
                while ($this->pos < $n && $col + $this->cellsOf($this->chars[$this->pos]) <= $x - $fx) {
                    $col += $this->cellsOf($this->chars[$this->pos++]);
                }
                $this->follow();
            }

            return false;
        }
        $n = count($this->chars);
        switch ($key) {
            case 'enter':
                return true;
            case 'left':
                $this->pos = max(0, $this->pos - 1);
                break;
            case 'right':
                $this->pos = min($n, $this->pos + 1);
                break;
            case 'home':
            case 'ctrl-a':
                $this->pos = 0;
                break;
            case 'end':
            case 'ctrl-e':
                $this->pos = $n;
                break;
            case 'backspace':
                if ($this->pos > 0) {
                    array_splice($this->chars, --$this->pos, 1);
                }
                break;
            case 'delete':
                array_splice($this->chars, $this->pos, 1);
                break;
            case 'ctrl-k':
                array_splice($this->chars, $this->pos);
                break;
            case 'esc':
            case 'ctrl-u':
                $this->chars = [];
                $this->pos = 0;
                break;
            default:
                $ch = Input::char($key);
                if ($ch !== null && $n < $this->max && ($this->allow === null || preg_match($this->allow, $ch) === 1)) {
                    array_splice($this->chars, $this->pos++, 0, [$ch]);
                }
        }
        $this->follow();

        return false;
    }

    /** Scroll so the cursor, and the character under it, fit in the field (wide characters take two cells). */
    private function follow(): void
    {
        $at = $this->cursorCell();
        $this->scroll = max(min($this->scroll, $at), $at - $this->width + 1, 0);
        while ($this->scroll < $at && $this->cellsTo($at) + $this->cellsOf($this->chars[$at] ?? ' ') > $this->width) {
            $this->scroll++;
        }
    }

    /** Cells from the first character shown to character $to. */
    private function cellsTo(int $to): int
    {
        $n = 0;
        for ($i = $this->scroll; $i < $to; $i++) {
            $n += $this->cellsOf($this->chars[$i]);
        }

        return $n;
    }

    private function cellsOf(string $ch): int
    {
        return $this->mask !== null ? 1 : Text::cells($ch);
    }

    /** Where the cursor block goes: after the text, or on the last character once the field is full. */
    private function cursorCell(): int
    {
        return min($this->pos, max(0, $this->max - 1));
    }

    /** @return int[] [x, y, width, height] of the field itself (the label is to its left) */
    public function area(): array
    {
        return [$this->x + Text::width($this->label) + 1, $this->y, $this->width, 1];
    }

    /**
     * Put it somewhere else (a Layout rectangle: ->move(...$rect)): x, y and the width, the label included; null
     * keeps it. It is one row high, so a height is ignored.
     */
    public function move(int $x, int $y, ?int $width = null, ?int $height = null): void
    {
        $this->x = $x;
        $this->y = $y;
        if ($width !== null) {
            $this->width = max(1, $width - Text::width($this->label) - 1);
            $this->follow();
        }
    }

    /** Is the cell at x, y part of it, label included (for mouse clicks: a click in the field moves the cursor)? */
    public function contains(int $x, int $y): bool
    {
        [$fx, , $w] = $this->area();

        return $y === $this->y && $x >= $this->x && $x < $fx + $w;
    }

    public function draw(Canvas $c): void
    {
        $fg = $this->fieldFg($this->fg);
        $bg = $this->fieldBg($this->bg);
        $c->text($this->x, $this->y, $this->label, $this->labelFg);
        $fx = $this->x + Text::width($this->label) + 1;
        $c->fill($fx, $this->y, $this->width, 1, ' ', $fg, $bg);
        $col = 0;
        foreach (array_slice($this->chars, $this->scroll) as $ch) {
            if ($col + $this->cellsOf($ch) > $this->width) {
                break;
            }
            $c->text($fx + $col, $this->y, $this->mask ?? $ch, $fg, $bg);
            $col += $this->cellsOf($ch);
        }
        if (!$this->active) {
            return;
        }
        // the terminal cursor is hidden: draw a blinking block (software blink, like a DOS prompt)
        $at = $this->cursorCell();
        $under = $this->chars[$at] ?? ' ';
        $shown = $this->mask !== null && $under !== ' ' ? $this->mask : $under;
        $c->text($fx + $this->cellsTo($at), $this->y, $shown, $fg, $bg, Ansi::REVERSE | Ansi::BLINK);
    }
}
