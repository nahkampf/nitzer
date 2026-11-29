<?php

declare(strict_types=1);

namespace Nitzer\Widget;

use Nitzer\Ansi;
use Nitzer\Canvas;
use Nitzer\Color;
use Nitzer\Input;
use Nitzer\Text;

/**
 * A formatted input field: it only takes what its mask allows and puts in the punctuation itself.
 *
 * Mask characters (the same scheme as most input masks):
 *   0 digit        9 digit, optional
 *   L letter       ? letter, optional
 *   A letter or digit   a letter or digit, optional
 *   & any character     C any character, optional
 *   \x  a literal x (to put one of the above in as text); anything else is a literal
 *
 * The field is drawn as the whole mask, every character in its own place, with placeholders for the slots not
 * typed yet. The cursor only ever stands on a slot: typing fills it and jumps over the literals to the next one,
 * left/right/home/end and backspace jump back over them the same way. Delete clears the slot under the cursor.
 *
 * In '+009-000 000 999 999' typing 46701234567 gives +467-012 345 67. An optional slot can be left empty by
 * moving on (right), or by typing the literal after it: 46-701234567 (or 46, right, 701234567) gives
 * +46-701 234 567. A character that doesn't fit the slot goes to the first later slot it fits, if only optional
 * slots and literals are in between; otherwise it is refused.
 * handle() returns true on Enter once every required slot is filled; value() is the formatted text.
 */
final class MaskedField
{
    use Validation;

    public const PHONE_INTL = '+009-000 000 999 999';
    public const DATE = '0000-00-00';
    public const TIME = '00:00';
    public const IPV4 = '099.099.099.099';
    public const CARD = '0000 0000 0000 0000';

    private const SLOTS = [
        '0' => ['/^[0-9]$/', false], '9' => ['/^[0-9]$/', true],
        'L' => ['/^\p{L}$/u', false], '?' => ['/^\p{L}$/u', true],
        'A' => ['/^[\p{L}0-9]$/u', false], 'a' => ['/^[\p{L}0-9]$/u', true],
        '&' => ['/^.$/su', false], 'C' => ['/^.$/su', true],
    ];

    /** @var Color|null */
    public $labelFg;
    /** @var Color|null */
    public $fg;
    /** @var Color|null */
    public $bg;
    /** @var Color|null the mask's literals and placeholders ahead of the cursor */
    public $hintFg;
    /** @var string shown for each slot not typed yet */
    public $placeholder = '_';
    /** @var bool draw the blinking cursor (turn off when another field has the focus) */
    public $active = true;

    private $x;
    private $y;
    private $label;
    /** @var array[] [literal char, null, false] or [null, pattern, optional] */
    private $tokens = [];
    /** @var string[] typed characters by token index */
    private $values = [];
    /** @var int the token index of the cursor: always a slot, or count($tokens) after the last one */
    private $cursor = 0;

