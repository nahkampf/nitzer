<?php

declare(strict_types=1);

namespace Nitzer;

/**
 * A table, for line-oriented output or drawn on a Canvas.
 *
 *   $t = new Table([['Walter', 'Teacher'], ['Skyler', 'Accountant']], ['headers' => ['name', 'job']]);
 *   echo implode("\n", $t->lines(80)), "\n";          // plain text
 *   echo implode("\n", $t->lines(80, $ansi)), "\n";   // with the colors below
 *   $t->draw($canvas, 2, 4, 76);                       // on a Canvas, returns the lines it took
 *
 * Rows are lists, or associative arrays whose keys (in the order first seen) become the headers; the
 * 'headers' option wins over the keys. Missing cells are empty, null is empty, bools are true/false, arrays are
 * JSON, objects use __toString() or their class name. A "\n" in a cell makes a multi-line cell.
 * Options:
 *   headers    string[]
 *   style      single | double | ascii | none | open (rules and inner lines only, no frame: lines between
 *              columns, a rule under the headers and, with rowLines, between rows)
 *   align      left | right | center | justify, for all columns, or an array keyed by column index or header
 *   wrap       break-word (the default: wrap at spaces, cut a word longer than the column) | hyphenate
 *   padding    blank cells on each side of a cell's text (default 1)
 *   rowLines   a rule between rows (default false)
 *   columns    per column, keyed by index or header: width (fixed; the column wraps to it), align, wrap, fg, bg,
 *              headerFg, headerBg
 *   rowColors  a list of [fg, bg] pairs used in turn for the rows: [[null, null], [null, $blue]] stripes them
 *   and any color property below (fg, bg, borderFg, ...), the defaults for the whole table.
 *
 * A cell's color is its row's, else its column's, else the table's; each of fg and bg on its own.
 * When the table is wider than $maxWidth the widest columns without a fixed width shrink one cell at a time and
 * their cells wrap. Every color is a public property; null is the terminal default.
 *
 * ponytail: the shrinking is greedy and the minimum column is 1 cell, so a very narrow terminal gets ugly.
 */
final class Table
{
    // top, header rule, row rule, bottom: [left, fill, middle, right]; then the vertical line
    private const STYLES = [
        'single' => ['top' => ['┌', '─', '┬', '┐'], 'head' => ['╞', '═', '╪', '╡'], 'rule' => ['├', '─', '┼', '┤'],
            'bottom' => ['└', '─', '┴', '┘'], 'v' => '│'],
        'double' => ['top' => ['╔', '═', '╦', '╗'], 'head' => ['╠', '═', '╬', '╣'], 'rule' => ['╠', '═', '╬', '╣'],
            'bottom' => ['╚', '═', '╩', '╝'], 'v' => '║'],
        'ascii' => ['top' => ['+', '-', '+', '+'], 'head' => ['+', '=', '+', '+'], 'rule' => ['+', '-', '+', '+'],
            'bottom' => ['+', '-', '+', '+'], 'v' => '|'],
        'none' => ['head' => ['', '─', '', ''], 'v' => ''],
        'open' => ['head' => ['', '─', '┬', ''], 'rule' => ['', '─', '┼', ''], 'bottom' => ['', '─', '┴', ''],
            'v' => '│', 'hv' => ' '], // hv: between the headers
    ];

    /** @var Color|null cell text */
    public $fg;
    /** @var Color|null */
    public $bg;
    /** @var Color|null the frame and rules */
    public $borderFg;
    /** @var Color|null */
    public $borderBg;
    /** @var Color|null the header row's text */
    public $headerFg;
    /** @var Color|null */
    public $headerBg;
    /** @var int Ansi::BOLD etc. for the header row */
    public $headerAttrs = Ansi::BOLD;

    private $headers;
    private $rows = [];
    private $style;
    private $align;
    private $rowLines;
    private $wrap;
    private $padding;
    private $columns;
    private $rowColors;

