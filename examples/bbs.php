<?php

// A fake BBS: modem connect at 600 baud, login prompt, lightbar menu, dialogs.
//   php examples/bbs.php [terminal=ansi|xterm] [colors=16|256|truecolor] [ice=1] [blink=native]
// Any key skips the modem text. Pick "Goodbye" to leave.
declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Nitzer\Ansi;
use Nitzer\Canvas;
use Nitzer\Color;
use Nitzer\Config;
use Nitzer\Effect\Typewriter;
use Nitzer\Loop;
use Nitzer\Screen;
use Nitzer\Terminal;
use Nitzer\Widget\Menu;
use Nitzer\Widget\MessageBox;
use Nitzer\Widget\Prompt;

function drawMain(Canvas $c, Config $cfg, Menu $menu, string $name): void
{
    $w = $c->width();
    $blue = Color::ansi(Color::BLUE);
    $white = Color::ansi(Color::WHITE);
    $c->fill(0, 0, $w, 1, ' ', $white, $blue);
    $c->text(2, 0, 'NITZER BBS', $white, $blue, Ansi::BOLD);
    $c->text($w - 10, 0, 'Node 1', Color::ansi(Color::LIGHT_CYAN), $blue);

    $c->box(2, 2, 34, 11, 'double', Color::ansi(Color::LIGHT_CYAN));
    $c->text(4, 2, ' Main Menu ', Color::ansi(Color::YELLOW));
    $menu->draw($c);

    $c->box(40, 2, 36, 11, 'single', Color::ansi(Color::LIGHT_MAGENTA));
    $c->text(42, 2, ' Status ', Color::ansi(Color::YELLOW));
    $gray = Color::ansi(Color::LIGHT_GRAY);
    $c->text(42, 4, 'Logged in as: ' . $name, Color::ansi(Color::LIGHT_GREEN));
    $c->text(42, 6, 'Connect:      2400 baud', $gray);
    $c->text(42, 7, 'Messages:     3 waiting', $gray);
    $c->text(42, 8, 'Terminal:     ' . $cfg->terminal() . ', ' . $cfg->colors() . ' colors', $gray);
    $c->text(42, 10, 'Ctrl-C drops carrier', Color::ansi(Color::DARK_GRAY));

    $c->text(2, $c->height() - 1, 'up/down move  enter select  or press a first letter', Color::ansi(Color::DARK_GRAY));
}

parse_str(implode('&', array_slice($argv, 1)), $opts);
if (isset($opts['ice'])) {
    $opts['ice'] = $opts['ice'] === '1';
}
$cfg = new Config($opts);
$term = new Terminal($cfg);
$term->enter();
$cfg = $term->config(); // on telnet, the client's terminal type decided the 'auto' options
$term->title('Nitzer BBS'); // xterm-type terminals; leave() puts the old title back
$screen = new Screen($term);

$modem = Typewriter::baud("ATDT 555-0199\nCONNECT 2400/ARQ/V42BIS\n\n*** Welcome to NITZER BBS ***\n", 600);
$modem->shinyCursor([
    Color::ansi(Color::WHITE),
    Color::ansi(Color::WHITE),
    Color::ansi(Color::YELLOW),
    Color::ansi(Color::LIGHT_CYAN),
]);
$prompt = new Prompt(2, 7, 'Enter your handle:', 16);
$menu = new Menu(5, 4, ['Messages', 'Files', 'Doors', 'Who\'s online', 'Goodbye']);
$state = 'connect';
$name = 'Guest';
$dialog = null;
$green = Color::ansi(Color::LIGHT_GREEN);

(new Loop($screen, $term->input(), 30))->run(function (float $dt, array $keys, Canvas $c) use (
    &$state,
    &$name,
    &$dialog,
    $modem,
    $prompt,
    $menu,
    $cfg,
    $green
) {
    $c->clear();
    foreach ($keys as $key) {
        if ($state === 'connect') {
            $modem->skip();
        } elseif ($state === 'login') {
            if ($prompt->handle($key)) {
                $name = trim($prompt->text()) ?: 'Guest';
                $state = 'main';
            }
        } elseif ($state === 'main') {
            $choice = $menu->handle($key);
            if ($choice === 4) {
                $dialog = new MessageBox('Goodbye', 'Really log off, ' . $name . '?', ['Yes', 'No']);
                $state = 'confirm';
            } elseif ($choice !== null) {
                $dialog = new MessageBox('Sorry', 'This is only a demo: ' . $menu->label($choice) . ' is not wired up.');
                $state = 'info';
            }
        } else {
            $result = $dialog->handle($key);
            if ($result === null) {
                continue;
            }
            if ($state === 'confirm' && $result === 0) {
                return false;
            }
            $state = 'main';
        }
    }

    $modem->advance($dt);
    if ($state === 'connect' && $modem->done()) {
        $state = 'login';
    }
    if ($state === 'connect' || $state === 'login') {
        $modem->cursor = $state === 'connect';
        $modem->draw($c, 2, 2, $green);
    }
    if ($state === 'login') {
        $prompt->draw($c);
    } elseif ($state !== 'connect') {
        drawMain($c, $cfg, $menu, $name);
        if ($dialog !== null && $state !== 'main') {
            $dialog->draw($c);
        }
    }

    return true;
});
$term->leave();
