<?php

declare(strict_types=1);

namespace Nitzer\Effect;

use Nitzer\Ansi;
use Nitzer\Canvas;
use Nitzer\Color;
use Nitzer\Text;

/**
 * Text that appears at modem speed. Feed it time with advance(), draw it every frame.
 * "\n" starts a new line; nothing is wrapped (that's the caller's text to lay out).
 */
final class Typewriter
{
    /** Show a cursor after the last visible character (a blinking block, or the shiny one). */
    public $cursor = true;

    private $chars;
    private $cps;
    private $elapsed = 0.0;
    /** @var array<int, Color|null>|null */
    private $shiny;
    private $shinyWidth = 1;

    public function __construct(string $text, float $charsPerSecond)
    {
        $this->chars = Text::chars($text);
        $this->cps = max(0.1, $charsPerSecond);
    }

    /** 8N1 serial: 10 bits per character, so 300 baud = 30 chars/second, 2400 baud = 240. */
    public static function baud(string $text, int $baud = 2400): self
    {
        return new self($text, $baud / 10);
    }

    /**
     * Shiny cursor: a full block (█) in $colors[0] at the typing position. When it steps on, the character it
     * leaves behind is drawn in $colors[1] for one step, then $colors[2], and so on down the chain, before
     * settling to the normal color. Any number of colors; a null entry means the default color.
     * The trail keeps fading after the text has ended. Pass [] to turn it off.
     *
     * $width (1 to 3) is how many characters each trail color covers: at 2, two characters are in color 1,
     * two in color 2, and so on. The cursor block itself is always one character and moves one per step.
     *
     * @param array<int, Color|null> $colors zero-indexed: 0 = cursor, 1.. = trail
     */
    public function shinyCursor(array $colors, int $width = 1): self
    {
        if ($width < 1 || $width > 3) {
            throw new \InvalidArgumentException('The shiny cursor width must be 1 to 3');
        }
        $this->shiny = $colors === [] ? null : array_values($colors);
        $this->shinyWidth = $width;

        return $this;
    }

    public function advance(float $dt): void
    {
        $this->elapsed += max(0.0, $dt);
    }

    /** Jump to the end, trail included. */
    public function skip(): void
    {
        $this->elapsed = (count($this->chars) + count($this->shiny ?? []) * $this->shinyWidth) / $this->cps;
    }

    /** All the text is visible (a shiny trail may still be fading: keep drawing). */
    public function done(): bool
    {
        return $this->shown() >= count($this->chars);
    }

    public function draw(Canvas $c, int $x, int $y, ?Color $fg = null, ?Color $bg = null, int $attrs = 0): void
    {
        $step = $this->step();
        $trail = $this->shiny === null ? 0 : count($this->shiny) - 1;
        $col = $row = 0;
        foreach (array_slice($this->chars, 0, $this->shown()) as $i => $ch) {
            if ($ch === "\n") {
                $row++;
                $col = 0;
                continue;
            }
            $k = $step - $i; // how many steps ago the cursor left this character
            $j = intdiv($k - 1, $this->shinyWidth) + 1; // which chain color: shinyWidth characters per color
            $color = $this->shiny !== null && $k >= 1 && $j <= $trail ? $this->shiny[$j] : $fg;
            $c->text($x + $col, $y + $row, $ch, $color, $bg, $attrs); // two cells for a wide one
            $col += Text::cells($ch);
        }
        if ($this->cursor && $this->shiny !== null) {
            $c->put($x + $col, $y + $row, '█', $this->shiny[0], $bg);
        } elseif ($this->cursor) {
            $c->put($x + $col, $y + $row, ' ', $fg, $bg, Ansi::REVERSE | Ansi::BLINK);
        }
    }

    /** Steps taken so far; keeps counting past the end so a trail can finish. */
    private function step(): int
    {
        return (int) floor($this->elapsed * $this->cps);
    }

    private function shown(): int
    {
        return min(count($this->chars), $this->step());
    }
}
