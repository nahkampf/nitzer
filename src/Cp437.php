<?php

declare(strict_types=1);

namespace Nitzer;

/**
 * Code page 437, the IBM PC character set that ANSI art and DOS-era BBS clients use. Nitzer works in UTF-8;
 * with Config charset 'cp437' Terminal::write() sends every character as its CP437 byte, and Art reads CP437
 * files through glyph().
 *
 * The 0x01-0x1F glyphs (☺ ♥ ► ▲ ...) are never sent as bytes, since a terminal takes those as control codes;
 * they, and characters CP437 doesn't have, go out as a close ASCII stand-in (► as >, … as .) or else as ?.
 * Accents written apart from their letter are joined to it where CP437 has the result (with ext-intl), and
 * dropped otherwise. Escape sequences are plain ASCII and pass through untouched.
 */
final class Cp437
{
    private const LOW = "\u{263A}\u{263B}\u{2665}\u{2666}\u{2663}\u{2660}\u{2022}\u{25D8}\u{25CB}\u{25D9}"
        . "\u{2642}\u{2640}\u{266A}\u{266B}\u{263C}\u{25BA}\u{25C4}\u{2195}\u{203C}\u{00B6}"
        . "\u{00A7}\u{25AC}\u{21A8}\u{2191}\u{2193}\u{2192}\u{2190}\u{221F}\u{2194}\u{25B2}"
        . "\u{25BC}"; // 0x01-0x1F
    private const HIGH = "\u{00C7}\u{00FC}\u{00E9}\u{00E2}\u{00E4}\u{00E0}\u{00E5}\u{00E7}\u{00EA}\u{00EB}\u{00E8}"
        . "\u{00EF}\u{00EE}\u{00EC}\u{00C4}\u{00C5}\u{00C9}\u{00E6}\u{00C6}\u{00F4}\u{00F6}\u{00F2}\u{00FB}\u{00F9}"
        . "\u{00FF}\u{00D6}\u{00DC}\u{00A2}\u{00A3}\u{00A5}\u{20A7}\u{0192}\u{00E1}\u{00ED}\u{00F3}\u{00FA}\u{00F1}"
        . "\u{00D1}\u{00AA}\u{00BA}\u{00BF}\u{2310}\u{00AC}\u{00BD}\u{00BC}\u{00A1}\u{00AB}\u{00BB}\u{2591}\u{2592}"
        . "\u{2593}\u{2502}\u{2524}\u{2561}\u{2562}\u{2556}\u{2555}\u{2563}\u{2551}\u{2557}\u{255D}\u{255C}\u{255B}"
        . "\u{2510}\u{2514}\u{2534}\u{252C}\u{251C}\u{2500}\u{253C}\u{255E}\u{255F}\u{255A}\u{2554}\u{2569}\u{2566}"
        . "\u{2560}\u{2550}\u{256C}\u{2567}\u{2568}\u{2564}\u{2565}\u{2559}\u{2558}\u{2552}\u{2553}\u{256B}\u{256A}"
        . "\u{2518}\u{250C}\u{2588}\u{2584}\u{258C}\u{2590}\u{2580}\u{03B1}\u{00DF}\u{0393}\u{03C0}\u{03A3}\u{03C3}"
        . "\u{00B5}\u{03C4}\u{03A6}\u{0398}\u{03A9}\u{03B4}\u{221E}\u{03C6}\u{03B5}\u{2229}\u{2261}\u{00B1}\u{2265}"
        . "\u{2264}\u{2320}\u{2321}\u{00F7}\u{2248}\u{00B0}\u{2219}\u{00B7}\u{221A}\u{207F}\u{00B2}\u{25A0}\u{00A0}";

    /** Characters CP437 lacks (or has only among the control codes), and the byte sent instead. */
    private const STAND_INS = [
        '►' => '>', '▶' => '>', '▸' => '>', '◄' => '<', '◀' => '<', '▲' => '^', '▴' => '^', '▼' => 'v',
        '▾' => 'v', '↑' => '^', '↓' => 'v', '→' => '>', '←' => '<', '↕' => '|', '↔' => '-', '•' => "\xF9",
        '●' => 'o', '○' => 'o', '◉' => 'o', '☐' => "\xFE", '☑' => 'X', '✓' => "\xFB", '✔' => "\xFB",
        '×' => 'x', '…' => '.', '–' => '-', '—' => '-', '‘' => "'", '’' => "'", '“' => '"', '”' => '"',
        '╭' => "\xDA", '╮' => "\xBF", '╰' => "\xC0", '╯' => "\xD9", '━' => "\xC4", '┃' => "\xB3",
        '☺' => ':', '☻' => ':', '♥' => '<', '♪' => 'd', '♫' => 'd', '⌂' => '^',
    ];

    /** @var string[]|null byte => UTF-8 character */
    private static $glyphs;
    /** @var array<string, string>|null UTF-8 character => byte */
    private static $bytes;

    /** The character a CP437 byte shows (0x00 as a space). */
    public static function glyph(int $byte): string
    {
        if (self::$glyphs === null) {
            $low = preg_split('//u', self::LOW, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $high = preg_split('//u', self::HIGH, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            self::$glyphs = [' '];
            for ($i = 1; $i < 32; $i++) {
                self::$glyphs[$i] = $low[$i - 1];
            }
            for ($i = 32; $i < 127; $i++) {
                self::$glyphs[$i] = chr($i);
            }
            self::$glyphs[127] = "\u{2302}";
            foreach ($high as $i => $g) {
                self::$glyphs[128 + $i] = $g;
            }
        }

        return self::$glyphs[$byte];
    }

    /** UTF-8 text as CP437 bytes: one byte per character, so a cell stays a cell. */
    public static function encode(string $utf8): string
    {
        if (self::$bytes === null) {
            self::$bytes = self::STAND_INS;
            for ($b = 128; $b < 256; $b++) {
                self::$bytes[self::glyph($b)] = chr($b);
            }
        }
        if (class_exists(\Normalizer::class) && preg_match('/[^\x00-\x7F]/', $utf8) === 1) {
            $utf8 = \Normalizer::normalize($utf8) ?: $utf8; // e + ◌́ becomes é, which CP437 has
        }
        $utf8 = (string) (preg_replace('/\p{M}+/u', '', $utf8) ?? $utf8); // other accents: the bare letter
        $out = preg_replace_callback('/[^\x00-\x7F]/u', function (array $m): string {
            if (isset(self::$bytes[$m[0]])) {
                return self::$bytes[$m[0]];
            }
            $base = class_exists(\Normalizer::class) // ą: the a without its accent
                ? preg_replace('/\p{M}+/u', '', (string) \Normalizer::normalize($m[0], \Normalizer::FORM_D)) : null;

            return $base !== null && strlen($base) === 1 ? $base : (self::$bytes[(string) $base] ?? '?');
        }, $utf8);

        return $out ?? (string) preg_replace('/[\x80-\xFF]/', '?', $utf8); // not UTF-8: no guessing
    }
}