    /**
     * @param array<int, mixed> $rows each one an array; anything else throws
     * @param array   $options headers, style, align, rowLines, plus any color property (fg, bg, borderFg, ...)
     */
    public function __construct(array $rows, array $options = [])
    {
        $colors = ['fg', 'bg', 'borderFg', 'borderBg', 'headerFg', 'headerBg', 'headerAttrs'];
        $known = ['headers', 'style', 'align', 'rowLines', 'wrap', 'padding', 'columns', 'rowColors'];
        if ($bad = array_diff(array_keys($options), array_merge($known, $colors))) {
            throw new \InvalidArgumentException('Unknown table option(s): ' . implode(', ', $bad));
        }
        $this->style = $options['style'] ?? 'single';
        if (!isset(self::STYLES[$this->style])) {
            throw new \InvalidArgumentException("Unknown table style '{$this->style}'");
        }
        $this->align = $options['align'] ?? 'left';
        $this->rowLines = (bool) ($options['rowLines'] ?? false);
        $this->wrap = $options['wrap'] ?? 'break-word';
        $this->padding = max(0, (int) ($options['padding'] ?? 1));
        $this->columns = $options['columns'] ?? [];
        $this->rowColors = array_values($options['rowColors'] ?? []);
        foreach ($colors as $name) {
            if (isset($options[$name])) {
                $this->$name = $options[$name];
            }
        }

        $headers = isset($options['headers']) ? array_values(array_map('strval', $options['headers'])) : null;
        $keyed = false;
        foreach ($rows as $row) {
            if (!is_array($row)) {
                throw new \InvalidArgumentException('Every table row must be an array');
            }
            if ($row !== [] && array_keys($row) !== range(0, count($row) - 1)) {
                $keyed = true;
            }
        }
        if ($keyed && $headers === null) {
            $headers = [];
            foreach ($rows as $row) {
                foreach (array_keys($row) as $k) {
                    if (!in_array((string) $k, $headers, true)) {
                        $headers[] = (string) $k;
                    }
                }
            }
        }
        $this->headers = $headers;
        foreach ($rows as $row) {
            $cells = [];
            if ($keyed && $headers !== null) {
                foreach ($headers as $h) {
                    $cells[] = self::cell($row[$h] ?? null);
                }
            } else {
                foreach ($row as $v) {
                    $cells[] = self::cell($v);
                }
            }
            $this->rows[] = $cells;
        }
    }

    /**
     * @param int       $maxWidth the table is shrunk to fit this many cells
     * @param Ansi|null $ansi     style the lines with the color properties; null = plain text
     * @return string[]
     */
    public function lines(int $maxWidth, ?Ansi $ansi = null): array
    {
        return array_map(function (array $segments) use ($ansi): string {
            return $this->paint($segments, $ansi);
        }, $this->build($maxWidth));
    }

    /**
     * Draw on a Canvas with the colors, top left at $x, $y, at most $maxWidth cells wide.
     *
     * @return int the number of lines drawn
     */
    public function draw(Canvas $c, int $x, int $y, int $maxWidth): int
    {
        $lines = $this->build($maxWidth);
        foreach ($lines as $row => $segments) {
            $at = $x;
            foreach ($segments as [$text, $fg, $bg, $attrs]) {
                $c->text($at, $y + $row, $text, $fg, $bg, $attrs);
                $at += Text::width($text);
            }
        }

        return count($lines);
    }

    /** @return array<int, array<int, array{0: string, 1: ?Color, 2: ?Color, 3: int}>> lines of segments */
    private function build(int $maxWidth): array
    {
        $n = count($this->headers ?? []);
        foreach ($this->rows as $row) {
            $n = max($n, count($row));
        }
        if ($n === 0) {
            return [];
        }
        $widths = array_fill(0, $n, 1);
        $fixed = [];
        foreach ($widths as $i => $w) {
            if (isset($this->column($i)['width'])) {
                $widths[$i] = $fixed[$i] = max(1, (int) $this->column($i)['width']);
            }
        }
        $measure = function (array $cells) use (&$widths, $fixed): void {
            foreach ($cells as $i => $cell) {
                foreach (explode("\n", $cell) as $l) {
                    $widths[$i] = $fixed[$i] ?? max($widths[$i], Text::width($l));
                }
            }
        };
        if ($this->headers !== null) {
            $measure($this->headers);
        }
        foreach ($this->rows as $row) {
            $measure($row);
        }
        $st = self::STYLES[$this->style];
        $outer = isset($st['top']);
        $pad = $this->padding;
        $overhead = $outer ? (2 * $pad + 1) * $n + 1 : (2 * $pad + Text::width($st['v'])) * ($n - 1);
        while (array_sum($widths) + $overhead > $maxWidth) {
            $free = array_diff_key($widths, $fixed);
            if ($free === [] || max($free) <= 1) {
                break;
            }
            $widths[array_search(max($free), $free, true)]--;
        }

        $out = [];
        if (isset($st['top'])) {
            $out[] = $this->rule($st['top'], $widths);
        }
        if ($this->headers !== null) {
            foreach ($this->cellLines($this->headers, $widths, $st['hv'] ?? $st['v'], null) as $l) {
                $out[] = $l;
            }
            $out[] = $this->rule($st['head'], $widths);
        }
        foreach ($this->rows as $r => $row) {
            if ($r > 0 && $this->rowLines && isset($st['rule'])) {
                $out[] = $this->rule($st['rule'], $widths);
            }
            foreach ($this->cellLines($row, $widths, $st['v'], $r) as $l) {
                $out[] = $l;
            }
        }
        if (isset($st['bottom'])) {
            $out[] = $this->rule($st['bottom'], $widths);
        }

        return $out;
    }

