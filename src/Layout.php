<?php

declare(strict_types=1);

namespace Nitzer;

/**
 * Split a rectangle [x, y, width, height] into rows or columns, for placing widgets with move():
 *
 *   [$top, $body, $status] = Layout::rows([0, 0, $c->width(), $c->height()], [3, '*', 1]);
 *   [$left, $right]        = Layout::cols($body, ['30%', '*'], 1);   // a 1-cell gap between them
 *   $menu->move(...Layout::inset($left));                             // inside a box drawn on $left
 *
 * Sizes: an int is that many cells, 'N%' a share of the whole (gaps left out), '*' an equal share of what the
 * others leave ('2*' twice as much). The parts always add up to the whole: what doesn't divide evenly goes to
 * the first stars, and when there isn't room the last parts get less, down to 0. Run it again when the tick
 * gets $resized, and move() the widgets to the new rectangles.
 */
final class Layout
{
    /**
     * @param int[]                   $rect [x, y, width, height]
     * @param array<int, int|string> $sizes
     * @return int[][] a rectangle per size, top to bottom
     */
    public static function rows(array $rect, array $sizes, int $gap = 0): array
    {
        [$x, $y, $w, $h] = $rect;

        return array_map(function (array $part) use ($x, $y, $w): array {
            return [$x, $y + $part[0], $w, $part[1]];
        }, self::split($h, $sizes, $gap));
    }

    /**
     * @param int[]                   $rect [x, y, width, height]
     * @param array<int, int|string> $sizes
     * @return int[][] a rectangle per size, left to right
     */
    public static function cols(array $rect, array $sizes, int $gap = 0): array
    {
        [$x, $y, $w, $h] = $rect;

        return array_map(function (array $part) use ($x, $y, $h): array {
            return [$x + $part[0], $y, $part[1], $h];
        }, self::split($w, $sizes, $gap));
    }

    /**
     * The rectangle $by cells smaller on every side: the inside of a box drawn on it.
     *
     * @param int[] $rect
     * @return int[]
     */
    public static function inset(array $rect, int $by = 1): array
    {
        [$x, $y, $w, $h] = $rect;

        return [$x + $by, $y + $by, max(0, $w - 2 * $by), max(0, $h - 2 * $by)];
    }

    /**
     * @param array<int, int|string> $sizes
     * @return int[][] [offset, length] per size
     */
    private static function split(int $total, array $sizes, int $gap): array
    {
        $sizes = array_values($sizes);
        $free = max(0, $total - $gap * max(0, count($sizes) - 1));
        $lens = [];
        $weights = [];
        foreach ($sizes as $i => $size) {
            if (is_int($size) && $size >= 0) {
                $lens[$i] = $size;
            } elseif (is_string($size) && preg_match('/^(\d+(?:\.\d+)?)%$/', $size, $m) === 1) {
                $lens[$i] = (int) floor($free * (float) $m[1] / 100);
            } elseif (is_string($size) && preg_match('/^(\d*)\*$/', $size, $m) === 1) {
                $weights[$i] = $m[1] === '' ? 1 : (int) $m[1];
                $lens[$i] = 0;
            } else {
                throw new \InvalidArgumentException('A size is cells (int), \'N%\', \'*\' or \'N*\', not '
                    . var_export($size, true));
            }
        }
        $left = max(0, $free - array_sum($lens));
        $stars = array_sum($weights);
        foreach ($weights as $i => $weight) {
            $lens[$i] = $stars > 0 ? intdiv($left * $weight, $stars) : 0;
        }
        $rest = $left - array_sum(array_intersect_key($lens, $weights));
        foreach (array_keys($weights) as $i) { // what didn't divide evenly: a cell each to the first stars
            if ($rest-- <= 0) {
                break;
            }
            $lens[$i]++;
        }
        $parts = [];
        $at = 0;
        $used = 0;
        foreach (array_keys($sizes) as $i) {
            $len = max(0, min($lens[$i], $free - $used));
            $parts[] = [$at, $len];
            $at += $len + $gap;
            $used += $len;
        }

        return $parts;
    }
}
