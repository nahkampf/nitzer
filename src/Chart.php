<?php

declare(strict_types=1);

namespace Nitzer;

/**
 * Small charts made of block characters, as strings: put them on a Canvas with text(), or print them with
 * Console::out(). UTF-8 only: CP437 has no eighth blocks, so on a CP437 client they come out as '?'.
 *
 *   Chart::spark([3, 7, 2, 9, 4]);                        // '▂▆▁█▃': one character a value, lowest to highest
 *   Chart::bar(42, 100, 20);                              // '████████▍': 42% of 20 cells, in eighths
 *   Chart::bars(['Mon' => 12, 'Tue' => 30], 20);          // ['Mon █████▎        12', 'Tue █████████████ 30']
 *   Chart::columns([3, 7, 2, 9], 4, 1);                   // 4 rows, top first: a column chart
 *
 * The scale runs from 0 (spark(): from the lowest value) to the highest value, or to the $max given.
 * ponytail: negative values count as 0; a chart around zero would need a baseline.
 */
final class Chart
{
    /** 0 to 8 eighths of a cell, filled from the bottom. */
    private const UP = [' ', '▁', '▂', '▃', '▄', '▅', '▆', '▇', '█'];
    /** 0 to 8 eighths of a cell, filled from the left. */
    private const RIGHT = ['', '▏', '▎', '▍', '▌', '▋', '▊', '▉', '█'];

    /**
     * A sparkline: one character a value, ▁ for $min (default the lowest value) to █ for $max (the highest).
     *
     * @param array<int|float> $values
     */
    public static function spark(array $values, ?float $min = null, ?float $max = null): string
    {
        if ($values === []) {
            return '';
        }
        $min = $min ?? (float) min($values);
        $max = $max ?? (float) max($values);
        $out = '';
        foreach ($values as $v) {
            $f = $max > $min ? ($v - $min) / ($max - $min) : 0.5; // all the same: a flat line halfway
            $out .= self::UP[1 + (int) round(max(0, min(1, $f)) * 7)];
        }

        return $out;
    }

    /** A horizontal bar for $value out of $max, $width cells at full length, to an eighth of a cell. */
    public static function bar(float $value, float $max, int $width): string
    {
        $eighths = $max > 0 ? (int) round(max(0, min(1, $value / $max)) * $width * 8) : 0;

        return str_repeat('█', intdiv($eighths, 8)) . self::RIGHT[$eighths % 8];
    }

    /**
     * A labelled bar chart, a line a bar: the label, the bar and the value, $width cells in all.
     *
     * @param array<string, int|float> $data label => value
     * @return string[]
     */
    public static function bars(array $data, int $width, ?float $max = null): array
    {
        if ($data === []) {
            return [];
        }
        $labels = array_map('strval', array_keys($data));
        $numbers = array_map('strval', array_values($data));
        $lw = max(array_map([Text::class, 'width'], $labels));
        $nw = max(array_map('strlen', $numbers));
        $room = max(1, $width - $lw - $nw - 2);
        $max = $max ?? (float) max($data);
        $lines = [];
        foreach (array_values($data) as $i => $v) {
            $lines[] = Text::pad($labels[$i], $lw) . ' ' . Text::pad(self::bar((float) $v, $max, $room), $room)
                . ' ' . str_pad($numbers[$i], $nw, ' ', STR_PAD_LEFT);
        }

        return $lines;
    }

    /**
     * A column chart $height rows high, top row first: one column a value, $gap spaces between them.
     *
     * @param array<int|float> $values
     * @return string[]
     */
    public static function columns(array $values, int $height, int $gap = 0, ?float $max = null): array
    {
        $height = max(1, $height);
        $max = $max ?? ($values === [] ? 0.0 : (float) max($values));
        $eighths = array_map(function ($v) use ($max, $height): int {
            return $max > 0 ? (int) round(max(0, min(1, $v / $max)) * $height * 8) : 0;
        }, array_values($values));
        $lines = [];
        for ($row = $height - 1; $row >= 0; $row--) { // the top row first
            $cells = array_map(function (int $e) use ($row): string {
                return self::UP[max(0, min(8, $e - $row * 8))];
            }, $eighths);
            $lines[] = implode(str_repeat(' ', max(0, $gap)), $cells);
        }

        return $lines;
    }
}