    private static function cell($v): string
    {
        if ($v === null) {
            return '';
        }
        if (is_bool($v)) {
            return $v ? 'true' : 'false';
        }
        if (is_array($v)) {
            return (string) json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        if (is_object($v)) {
            return method_exists($v, '__toString') ? (string) $v : get_class($v);
        }

        return (string) $v;
    }

    /** @param string[] $parts left, fill, middle, right */
    private function rule(array $parts, array $widths): array
    {
        $pad = $this->padding;
        $last = count($widths) - 1;
        if ($this->style === 'none') { // a rule under each header, with the gap between them left blank
            $pieces = array_map(function (int $w) use ($parts): string {
                return str_repeat($parts[1], $w);
            }, $widths);

            return [[implode(str_repeat(' ', 2 * $pad), $pieces), $this->borderFg, $this->borderBg, 0]];
        }
        $outer = $parts[0] !== '';
        $pieces = [];
        foreach ($widths as $i => $w) {
            $pieces[] = str_repeat($parts[1], $w + ($outer || $i > 0 ? $pad : 0) + ($outer || $i < $last ? $pad : 0));
        }

        return [[$parts[0] . implode($parts[2], $pieces) . $parts[3], $this->borderFg, $this->borderBg, 0]];
    }

    /**
     * One logical row as one or more lines of segments.
     *
     * @param int|null $row the row's index, null for the headers
     */
    private function cellLines(array $cells, array $widths, string $v, ?int $row): array
    {
        $columns = [];
        $height = 1;
        foreach ($widths as $i => $w) {
            $how = $this->alignOf($i);
            $hyphenate = ($this->column($i)['wrap'] ?? $this->wrap) === 'hyphenate';
            $columns[$i] = Text::wrap($cells[$i] ?? '', $w, $hyphenate, $how === 'justify' ? 'justify' : 'left');
            $height = max($height, count($columns[$i]));
        }
        $st = self::STYLES[$this->style];
        $outer = isset($st['top']);
        $pad = str_repeat(' ', $this->padding);
        $last = count($widths) - 1;
        $border = function (string $text): array {
            return [$text, $this->borderFg, $this->borderBg, 0];
        };
        $out = [];
        for ($line = 0; $line < $height; $line++) {
            $segments = [];
            foreach ($widths as $i => $w) {
                if ($i > 0 || $outer) {
                    $segments[] = $border($i === 0 ? $v . $pad : $pad . $v . $pad);
                }
                $how = $this->alignOf($i);
                $text = $this->align($columns[$i][$line] ?? '', $w, $how);
                if ($this->style === 'none' && $i === $last && ($how === 'left' || $how === 'justify')) {
                    $text = rtrim($text); // no trailing blanks on a borderless table
                }
                $segments[] = array_merge([$text], $this->colors($i, $row));
            }
            if ($outer) {
                $segments[] = $border($pad . $v);
            }
            $out[] = $segments;
        }

        return $out;
    }

    /** @return array{0: ?Color, 1: ?Color, 2: int} fg, bg and attrs of a cell; $row null for the headers */
    private function colors(int $column, ?int $row): array
    {
        $col = $this->column($column);
        if ($row === null) {
            return [$col['headerFg'] ?? $this->headerFg, $col['headerBg'] ?? $this->headerBg, $this->headerAttrs];
        }
        $stripe = $this->rowColors === [] ? [] : $this->rowColors[$row % count($this->rowColors)];

        return [$stripe[0] ?? $col['fg'] ?? $this->fg, $stripe[1] ?? $col['bg'] ?? $this->bg, 0];
    }

    /** A column's definition from the columns option, by index or header. */
    private function column(int $i): array
    {
        return $this->columns[$i] ?? $this->columns[$this->headers[$i] ?? ''] ?? [];
    }

    private function alignOf(int $column): string
    {
        $a = $this->column($column)['align'] ?? $this->align;
        if (is_array($a)) {
            $a = $a[$column] ?? $a[$this->headers[$column] ?? ''] ?? 'left';
        }
        if (!in_array($a, ['left', 'right', 'center', 'justify'], true)) {
            throw new \InvalidArgumentException("Unknown column alignment '$a'");
        }

        return $a;
    }

    private function align(string $text, int $width, string $how): string
    {
        $free = max(0, $width - Text::width($text));
        if ($how === 'right') {
            return str_repeat(' ', $free) . $text;
        }
        if ($how === 'center') {
            return str_repeat(' ', intdiv($free, 2)) . $text . str_repeat(' ', $free - intdiv($free, 2));
        }

        return $text . str_repeat(' ', $free);
    }

    /** @param array<int, array{0: string, 1: ?Color, 2: ?Color, 3: int}> $segments */
    private function paint(array $segments, ?Ansi $ansi): string
    {
        $line = '';
        foreach ($segments as [$text, $fg, $bg, $attrs]) {
            $plain = $ansi === null || $text === '' || ($fg === null && $bg === null && $attrs === 0);
            $line .= $plain ? $text : $ansi->wrap($text, $fg, $bg, $attrs);
        }

        return $line;
    }
}