    public function __construct(int $x, int $y, string $label, string $mask)
    {
        $this->x = $x;
        $this->y = $y;
        $this->label = $label;
        $chars = preg_split('//u', $mask, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        for ($i = 0; $i < count($chars); $i++) {
            if ($chars[$i] === '\\' && isset($chars[$i + 1])) {
                $this->tokens[] = [$chars[++$i], null, false];
            } elseif (isset(self::SLOTS[$chars[$i]])) {
                $this->tokens[] = [null, self::SLOTS[$chars[$i]][0], self::SLOTS[$chars[$i]][1]];
            } else {
                $this->tokens[] = [$chars[$i], null, false];
            }
        }
        if ($this->tokens === []) {
            throw new \InvalidArgumentException('A masked field needs a mask');
        }
        $this->cursor = $this->next(-1);
        $this->labelFg = Color::ansi(Color::LIGHT_CYAN);
        $this->fg = Color::ansi(Color::WHITE);
        $this->bg = Color::ansi(Color::BLUE);
        $this->hintFg = Color::ansi(Color::LIGHT_BLUE);
    }

    /** The formatted text up to the last typed character, without the empty optional slots: '+46-701 234 567'. */
    public function value(): string
    {
        $last = $this->values === [] ? -1 : max(array_keys($this->values));
        $s = '';
        for ($i = 0; $i <= $last; $i++) {
            $s .= $this->values[$i] ?? (string) $this->tokens[$i][0];
        }

        return $s;
    }

    /** Only the typed characters: '46701234567'. */
    public function raw(): string
    {
        $values = $this->values;
        ksort($values);

        return implode('', $values);
    }

    /** Every required slot is filled. */
    public function complete(): bool
    {
        foreach ($this->tokens as $i => [$literal, , $optional]) {
            if ($literal === null && !$optional && !isset($this->values[$i])) {
                return false;
            }
        }

        return true;
    }

    public function clear(): void
    {
        $this->values = [];
        $this->cursor = $this->next(-1);
    }

    /** The cursor's slot, as a token index (count of the mask's characters when it is past the last slot). */
    public function cursor(): int
    {
        return $this->cursor;
    }

    /** Type a string as keys; the characters that don't fit are dropped. */
    public function type(string $text): void
    {
        foreach (preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $ch) {
            $this->put($ch);
        }
    }

    /** @return bool true on Enter when the field is complete */
    public function handle(string $key): bool
    {
        $paste = Input::paste($key);
        if ($paste !== null) {
            foreach (Input::typed($paste) as $k) {
                $this->handle($k);
            }

            return false;
        }
        if ($key === 'enter') {
            return $this->complete();
        }
        switch ($key) {
            case 'esc':
            case 'ctrl-u':
                $this->clear();
                break;
            case 'left':
                $this->cursor = $this->previous($this->cursor);
                break;
            case 'right':
                $this->cursor = $this->next($this->cursor);
                break;
            case 'home':
            case 'ctrl-a':
                $this->cursor = $this->next(-1);
                break;
            case 'end':
            case 'ctrl-e':
                $this->cursor = $this->values === [] ? $this->next(-1) : $this->next(max(array_keys($this->values)));
                break;
            case 'backspace':
                $this->cursor = $this->previous($this->cursor);
                unset($this->values[$this->cursor]);
                break;
            case 'delete':
                unset($this->values[$this->cursor]);
                break;
            default:
                $ch = Input::char($key);
                if ($ch !== null) {
                    $this->put($ch);
                }
        }

        return false;
    }

    /** @return int[] [x, y, width, height] of the field itself (the label is to its left) */
    public function area(): array
    {
        return [$this->x + Text::width($this->label) + 1, $this->y, count($this->tokens), 1];
    }

    /**
     * Put it somewhere else: at x, y. Its size comes from what it shows, so a width and height (from a
     * Layout rectangle: ->move(...$rect)) are ignored.
     */
    public function move(int $x, int $y, ?int $width = null, ?int $height = null): void
    {
        $this->x = $x;
        $this->y = $y;
    }

    /** Is the cell at x, y part of it, label included (for mouse clicks, so a Focus can give it the focus)? */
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
        $c->fill($fx, $this->y, count($this->tokens), 1, ' ', $fg, $bg);
        foreach ($this->tokens as $i => [$literal]) {
            $typed = $this->values[$i] ?? null;
            $cellFg = $typed === null ? $this->hintFg : $fg; // placeholders keep the hint color, even when invalid
            $c->put($fx + $i, $this->y, $typed ?? $literal ?? $this->placeholder, $cellFg, $bg);
        }
        if ($this->active) {
            $at = min($this->cursor, count($this->tokens) - 1); // a full field: on the last character
            $under = $this->values[$at] ?? $this->tokens[$at][0] ?? $this->placeholder;
            $c->put($fx + $at, $this->y, $under, $fg, $bg, Ansi::REVERSE | Ansi::BLINK);
        }
    }

    /** The first slot after token $i, or count($tokens) (just past the last slot) when there is none. */
    private function next(int $i): int
    {
        $end = count($this->tokens);
        do {
            $i++;
        } while ($i < $end && $this->tokens[$i][0] !== null);

        return min($i, $end);
    }

    /** The last slot before token $i, or $i itself when there is none. */
    private function previous(int $i): int
    {
        for ($j = $i - 1; $j >= 0; $j--) {
            if ($this->tokens[$j][0] === null) {
                return $j;
            }
        }

        return $i;
    }

    /**
     * Put $ch in the cursor's slot, or in the first later slot it fits if only optional slots and literals are
     * in between; a literal typed as itself moves the cursor past it. Anything else is refused.
     */
    private function put(string $ch): void
    {
        for ($i = $this->cursor; $i < count($this->tokens); $i++) {
            [$literal, $pattern, $optional] = $this->tokens[$i];
            if ($literal !== null) {
                if ($literal === $ch && $i > $this->cursor) { // typed the separator: on to the slot after it
                    $this->cursor = $this->next($i);

                    return;
                }
                continue;
            }
            if (preg_match($pattern, $ch) === 1) {
                $this->values[$i] = $ch;
                $this->cursor = $this->next($i);

                return;
            }
            if (!$optional || isset($this->values[$i])) {
                return; // never pass a required slot, or overwrite-skip one that holds something
            }
        }
    }
}
