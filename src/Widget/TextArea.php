<?php

declare(strict_types=1);

namespace Nitzer\Widget;

use Nitzer\Ansi;
use Nitzer\Canvas;
use Nitzer\Color;
use Nitzer\Input;

/**
 * Multiline text input, $width x $height cells, scrolling both ways when the text is bigger. Enter starts a new
 * line; handle() returns true when the save key is pressed, so the caller can read text() and move the focus on.
 * Keys: arrows, home/end (of the line), pageup/pagedown, backspace/delete (joining lines at the ends), ctrl-k.
 *
 * The save key is ctrl-d by default: ctrl-s and ctrl-z usually never arrive, the terminal takes them (XOFF, suspend).
 */
final class TextArea
{
    use Validation;

    /** @var Color|null */
    public $fg;
    /** @var Color|null */
    public $bg;
    /** @var bool draw the blinking cursor (turn off when another field has the focus) */
    public $active = true;

    private $x;
    private $y;
    private $width;
    private $height;
    private $saveKey;
    /** @var string[][] one array of characters per line */
    private $lines = [[]];
    private $row = 0;
    private $col = 0;
    private $top = 0;
    private $left = 0;

    public function __construct(int $x, int $y, int $width, int $height, string $saveKey = 'ctrl-d', string $text = '')
    {
        $this->x = $x;
        $this->y = $y;
        $this->width = max(1, $width);
        $this->height = max(1, $height);
        $this->saveKey = $saveKey;
        $this->fg = Color::ansi(Color::WHITE);
        $this->bg = Color::ansi(Color::BLUE);
        $this->setText($text);
    }

    /** The lines joined with "\n". */
    public function text(): string
    {
        return implode("\n", array_map('implode', $this->lines));
    }

    /** Replace the text; the cursor goes to its end, ready to type on. */
    public function setText(string $text): void
    {
        $this->lines = array_map(function (string $line): array {
            return preg_split('//u', $line, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        }, explode("\n", str_replace("\r\n", "\n", $text)));
        $this->row = count($this->lines) - 1;
        $this->col = count($this->lines[$this->row]);
        $this->top = max(0, $this->row - $this->height + 1);
        $this->left = max(0, $this->col - $this->width + 1);
    }

    /** @return int[] [row, column] of the cursor, 0-based */
    public function cursor(): array
    {
        return [$this->row, $this->col];
    }

    /** @return bool true when the save key was pressed */
    public function handle(string $key): bool
    {
        if ($key === $this->saveKey) {
            return true;
        }
        $line = &$this->lines[$this->row];
        switch ($key) {
            case 'enter':
                $rest = array_splice($line, $this->col);
                array_splice($this->lines, ++$this->row, 0, [$rest]);
                $this->col = 0;
                break;
            case 'left':
                if ($this->col > 0) {
                    $this->col--;
                } elseif ($this->row > 0) {
                    $this->col = count($this->lines[--$this->row]);
                }
                break;
            case 'right':
                if ($this->col < count($line)) {
                    $this->col++;
                } elseif ($this->row < count($this->lines) - 1) {
                    $this->row++;
                    $this->col = 0;
                }
                break;
            case 'up':
                $this->moveRow(-1);
                break;
            case 'down':
                $this->moveRow(1);
                break;
            case 'pageup':
                $this->moveRow(-$this->height);
                break;
            case 'pagedown':
                $this->moveRow($this->height);
                break;
            case 'home':
            case 'ctrl-a':
                $this->col = 0;
                break;
            case 'end':
            case 'ctrl-e':
                $this->col = count($line);
                break;
            case 'backspace':
                if ($this->col > 0) {
                    array_splice($line, --$this->col, 1);
                } elseif ($this->row > 0) { // join with the line above
                    $this->col = count($this->lines[$this->row - 1]);
                    array_push($this->lines[$this->row - 1], ...$line);
                    array_splice($this->lines, $this->row--, 1);
                }
                break;
            case 'delete':
                if ($this->col < count($line)) {
                    array_splice($line, $this->col, 1);
                } elseif ($this->row < count($this->lines) - 1) { // join with the line below
                    array_push($line, ...$this->lines[$this->row + 1]);
                    array_splice($this->lines, $this->row + 1, 1);
                }
                break;
            case 'ctrl-k':
                array_splice($line, $this->col);
                break;
            default:
                $ch = $key === 'tab' ? null : Input::char($key);
                if ($ch !== null) {
                    array_splice($line, $this->col++, 0, [$ch]);
                }
        }
        unset($line);
        $this->top = max(min($this->top, $this->row), $this->row - $this->height + 1);
        $this->left = max(min($this->left, $this->col), $this->col - $this->width + 1);

        return false;
    }

    /** @return int[] [x, y, width, height] */
    public function area(): array
    {
        return [$this->x, $this->y, $this->width, $this->height];
    }

    public function draw(Canvas $c): void
    {
        $fg = $this->fieldFg($this->fg);
        $bg = $this->fieldBg($this->bg);
        $c->fill($this->x, $this->y, $this->width, $this->height, ' ', $fg, $bg);
        for ($r = 0; $r < $this->height && isset($this->lines[$this->top + $r]); $r++) {
            foreach (array_slice($this->lines[$this->top + $r], $this->left, $this->width) as $i => $ch) {
                $c->put($this->x + $i, $this->y + $r, $ch, $fg, $bg);
            }
        }
        if ($this->active) { // a blinking block, as in Prompt: the terminal cursor is hidden
            $under = $this->lines[$this->row][$this->col] ?? ' ';
            $c->put(
                $this->x + $this->col - $this->left,
                $this->y + $this->row - $this->top,
                $under,
                $fg,
                $bg,
                Ansi::REVERSE | Ansi::BLINK
            );
        }
    }

    private function moveRow(int $by): void
    {
        $this->row = max(0, min(count($this->lines) - 1, $this->row + $by));
        $this->col = min($this->col, count($this->lines[$this->row]));
    }
}
