<?php

// Shows the key names Nitzer reports, to check your terminal. q quits.
//   php examples/keys.php [input=stty|readline] [terminal=ansi|xterm]
declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Nitzer\Canvas;
use Nitzer\Color;
use Nitzer\Config;
use Nitzer\Input;
use Nitzer\Loop;
use Nitzer\Screen;
use Nitzer\Terminal;

parse_str(implode('&', array_slice($argv, 1)), $opts);
$term = new Terminal(new Config($opts));
$term->enter();
$screen = new Screen($term);
$log = [];
(new Loop($screen, new Input(), 30))->run(function (float $dt, array $keys, Canvas $c) use (&$log) {
    foreach ($keys as $k) {
        $log[] = $k;
    }
    $log = array_slice($log, -($c->height() - 4));
    $c->clear();
    $c->text(2, 0, 'Press keys (q quits). Ctrl-C is a signal, not a key.', Color::ansi(Color::YELLOW));
    foreach ($log as $i => $k) {
        $c->text(4, 2 + $i, str_pad($k, 20), Color::ansi(Color::LIGHT_GREEN));
    }

    return !in_array('q', $keys, true);
});
$term->leave();
