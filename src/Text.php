<?php

declare(strict_types=1);

namespace Nitzer;

/**
 * UTF-8 string helpers without ext-mbstring.
 *
 * A "character" here is what takes a place on screen (a grapheme cluster): a letter with its accents, an emoji
 * with its modifiers, a flag. Most take one cell; CJK and emoji take two (cells()), and Canvas gives them two.
 * ponytail: the wide ranges are the main CJK, Hangul, fullwidth and emoji blocks, not the full Unicode tables;
 * ambiguous-width characters (some symbols in East Asian fonts) count as one.
 */
final class Text
{
    /** Code point ranges two cells wide. */
    private const WIDE = [
        [0x1100, 0x115F], [0x231A, 0x231B], [0x2329, 0x232A], [0x23E9, 0x23EC], [0x23F0, 0x23F0],
        [0x23F3, 0x23F3], [0x25FD, 0x25FE], [0x2614, 0x2615], [0x2648, 0x2653], [0x267F, 0x267F],
        [0x2693, 0x2693], [0x26A1, 0x26A1], [0x26AA, 0x26AB], [0x26BD, 0x26BE], [0x26C4, 0x26C5],
        [0x26CE, 0x26CE], [0x26D4, 0x26D4], [0x26EA, 0x26EA], [0x26F2, 0x26F3], [0x26F5, 0x26F5],
        [0x26FA, 0x26FA], [0x26FD, 0x26FD], [0x2705, 0x2705], [0x270A, 0x270B], [0x2728, 0x2728],
        [0x274C, 0x274C], [0x274E, 0x274E], [0x2753, 0x2755], [0x2757, 0x2757], [0x2795, 0x2797],
        [0x27B0, 0x27B0], [0x27BF, 0x27BF], [0x2B1B, 0x2B1C], [0x2B50, 0x2B50], [0x2B55, 0x2B55],
        [0x2E80, 0x303E], [0x3041, 0x33FF], [0x3400, 0x4DBF], [0x4E00, 0x9FFF], [0xA000, 0xA4CF],
        [0xA960, 0xA97F], [0xAC00, 0xD7A3], [0xF900, 0xFAFF], [0xFE10, 0xFE19], [0xFE30, 0xFE6F],
        [0xFF00, 0xFF60], [0xFFE0, 0xFFE6], [0x16FE0, 0x18AFF], [0x1B000, 0x1B2FF], [0x1F004, 0x1F004],
        [0x1F0CF, 0x1F0CF], [0x1F18E, 0x1F18E], [0x1F191, 0x1F19A], [0x1F200, 0x1F2FF], [0x1F300, 0x1F64F],
        [0x1F680, 0x1F6FF], [0x1F7E0, 0x1F7EB], [0x1F90C, 0x1F9FF], [0x1FA70, 0x1FAFF], [0x20000, 0x3FFFD],
    ];

    /** @var int[] cells by character, for the ones seen */
    private static $cells = [];

    /** @return string[] the characters (grapheme clusters: accents stay with their letter) */
    public static function chars(string $s): array
    {
        if (preg_match('/^[\x20-\x7E]*$/', $s) === 1) { // plain ASCII: the quick way
            return $s === '' ? [] : str_split($s);
        }

        return preg_match_all('/\X/u', $s, $m) === false ? [] : $m[0];
    }

    /** Cells a string takes on screen. */
    public static function width(string $s): int
    {
        if (preg_match('/^[\x20-\x7E]*$/', $s) === 1) {
            return strlen($s);
        }
        $w = 0;
        foreach (self::chars($s) as $ch) {
            $w += self::cells($ch);
        }

        return $w;
    }

    /** Cells one character (from chars()) takes: 2 for CJK and emoji, else 1. */
    public static function cells(string $ch): int
    {
        if (isset(self::$cells[$ch])) {
            return self::$cells[$ch];
        }
        $wide = false;
        if (strlen($ch) >= 3) {
            if (strpos($ch, "\u{FE0F}") !== false || preg_match('/^[\x{1F1E6}-\x{1F1FF}]{2}/u', $ch) === 1) {
                $wide = true; // emoji presentation asked for, or a flag
            } else {
                $cp = self::codePoint($ch);
                foreach (self::WIDE as [$from, $to]) {
                    if ($cp >= $from && $cp <= $to) {
                        $wide = true;
                        break;
                    }
                }
            }
        }
        if (count(self::$cells) > 4096) {
            self::$cells = []; // a bound, not an LRU
        }

        return self::$cells[$ch] = $wide ? 2 : 1;
    }

    /** At most $width cells of $s: whole characters, so a wide one that doesn't fit is left out. */
    public static function cut(string $s, int $width): string
    {
        if (preg_match('/^[\x20-\x7E]*$/', $s) === 1) {
            return substr($s, 0, max(0, $width));
        }
        $out = '';
        foreach (self::chars($s) as $ch) {
            $width -= self::cells($ch);
            if ($width < 0) {
                break;
            }
            $out .= $ch;
        }

        return $out;
    }

    /** The last $width cells of $s, whole characters: for the end of a long path or of text being typed. */
    public static function tail(string $s, int $width): string
    {
        $out = '';
        foreach (array_reverse(self::chars($s)) as $ch) {
            $width -= self::cells($ch);
            if ($width < 0) {
                break;
            }
            $out = $ch . $out;
        }

        return $out;
    }

