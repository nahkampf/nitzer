<?php

declare(strict_types=1);

namespace Nitzer\Widget;

use Nitzer\Canvas;
use Nitzer\Color;
use Nitzer\Input;
use Nitzer\Text;

/**
 * Centered dialog with a drop shadow and a row of buttons. handle() returns the chosen button index,
 * -1 on Esc, null otherwise. Left/right/tab move, Enter or space chooses, a button's first letter jumps and chooses.
 */
final class MessageBox
{
    /** @var string a Canvas::styles() name */
    public $style = 'double';
    /** @var Color|null text */
    public $fg;
    /** @var Color|null dialog background */
    public $bg;
    /** @var Color|null */
    public $borderFg;
    /** @var Color|null */
    public $titleFg;
    /** @var Color|null selected button */
    public $selFg;
    /** @var Color|null */
    public $selBg;
    /** @var bool */
    public $shadow = true;
    /** @var Color|null null = classic dark gray on black */
    public $shadowFg;
    /** @var Color|null */
    public $shadowBg;

    private $title;
    private $lines;
    private $buttons;
    private $selected = 0;
    private $innerWidth;

    /** @param string[] $buttons */
    public function __construct(string $title, string $message, array $buttons = ['OK'], int $maxWidth = 56)
    {
        if ($buttons === []) {
            throw new \InvalidArgumentException('A message box needs at least one button');
        }
        $this->fg = Color::ansi(Color::BLACK);
        $this->bg = Color::ansi(Color::LIGHT_GRAY);
        $this->borderFg = Color::ansi(Color::WHITE);
        $this->titleFg = Color::ansi(Color::BLUE);
        $this->selFg = Color::ansi(Color::WHITE);
        $this->selBg = Color::ansi(Color::GREEN);
        $this->title = $title;
        $this->buttons = array_values($buttons);
        $this->lines = Text::wrap($message, $maxWidth);
        $this->innerWidth = max(
            $this->rowWidth(),
            Text::width($title) + 2,
            max(array_map([Text::class, 'width'], $this->lines))
        );
    }

    /** @return int|null */
    public function handle(string $key): ?int
    {
        $n = count($this->buttons);
        switch ($key) {
            case 'left':
            case 'shift-tab':
                $this->selected = ($this->selected + $n - 1) % $n;
                break;
            case 'right':
            case 'tab':
                $this->selected = ($this->selected + 1) % $n;
                break;
            case 'enter':
            case 'space':
                return $this->selected;
            case 'esc':
                return -1;
            default:
                $ch = Input::char($key);
                foreach ($this->buttons as $i => $label) {
                    if ($ch !== null && strtolower(Text::chars($label)[0]) === strtolower($ch)) {
                        return $i;
                    }
                }
        }

        return null;
    }

    public function draw(Canvas $c): void
    {
        $w = $this->innerWidth + 4;
        $h = count($this->lines) + 5;
        $x = intdiv($c->width() - $w, 2);
        $y = intdiv($c->height() - $h, 2);
        if ($this->shadow) {
            $c->shadow($x + 2, $y + 1, $w, $h, $this->shadowFg, $this->shadowBg);
        }
        $c->fill($x, $y, $w, $h, ' ', $this->fg, $this->bg);
        $c->box($x, $y, $w, $h, $this->style, $this->borderFg, $this->bg);
        $tx = $x + intdiv($w - Text::width($this->title) - 2, 2);
        $c->text($tx, $y, ' ' . $this->title . ' ', $this->titleFg, $this->bg);
        foreach ($this->lines as $i => $line) {
            $c->text($x + 2, $y + 2 + $i, $line, $this->fg, $this->bg);
        }
        $bx = $x + intdiv($w - $this->rowWidth(), 2);
        foreach ($this->buttons as $i => $label) {
            $on = $i === $this->selected;
            $c->text(
                $bx,
                $y + $h - 2,
                '[ ' . $label . ' ]',
                $on ? $this->selFg : $this->fg,
                $on ? $this->selBg : $this->bg
            );
            $bx += Text::width($label) + 5;
        }
    }

    private function rowWidth(): int
    {
        return array_sum(array_map(function (string $b): int {
            return Text::width($b) + 4;
        }, $this->buttons)) + count($this->buttons) - 1;
    }
}
