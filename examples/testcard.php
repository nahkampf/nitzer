<?php

// Full-screen test card: php examples/testcard.php [colors=16|256|truecolor] [terminal=ansi|xterm] [ice=1]
// Press any key to exit.
declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Nitzer\Color;
use Nitzer\Config;
use Nitzer\Screen;
use Nitzer\Terminal;

parse_str(implode('&', array_slice($argv, 1)), $opts);
if (isset($opts['ice'])) {
    $opts['ice'] = $opts['ice'] === '1';
}
$term = new Terminal(new Config($opts));
$term->enter();
$screen = new Screen($term);
$c = $screen->canvas();
$w = $c->width();
$cfg = $term->config();

$c->text(2, 0, sprintf('NITZER test card  %s / %s colors%s', $cfg->terminal(), $cfg->colors(), $cfg->ice() ? ' / iCE' : ''));
for ($i = 0; $i < 16; $i++) {
    $c->fill(2 + $i * 4, 2, 4, 1, ' ', null, Color::ansi($i));
    $c->text(2 + $i * 4, 3, sprintf('%2d', $i), Color::ansi($i));
}
for ($x = 0; $x < $w - 4; $x++) {
    $t = $x / max(1, $w - 5);
    $c->put(2 + $x, 5, ' ', null, Color::rgb((int) (255 * $t), 80, (int) (255 * (1 - $t))));
}
for ($x = 0; $x < min(256, $w - 4); $x++) {
    $c->put(2 + $x, 6, ' ', null, Color::xterm($x));
}
$c->box(2, 8, 30, 5, 'double', Color::ansi(Color::LIGHT_CYAN));
$c->text(4, 10, 'Press any key', Color::ansi(Color::YELLOW));
$screen->flush();

fread(STDIN, 1);
$term->leave();
