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
        $at = $this->cursorCell();
        $this->scroll = max(min($this->scroll, $at), $at - $this->width + 1);

        return false;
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

    public function draw(Canvas $c): void
    {
        $fg = $this->fieldFg($this->fg);
        $bg = $this->fieldBg($this->bg);
        $c->text($this->x, $this->y, $this->label, $this->labelFg);
        $fx = $this->x + Text::width($this->label) + 1;
        $c->fill($fx, $this->y, $this->width, 1, ' ', $fg, $bg);
        foreach (array_slice($this->chars, $this->scroll, $this->width) as $i => $ch) {
            $c->put($fx + $i, $this->y, $this->mask ?? $ch, $fg, $bg);
        }
        if (!$this->active) {
            return;
        }
        // the terminal cursor is hidden: draw a blinking block (software blink, like a DOS prompt)
        $at = $this->cursorCell();
        $cx = $at - $this->scroll;
        $under = $this->chars[$at] ?? ' ';
        $shown = $this->mask !== null && $under !== ' ' ? $this->mask : $under;
        $c->put($fx + $cx, $this->y, $shown, $fg, $bg, Ansi::REVERSE | Ansi::BLINK);
    }
}
