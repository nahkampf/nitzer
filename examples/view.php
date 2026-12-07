<?php

// View a text file: ANSI art (.ans, CP437 + SAUCE), .nfo/.asc, plain ASCII or UTF-8. Full screen by default, or in
// a window of cols x rows (either one alone works too), centered.
//
//   php examples/view.php file [cols=60] [rows=20] [width=80] [ice=0|1] [wrap=0] [dump=1] [colors=...] [terminal=...]
//
// Keys: up/down, left/right, pageup/pagedown, home/end scroll; q or esc quits. dump=1 prints the file line by line instead.
// Plain text is word-wrapped to the window (Art::fit), or with wrap=0 left as it is, to scroll sideways; art keeps its own width (SAUCE, else 80). width= or ice= read
// the file as art at that width.
declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Nitzer\Ansi;
use Nitzer\Art;
use Nitzer\Canvas;
use Nitzer\Color;
use Nitzer\Config;
use Nitzer\Loop;
use Nitzer\Screen;
use Nitzer\Terminal;
use Nitzer\Widget\Pager;

$file = $argv[1] ?? null;
if ($file === null || strpos($file, '=') !== false) {
    fwrite(STDERR, "usage: php examples/view.php file [cols=N] [rows=N] [width=N] [ice=0|1] [wrap=0] [dump=1] [colors=...]\n");
    exit(2);
}
parse_str(implode('&', array_slice($argv, 2)), $opts);
$width = isset($opts['width']) ? (int) $opts['width'] : null;
$cols = isset($opts['cols']) ? max(1, (int) $opts['cols']) : null;
$rows = isset($opts['rows']) ? max(1, (int) $opts['rows']) : null;
$ice = isset($opts['ice']) ? $opts['ice'] === '1' : null;
$dump = ($opts['dump'] ?? '') === '1';
$wrap = ($opts['wrap'] ?? '1') === '1';
unset($opts['width'], $opts['wrap'], $opts['dump'], $opts['cols'], $opts['rows']);
if ($ice !== null) {
    $opts['ice'] = $ice; // also lets the ansi profile show bright backgrounds
}

$bytes = @file_get_contents($file);
if ($bytes === false) {
    fwrite(STDERR, "Can't read $file\n");
    exit(1);
}
$art = $width !== null || $ice !== null
    ? Art::parse($bytes, $width, $ice)
    : Art::fit($bytes, $cols ?? (new Terminal(new Config($opts)))->size()[0], $wrap);

if ($dump) {
    echo $art->toAnsi(new Ansi(new Config($opts + ['ice' => $art->ice()])));
    exit(0);
}

$term = new Terminal(new Config($opts + ['ice' => $art->ice()]));
$term->enter();
$screen = new Screen($term);
$pager = null;
$window = $cols !== null || $rows !== null;
(new Loop($screen, $term->input(), 30))->run(function (float $dt, array $keys, Canvas $c) use ($art, $cols, $rows, $window, &$pager) {
    if ($pager === null) {
        // full screen: no status line, the file gets every cell. A window is centered, with the status line under it.
        $w = min($cols ?? $c->width(), $c->width());
        $h = min($rows ?? $c->height() - 1, $c->height() - 1);
        $pager = $window
            ? new Pager($art->canvas(), intdiv($c->width() - $w, 2), intdiv($c->height() - 1 - $h, 2), $w, $h)
            : new Pager($art->canvas());
    }
    foreach ($keys as $k) {
        if ($k === 'q' || $k === 'esc') {
            return false;
        }
        $pager->handle($k);
    }
    $c->clear();
    $pager->draw($c);
    if ($window) {
        $s = $art->sauce();
        $c->text(0, $c->height() - 1, sprintf(
            ' %s%s  row %d/%d  [q: quit] ',
            $s['title'] ?? '',
            isset($s['author']) && $s['author'] !== '' ? ' by ' . $s['author'] : '',
            $pager->top() + 1,
            $art->canvas()->height()
        ), Color::ansi(Color::BLACK), Color::ansi(Color::LIGHT_GRAY));
    }

    return true;
});
$term->leave();