    /** The first code point of a UTF-8 string. */
    private static function codePoint(string $ch): int
    {
        $b = ord($ch[0]);
        if ($b < 0x80) {
            return $b;
        }
        $n = $b >= 0xF0 ? 3 : ($b >= 0xE0 ? 2 : 1);
        $cp = $b & (0x3F >> $n);
        for ($i = 1; $i <= $n && $i < strlen($ch); $i++) {
            $cp = ($cp << 6) | (ord($ch[$i]) & 0x3F);
        }

        return $cp;
    }

    public static function pad(string $s, int $width): string
    {
        return $s . str_repeat(' ', max(0, $width - self::width($s)));
    }

    /**
     * Word-wrap to $width cells. "\n" starts a new paragraph; overlong words are split.
     *
     * $hyphenate breaks long words at existing hyphens or at likely syllable boundaries (adding a "-") instead of
     * moving the whole word to the next line. $align is left, right, center or justify: right pads on the left,
     * center indents by half the free space, justify spreads the spaces so every line but the last of a paragraph
     * (and any single-word line) is exactly $width cells wide.
     *
     * ponytail: the hyphenation is a vowel/consonant heuristic with no dictionary, tuned for Latin letters.
     *
     * @return string[]
     */
    public static function wrap(string $s, int $width, bool $hyphenate = false, string $align = 'left'): array
    {
        if (!in_array($align, ['left', 'right', 'center', 'justify'], true)) {
            throw new \InvalidArgumentException("Unknown alignment '$align'");
        }
        $width = max(1, $width);
        $lines = [];
        $ends = []; // indexes of the last line of each paragraph
        foreach (explode("\n", $s) as $para) {
            $line = '';
            foreach (explode(' ', $para) as $word) {
                while (true) {
                    $room = $line === '' ? $width : $width - self::width($line) - 1;
                    if (self::width($word) <= $room) {
                        $line = $line === '' ? $word : $line . ' ' . $word;
                        break;
                    }
                    $split = $hyphenate ? self::hyphenate($word, $room) : null;
                    if ($split !== null) {
                        $lines[] = $line === '' ? $split[0] : $line . ' ' . $split[0];
                        $line = '';
                        $word = $split[1];
                    } elseif ($line !== '') {
                        $lines[] = $line;
                        $line = '';
                    } else { // alone on a line and still too long: cut it
                        $cut = $hyphenate && $width > 1 ? $width - 1 : $width;
                        $head = self::cut($word, $cut);
                        $head = $head !== '' ? $head : self::chars($word)[0]; // a wide one in a 1-cell width
                        $lines[] = $head . ($cut < $width ? '-' : '');
                        $word = (string) substr($word, strlen($head));
                    }
                }
            }
            $lines[] = $line;
            $ends[count($lines) - 1] = true;
        }

        return $align === 'left' ? $lines : self::align($lines, $ends, $width, $align);
    }

    /**
     * Where a word can break so the first part (hyphen included) fits in $room cells.
     *
     * @return string[]|null [head, tail], or null when there is no acceptable break
     */
    private static function hyphenate(string $word, int $room): ?array
    {
        $chars = self::chars($word);
        $n = count($chars);
        if ($n < 4 || $room < 3 || preg_match('/[0-9\/@]/', $word)) {
            return null;
        }
        $vowel = function (string $c): bool {
            return preg_match('/^[aeiouyåäöøæœüéèêëáàâíìîïóòôõúùû]$/iu', $c) === 1;
        };
        // true = vowel, false = consonant, null = not a letter (or past the word)
        $letter = function (int $i) use ($chars, $vowel): ?bool {
            return isset($chars[$i]) && preg_match('/^\pL$/u', $chars[$i]) ? $vowel($chars[$i]) : null;
        };
        for ($p = min($n - 2, $room); $p >= 2; $p--) {
            $natural = $chars[$p - 1] === '-';                 // already hyphenated: no hyphen to add
            if (!$natural && $p + 1 > $room) {
                continue;
            }
            // V|CV (di-na) or VC|CV (ex-tra, nor-mal)
            $ok = ($letter($p - 1) === true && $letter($p) === false && $letter($p + 1) === true)
                || ($letter($p - 2) === true && $letter($p - 1) === false && $letter($p) === false
                    && $letter($p + 1) === true);
            if ($natural || $ok) {
                return [implode('', array_slice($chars, 0, $p)) . ($natural ? '' : '-'),
                    implode('', array_slice($chars, $p))];
            }
        }

        return null;
    }

    /**
     * @param string[]   $lines
     * @param array<int, bool> $ends
     * @return string[]
     */
    private static function align(array $lines, array $ends, int $width, string $align): array
    {
        foreach ($lines as $i => $line) {
            $free = $width - self::width($line);
            if ($align === 'right') {
                $lines[$i] = str_repeat(' ', max(0, $free)) . $line;
            } elseif ($align === 'center') {
                $lines[$i] = str_repeat(' ', max(0, intdiv($free, 2))) . $line;
            } elseif (!isset($ends[$i])) { // justify
                $words = preg_split('/ +/', trim($line), -1, PREG_SPLIT_NO_EMPTY);
                if (count($words) < 2) {
                    continue;
                }
                $gaps = count($words) - 1;
                $spaces = $width - array_sum(array_map([self::class, 'width'], $words));
                $out = '';
                foreach ($words as $k => $word) {
                    $out .= $word;
                    if ($k < $gaps) {
                        $out .= str_repeat(' ', intdiv($spaces, $gaps) + ($k < $spaces % $gaps ? 1 : 0));
                    }
                }
                $lines[$i] = $out;
            }
        }

        return $lines;
    }
}
