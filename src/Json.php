<?php

declare(strict_types=1);

namespace Nitzer;

/**
 * JSON pretty printed in colors: keys, strings, numbers, true/false, null and the punctuation each have their own,
 * as public properties (so a Theme sets them too: 'Json.keyFg').
 *
 *   $json = new Json();
 *   $console->json($data);                              // printed, line output
 *   $json->draw($canvas, 2, 3, $data);                  // on a Canvas
 *   $log->addLines($json->lines($data));                // into a LogView, to scroll
 *
 * Takes data, not JSON text: json_decode($text) first (without true, so {} and [] stay apart). Arrays with keys
 * 0, 1, 2... are lists, other arrays objects; objects print their public properties, JsonSerializable what it
 * gives.
 */
final class Json
{
    private const FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION;

    /** @var Color|null object keys */
    public $keyFg;
    /** @var Color|null */
    public $stringFg;
    /** @var Color|null */
    public $numberFg;
    /** @var Color|null true and false */
    public $boolFg;
    /** @var Color|null */
    public $nullFg;
    /** @var Color|null { } [ ] : , */
    public $punctFg;
    /** @var int spaces a level */
    public $indent = 2;

    public function __construct()
    {
        $this->keyFg = Color::ansi(Color::LIGHT_BLUE);
        $this->stringFg = Color::ansi(Color::LIGHT_GREEN);
        $this->numberFg = Color::ansi(Color::LIGHT_CYAN);
        $this->boolFg = Color::ansi(Color::YELLOW);
        $this->nullFg = Color::ansi(Color::DARK_GRAY);
        $this->punctFg = Color::ansi(Color::LIGHT_GRAY);
    }

    /**
     * @param mixed $value
     * @return array[] lines, each a list of [text, ?Color] parts
     */
    public function lines($value): array
    {
        return $this->value($value, 0);
    }

    /**
     * @param mixed $value
     * @return string[] lines with the colors as escape sequences for $ansi
     */
    public function strings($value, Ansi $ansi): array
    {
        return array_map(function (array $line) use ($ansi): string {
            return implode('', array_map(function (array $part) use ($ansi): string {
                return $part[1] === null ? $part[0] : $ansi->wrap($part[0], $part[1]);
            }, $line));
        }, $this->lines($value));
    }

    /**
     * Draw it from x, y down; lines run off the right edge.
     *
     * @param mixed $value
     * @return int rows drawn
     */
    public function draw(Canvas $c, int $x, int $y, $value): int
    {
        $lines = $this->lines($value);
        foreach ($lines as $i => $line) {
            $at = $x;
            foreach ($line as [$text, $fg]) {
                $c->text($at, $y + $i, $text, $fg);
                $at += Text::width($text);
            }
        }

        return count($lines);
    }

    /**
     * @param mixed $v
     * @return array[]
     */
    private function value($v, int $depth): array
    {
        if ($v instanceof \JsonSerializable) {
            $v = $v->jsonSerialize();
        }
        $object = is_object($v);
        if ($object) {
            $v = get_object_vars($v);
        } elseif (is_array($v)) {
            $object = $v !== [] && array_keys($v) !== range(0, count($v) - 1);
        }
        if (!is_array($v)) {
            $fg = is_string($v) ? $this->stringFg
                : (is_bool($v) ? $this->boolFg : ($v === null ? $this->nullFg : $this->numberFg));

            return [[[self::encode($v), $fg]]];
        }
        [$open, $close] = $object ? ['{', '}'] : ['[', ']'];
        if ($v === []) {
            return [[[$open . $close, $this->punctFg]]];
        }
        $pad = str_repeat(' ', ($depth + 1) * $this->indent);
        $lines = [[[$open, $this->punctFg]]];
        $left = count($v);
        foreach ($v as $key => $item) {
            $inner = $this->value($item, $depth + 1);
            $head = $object ? [[$pad, null], [self::encode((string) $key), $this->keyFg], [': ', $this->punctFg]]
                : [[$pad, null]];
            $inner[0] = array_merge($head, $inner[0]);
            if (--$left > 0) {
                $inner[count($inner) - 1][] = [',', $this->punctFg];
            }
            array_push($lines, ...$inner);
        }
        $lines[] = [[str_repeat(' ', $depth * $this->indent) . $close, $this->punctFg]];

        return $lines;
    }

    /** @param mixed $v */
    private static function encode($v): string
    {
        $s = json_encode($v, self::FLAGS);
        // ponytail: not UTF-8 (or INF, NAN) has no JSON; shown as PHP would, JSON_INVALID_UTF8_SUBSTITUTE needs 7.2
        return $s !== false ? $s : var_export($v, true);
    }
}
