<?php

// Line-oriented demo: php examples/banner.php [colors=16|256|truecolor] [terminal=ansi|xterm] [ice=1]
declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Nitzer\Ansi;
use Nitzer\Color;
use Nitzer\Config;

parse_str(implode('&', array_slice($argv, 1)), $opts);
if (isset($opts['ice'])) {
    $opts['ice'] = $opts['ice'] === '1';
}
$config = new Config($opts);
$a = new Ansi($config);

$title = 'N I T Z E R';
echo "\n  ";
foreach (preg_split('//u', $title, -1, PREG_SPLIT_NO_EMPTY) as $i => $ch) {
    $c = Color::rgb(255, (int) (60 + $i * 17), (int) (255 - $i * 20));
    echo $a->wrap($ch, $c, null, Ansi::BOLD);
}
echo "\n\n";
for ($i = 0; $i < 16; $i++) {
    echo $a->wrap(sprintf(' %2d ', $i), Color::ansi($i < 8 ? Color::WHITE : Color::BLACK), Color::ansi($i));
}
echo "\n\n  ", $a->wrap('[ OK ]', Color::ansi(Color::LIGHT_GREEN)), ' everything works',
    "\n  ", $a->wrap('[FAIL]', Color::ansi(Color::LIGHT_RED)), ' nothing to see here', "\n\n";
