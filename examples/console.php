<?php

// The line-oriented basics: rules, tables, columns, wrapped text, tabs, cursor control and a progress bar.
//   php examples/console.php [colors=16|256|truecolor] [terminal=ansi|xterm] [fast=1]
declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Nitzer\Ansi;
use Nitzer\Color;
use Nitzer\Config;
use Nitzer\Console;
use Nitzer\Table;
use Nitzer\Terminal;

parse_str(implode('&', array_slice($argv, 1)), $opts);
$fast = ($opts['fast'] ?? '') === '1';
unset($opts['fast']);
$c = new Console(new Terminal(new Config($opts)));
$yellow = Color::ansi(Color::YELLOW);
$cyan = Color::ansi(Color::LIGHT_CYAN);

$c->br()->out('N I T Z E R  ·  line-oriented basics', $cyan, null, Ansi::BOLD)->line()->br();

$c->out('line(): any characters, repeated and cut to the width', $yellow);
$c->line()->line('=-', Color::ansi(Color::GREEN))->line('<>', Color::ansi(Color::LIGHT_MAGENTA), null, 30)->br();

$c->out('table()', $yellow);
$c->table([
    ['name' => 'Walter White', 'role' => 'Father', 'age' => 52, 'alive' => false],
    ['name' => 'Skyler White', 'role' => 'Mother', 'age' => 41, 'alive' => true],
    ['name' => 'Walter White Jr.', 'role' => 'Son', 'age' => 16, 'alive' => true],
], ['align' => ['age' => 'right'], 'borderFg' => Color::ansi(Color::CYAN), 'headerFg' => $yellow]);
$c->table([['one', 'two'], ['three', 'four']], ['style' => 'double', 'headers' => ['a', 'b'], 'rowLines' => true]);
$c->table([['plain', 'no borders'], ['text', 'at all']], ['style' => 'none', 'headers' => ['style', 'none']]);
$c->br();

$c->out('columns()', $yellow);
$c->columns(['alpha', 'beta', 'gamma', 'delta', 'epsilon', 'zeta', 'eta', 'theta', 'iota', 'kappa', 'lambda', 'mu',
    'nu', 'xi', 'omicron', 'pi', 'rho', 'sigma', 'tau', 'upsilon', 'phi', 'chi', 'psi', 'omega']);
$c->br();

$text = 'The quick brown fox jumps over the lazy dog. Extraordinary internationalization of state-of-the-art '
    . 'software is a normal thing to do for programmers everywhere.';
$c->out('wrap(): left, justified + hyphenated, right, center', $yellow);
$c->tab()->wrap($text, 36)->tab()->wrap($text, 36, true, 'justify')->br();
$c->tab()->wrap($text, 36, true, 'right')->br();
$c->tab()->wrap($text, 36, false, 'center')->br();

$c->out('tab() and br()', $yellow);
$c->tab()->out('one tab')->tab(2)->out('two tabs')->out('back to none')->br();

$c->out('cursor control', $yellow);
$c->out('up() and right(): abcdefghij')->up()->right(26)->inline('*', $cyan)->bol()->down();
$c->eol()->left(5)->inline('eol()', $cyan)->bol()->inline('bol()', $cyan)->br();
$c->out('Look at the screen corners (saveDec/restoreDec) and row 2 (saveSco/restoreSco).');
$c->saveDec()->ctl()->inline('┌', $cyan)->ctr()->inline('┐', $cyan)
    ->cbl()->inline('└', $cyan)->cbr()->inline('┘', $cyan)->restoreDec();
$c->saveSco()->locate(2, 10)->inline(' locate(2, 10) ', $yellow)->restoreSco()->br();

$c->out('progress(), with hideCursor() and showCursor() around it', $yellow);
$c->hideCursor();
$bar = $c->progress(40, 30);
for ($i = 1; $i <= 40; $i++) {
    $bar->advance(1, $i < 40 ? 'working on item ' . $i : 'done');
    if (!$fast) {
        usleep(40000);
    }
}
$c->showCursor();
$c->br()->reset()->out('reset() and clear() are there too.')->br();
