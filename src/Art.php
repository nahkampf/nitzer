<?php

declare(strict_types=1);

namespace Nitzer;

/**
 * An ANSI art file (.ANS) or any other text, parsed from its raw bytes (CP437, or UTF-8 when it is) into a Canvas.
 *
 *   $art = Art::load('logo.ans');
 *   $art->canvas();          // Canvas of width x rows, ready to copy onto a Screen (or into a Widget\Pager)
 *   $art->sauce();           // title, author, group, date, width, ice (bool); null without a SAUCE record
 *   echo $art->toAnsi(new Ansi($config));   // line-oriented output
 *
 * Understood: the glyphs of CP437 (0x01-0x1F draw as symbols, except the controls below), CR, LF (= newline),
 * tab, backspace, and the CSI sequences art is made of: m (colors, bold, blink, reverse), H f A B C D J K s u.
 * Any other sequence is skipped whole. Text wraps at the width the way a terminal does (the wrap is deferred, so a
 * line of exactly 80 characters followed by CR LF is one line). A SAUCE record sets the width and the iCE flag; ESC
 * [5m blinks, or with iCE gives a bright background. The file ends at the first 0x1A.
 *
 * ponytail: not supported: PabloDraw truecolor, XBin, ANSI music, 8px fonts / 9px letter spacing.
 */
