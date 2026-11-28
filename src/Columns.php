<?php

declare(strict_types=1);

namespace Nitzer;

/**
 * Lays a list of strings out in columns the way ls does: filling down each column, then across.
 *
 *   echo implode("\n", Columns::lines(['a', 'b', 'c', 'd', 'e'], 20)), "\n";   // 2 gap cells between columns
 *
 * Without a count it uses as many columns as fit in $width; with one it uses up to that many (fewer when the
 * items run out first). An item wider than $width gets a column to itself and is not cut.
 *
 * Given rows (a list of arrays) instead, each row stays a line and the cells line up in columns as wide as their
 * widest cell:  Columns::lines([['Gary', 'Mary'], [1.2, 4.3]], 80)  gives 'Gary  Mary' and '1.2   4.3'.
 * ponytail: rows are never wrapped or cut to $width; a table (Table) does that.
 */
final class Columns
{
    /**
     * @param array    $items
     * @param int      $width  the most cells a line may take
     * @param int|null $count  columns, or null to fit as many as possible
     * @param int      $gap    blank cells between columns
     * @return string[]
     */
    public static function lines(array $items, int $width, ?int $count = null, int $gap = 2): array
    {
        $items = array_map(function ($item) {
            return is_array($item) ? array_map('strval', array_values($item)) : (string) $item;
        }, array_values($items));
        $n = count($items);
        if ($n === 0) {
            return [];
        }
        $gap = max(0, $gap);
        if (is_array($items[0])) {
            return self::rows($items, $gap);
        }
        $widths = array_map([Text::class, 'width'], $items);
        if ($count !== null) {
            return self::layout($items, $widths, max(1, min($count, $n)), $gap)[0];
        }
        $c = max(1, min($n, intdiv($width + $gap, max(1, min($widths) + $gap))));
        $layout = self::layout($items, $widths, $c, $gap);
        while ($c > 1 && $layout[1] > $width) {
            $layout = self::layout($items, $widths, --$c, $gap);
        }

        return $layout[0];
    }

    /**
     * @param string[][] $rows
     * @return string[]
     */
    private static function rows(array $rows, int $gap): array
    {
        $widths = [];
        foreach ($rows as $row) {
            foreach ($row as $i => $cell) {
                $widths[$i] = max($widths[$i] ?? 0, Text::width($cell));
            }
        }

        return array_map(function (array $row) use ($widths, $gap): string {
            $line = '';
            foreach ($row as $i => $cell) {
                $line .= Text::pad($cell, $widths[$i] + $gap);
            }

            return rtrim($line);
        }, $rows);
    }

    /** @return array{0: string[], 1: int} the lines and the widest line */
    private static function layout(array $items, array $widths, int $columns, int $gap): array
    {
        $n = count($items);
        $rows = (int) ceil($n / $columns);
        $used = (int) ceil($n / $rows);
        $colWidth = [];
        for ($j = 0; $j < $used; $j++) {
            $colWidth[$j] = max(array_slice($widths, $j * $rows, $rows));
        }
        $lines = [];
        $widest = 0;
        for ($r = 0; $r < $rows; $r++) {
            $line = '';
            for ($j = 0; $j < $used; $j++) {
                $i = $r + $j * $rows;
                if ($i >= $n) {
                    continue;
                }
                $line .= Text::pad($items[$i], $colWidth[$j] + $gap);
            }
            $line = rtrim($line);
            $widest = max($widest, Text::width($line));
            $lines[] = $line;
        }

        return [$lines, $widest];
    }
}
