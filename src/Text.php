<?php

declare(strict_types=1);

namespace Nitzer;

/**
 * UTF-8 string helpers without ext-mbstring.
 * ponytail: every character counts as one cell; wide (CJK) and combining characters will misalign.
 */
final class Text
{
    /** @return string[] */
    public static function chars(string $s): array
    {
        $parts = preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY);

        return $parts === false ? [] : $parts;
    }

    public static function width(string $s): int
    {
        return count(self::chars($s));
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
                        $chars = self::chars($word);
                        $lines[] = implode('', array_slice($chars, 0, $cut)) . ($cut < $width ? '-' : '');
                        $word = implode('', array_slice($chars, $cut));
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