final class Art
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

    private const SAUCE_FORMAT = 'a5id/a2ver/a35title/a20author/a20group/a8date/Vsize/Cdtype/Cftype/'
        . 'vti1/vti2/vti3/vti4/Ccomments/Cflags/a22font';

    private $canvas;
    private $sauce;
    private $ice;

    /** @var Color[] the 16 colors, shared by every cell */
    private static $colors = [];
    /** @var string[]|null glyph per byte value 0-255 */
    private static $glyphs;

    private function __construct(Canvas $canvas, ?array $sauce, bool $ice)
    {
        $this->canvas = $canvas;
        $this->sauce = $sauce;
        $this->ice = $ice;
    }

    public static function load(string $path, ?int $width = null, ?bool $ice = null, ?bool $utf8 = null): self
    {
        $bytes = @file_get_contents($path);
        if ($bytes === false) {
            throw new \RuntimeException("Can't read $path");
        }

        return self::parse($bytes, $width, $ice, $utf8);
    }

    /**
     * Any text works, with or without escape codes: plain ASCII, CP437 (.ans, .nfo, .asc) or UTF-8.
     *
     * @param int|null  $width columns; default the SAUCE width, else 80
     * @param bool|null $ice   iCE colors (blink bit = bright background); default the SAUCE flag, else off
     * @param bool|null $utf8  read characters as UTF-8 instead of CP437; default: a UTF-8 BOM, or no SAUCE record
     *                         and the bytes are valid UTF-8 with at least one non-ASCII character
     */
    public static function parse(string $bytes, ?int $width = null, ?bool $ice = null, ?bool $utf8 = null): self
    {
        [$data, $sauce] = self::splitSauce($bytes);
        $width = max(1, $width ?? ($sauce['width'] ?? 80));
        $ice = $ice ?? ($sauce['ice'] ?? false);
        $bom = strncmp($data, "\xEF\xBB\xBF", 3) === 0;
        $utf8 = $utf8 ?? ($bom || ($sauce === null && self::isUtf8($data)));
        if ($utf8 && $bom) {
            $data = substr($data, 3);
        }

        return new self(self::render($data, $width, $ice, $utf8), $sauce, $ice);
    }

    /**
     * For a viewer of $width columns. Art (escape codes, a SAUCE record, or CP437 high bytes) keeps its own width:
     * the SAUCE one, else 80. Plain ASCII or UTF-8 text is word-wrapped to $width; lines that already fit are kept
     * as they are, so indentation and text tables survive.
     */
    public static function fit(string $bytes, int $width): self
    {
        $data = strncmp($bytes, "\xEF\xBB\xBF", 3) === 0 ? substr($bytes, 3) : $bytes;
        $cp437 = preg_match('/[\x80-\xFF]/', $data) === 1 && !self::isUtf8($data);
        if ($cp437 || strpos($data, "\e") !== false || self::splitSauce($data)[1] !== null) {
            return self::parse($bytes);
        }
        $lines = [];
        foreach (preg_split('/\r?\n/', $data) ?: [] as $line) {
            while (($tab = strpos($line, "\t")) !== false) {
                $line = substr_replace($line, str_repeat(' ', 8 - Text::width(substr($line, 0, $tab)) % 8), $tab, 1);
            }
            array_push($lines, ...(Text::width($line) <= $width ? [$line] : Text::wrap($line, $width)));
        }

        return self::parse(implode("\n", $lines), $width);
    }

    /** Text that only makes sense as UTF-8: valid, and not plain ASCII (which reads the same either way). */
    public static function isUtf8(string $bytes): bool
    {
        return preg_match('/[\x80-\xFF]/', $bytes) === 1 && preg_match('//u', $bytes) === 1;
    }

    public function canvas(): Canvas
    {
        return $this->canvas;
    }

    /** @return array|null title, author, group, date, width, ice; null when the file has no SAUCE record */
    public function sauce(): ?array
    {
        return $this->sauce;
    }

    public function ice(): bool
    {
        return $this->ice;
    }

    /** The art as a string for line-oriented output: one line per row, styles reset at each line end. */
    public function toAnsi(Ansi $ansi): string
    {
        $c = $this->canvas;
        $out = '';
        for ($y = 0; $y < $c->height(); $y++) {
            $last = $c->width() - 1;
            while ($last >= 0 && $c->cell($last, $y) == [' ', null, null, 0]) {
                $last--; // the blank tail of a line isn't worth sending
            }
            $run = '';
            $style = null;
            for ($x = 0; $x <= $last; $x++) {
                [$ch, $fg, $bg, $attrs] = $c->cell($x, $y);
                if ($style !== null && ($style[0] !== $fg || $style[1] !== $bg || $style[2] !== $attrs)) {
                    $out .= $ansi->wrap($run, $style[0], $style[1], $style[2]);
                    $run = '';
                }
                $style = [$fg, $bg, $attrs];
                $run .= $ch;
            }
            if ($run !== '') {
                $out .= $ansi->wrap($run, $style[0], $style[1], $style[2]);
            }
            $out .= "\n";
        }

        return $out;
    }

    /** @return array{0: string, 1: array|null} the art bytes, and the SAUCE record if there is one */
    private static function splitSauce(string $bytes): array
    {
        $sauce = null;
        $n = strlen($bytes);
        if ($n >= 128 && substr($bytes, $n - 128, 7) === 'SAUCE00') {
            $r = unpack(self::SAUCE_FORMAT, substr($bytes, $n - 128));
            $clean = function (string $s): string {
                return rtrim($s, " \0");
            };
            $sauce = [
                'title' => $clean($r['title']),
                'author' => $clean($r['author']),
                'group' => $clean($r['group']),
                'date' => $clean($r['date']),
                'width' => $r['dtype'] === 1 && $r['ti1'] > 0 ? $r['ti1'] : 80,
                'ice' => ($r['flags'] & 1) === 1,
            ];
            $bytes = substr($bytes, 0, $n - 128);
            $comments = 5 + 64 * $r['comments'];
            if ($r['comments'] > 0 && strlen($bytes) >= $comments && substr($bytes, -$comments, 5) === 'COMNT') {
                $bytes = substr($bytes, 0, -$comments);
            }
        }
        $eof = strpos($bytes, "\x1A");

        return [$eof === false ? $bytes : substr($bytes, 0, $eof), $sauce];
    }

    private static function color(int $i): Color
    {
        return self::$colors[$i] ?? (self::$colors[$i] = Color::fromSgr($i)); // $i is in escape-code order
    }

    private static function glyph(int $byte): string
    {
        if (self::$glyphs === null) {
            $low = preg_split('//u', self::LOW, -1, PREG_SPLIT_NO_EMPTY);
            $high = preg_split('//u', self::HIGH, -1, PREG_SPLIT_NO_EMPTY);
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

    private static function render(string $data, int $width, bool $ice, bool $utf8 = false): Canvas
    {
        $rows = [];
        $blank = [' ', null, null, 0];
        $x = $y = 0;
        $saved = [0, 0];
        $fg = 7;
        $bg = 0;
        $bold = $blink = $reverse = false;
        $height = 1;
        $n = strlen($data);
        for ($i = 0; $i < $n; $i++) {
            $b = ord($data[$i]);
            if ($b === 0x1B) {
                if (($data[$i + 1] ?? '') !== '[') {
                    continue; // a lone ESC: skip it
                }
                $j = $i + 2;
                while ($j < $n && (ord($data[$j]) < 0x40 || ord($data[$j]) > 0x7E)) {
                    $j++; // parameter and intermediate bytes
                }
                $params = substr($data, $i + 2, $j - $i - 2);
                $final = $data[$j] ?? '';
                $i = $j;
                if ($params !== '' && strpbrk($params[0], '?<=>') !== false) {
                    continue; // private sequence (?7h and friends): not ours
                }
                $p = array_map('intval', explode(';', $params));
                if ($final !== '' && strpos('HfABCDsu', $final) !== false) {
                    $x = min($x, $width - 1); // cursor movement cancels a pending wrap; colors and erasing don't
                }
                $arg = max(1, $p[0]);
                switch ($final) {
                    case 'm':
                        foreach ($params === '' ? [0] : $p as $code) {
                            if ($code === 0) {
                                $fg = 7;
                                $bg = 0;
                                $bold = $blink = $reverse = false;
                            } elseif ($code === 1) {
                                $bold = true;
                            } elseif ($code === 22) {
                                $bold = false;
                            } elseif ($code === 5) {
                                $blink = true;
                            } elseif ($code === 25) {
                                $blink = false;
                            } elseif ($code === 7) {
                                $reverse = true;
                            } elseif ($code === 27) {
                                $reverse = false;
                            } elseif ($code >= 30 && $code <= 37) {
                                $fg = $code - 30;
                            } elseif ($code >= 40 && $code <= 47) {
                                $bg = $code - 40;
                            } elseif ($code === 39) {
                                $fg = 7;
                            } elseif ($code === 49) {
                                $bg = 0;
                            }
                        }
                        break;
                    case 'H':
                    case 'f':
                        $y = max(1, $p[0]) - 1;
                        $x = min($width - 1, max(1, $p[1] ?? 1) - 1);
                        break;
                    case 'A':
                        $y = max(0, $y - $arg);
                        break;
                    case 'B':
                        $y += $arg;
                        break;
                    case 'C':
                        $x = min($width - 1, $x + $arg);
                        break;
                    case 'D':
                        $x = max(0, $x - $arg);
                        break;
                    case 'J':
                        if ($p[0] === 2) {
                            $rows = [];
                            $height = 1;
                            $x = $y = 0;
                        }
                        break;
                    case 'K':
                        $from = $p[0] === 0 ? $x : 0;
                        $to = $p[0] === 1 ? $x : $width - 1;
                        for ($k = $from; isset($rows[$y]) && $k <= $to; $k++) {
                            $rows[$y][$k] = $blank;
                        }
                        break;
                    case 's':
                        $saved = [$x, $y];
                        break;
                    case 'u':
                        [$x, $y] = $saved;
                        break;
                }
                continue;
            }
            switch ($b) {
                case 0x0D:
                    $x = 0;
                    continue 2;
                case 0x0A:
                    $x = 0;
                    $y++;
                    continue 2;
                case 0x09:
                    $x = min($width - 1, (intdiv(min($x, $width - 1), 8) + 1) * 8);
                    continue 2;
                case 0x08:
                    $x = max(0, min($x, $width - 1) - 1);
                    continue 2;
                case 0x07:
                    continue 2;
            }
            $glyph = self::glyph($b);
            if ($utf8 && $b >= 0x80) {
                // ponytail: every character takes one cell; wide (CJK, emoji) ones will overlap their neighbour
                $len = $b >= 0xF0 ? 4 : ($b >= 0xE0 ? 3 : 2); // valid UTF-8 is checked before we get here
                $glyph = substr($data, $i, $len);
                $i += $len - 1;
            }
            if ($x >= $width) { // deferred wrap: only now that something is printed
                $x = 0;
                $y++;
            }
            $f = $bold ? $fg + 8 : $fg;
            $g = $bg;
            if ($blink && $ice) {
                $g += 8;
            }
            if ($reverse) {
                [$f, $g] = [$g, $f];
            }
            $rows[$y] = $rows[$y] ?? array_fill(0, $width, $blank);
            $rows[$y][$x] = [$glyph, self::color($f), self::color($g), $blink && !$ice ? Ansi::BLINK : 0];
            $x++;
            $height = max($height, $y + 1);
        }

        $canvas = new Canvas($width, $height);
        foreach ($rows as $yy => $row) {
            foreach ($row as $xx => $cell) {
                if ($yy < $height) {
                    $canvas->put($xx, $yy, $cell[0], $cell[1], $cell[2], $cell[3]);
                }
            }
        }

        return $canvas;
    }
}
