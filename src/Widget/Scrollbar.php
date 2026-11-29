<?php

declare(strict_types=1);

namespace Nitzer\Widget;

use Nitzer\Canvas;
use Nitzer\Color;

/**
 * A vertical scrollbar: a track with a thumb whose size and place show which part of a list is in view.
 * Menu, Pager, Tree, Dropdown and FilePicker draw one in their last column when given one:
 *
 *   $menu->scrollbar = new Scrollbar();                   // ░ track, █ thumb
 *   $menu->scrollbar = new Scrollbar(...Scrollbar::ASCII); // | track, # thumb
 *   $menu->scrollbar->thumbFg = Color::ansi(Color::YELLOW);
 *
 * Every argument is a public property. With nothing to scroll the track is drawn without a thumb.
 */
final class Scrollbar
{
    /** [trackChar, thumbChar] */
    public const UTF8 = ['░', '█'];
    public const ASCII = ['|', '#'];

    /** @var string */
    public $trackChar;
    /** @var string */
    public $thumbChar;
    /** @var Color|null */
    public $trackFg;
    /** @var Color|null */
    public $trackBg;
    /** @var Color|null */
    public $thumbFg;
    /** @var Color|null */
    public $thumbBg;

    public function __construct(
        string $trackChar = '░',
        string $thumbChar = '█',
        ?Color $trackFg = null,
        ?Color $thumbFg = null,
        ?Color $trackBg = null,
        ?Color $thumbBg = null
    ) {
        $this->trackChar = $trackChar;
        $this->thumbChar = $thumbChar;
        $this->trackFg = $trackFg ?? Color::ansi(Color::DARK_GRAY);
        $this->thumbFg = $thumbFg ?? Color::ansi(Color::LIGHT_GRAY);
        $this->trackBg = $trackBg;
        $this->thumbBg = $thumbBg;
    }

    /**
     * The top row to scroll to for a click or drag on the bar: the thumb's middle goes to $row (0 = the bar's top).
     */
    public static function top(int $row, int $height, int $total): int
    {
        if ($total <= $height || $height < 1) {
            return 0;
        }
        $size = max(1, (int) round($height * $height / $total));
        $at = ($row - ($size - 1) / 2) / max(1, $height - $size);

        return (int) round(max(0, min(1, $at)) * ($total - $height));
    }

    /**
     * @param int $height rows the bar takes (= the rows in view)
     * @param int $total  rows there are
     * @param int $top    the first row in view
     */
    public function draw(Canvas $c, int $x, int $y, int $height, int $total, int $top): void
    {
        $c->fill($x, $y, 1, $height, $this->trackChar, $this->trackFg, $this->trackBg);
        if ($total <= $height || $height < 1) {
            return;
        }
        $size = max(1, (int) round($height * $height / $total));
        $at = (int) round(max(0, min(1, $top / ($total - $height))) * ($height - $size));
        $c->fill($x, $y + $at, 1, $size, $this->thumbChar, $this->thumbFg, $this->thumbBg);
    }
}
