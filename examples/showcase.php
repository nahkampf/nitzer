<?php

// Lightbar menu of everything Nitzer can do so far. Pick a demo; esc or any key (shown at the bottom) goes back.
//
//   php examples/showcase.php [colors=16|256|truecolor] [terminal=ansi|xterm] [ice=1] [blink=native] [mouse=0] [baud=2400] [idle=300]
//
// Try it a few ways to see the profiles: no options, `terminal=ansi`, `terminal=ansi ice=1`.
// The mouse is on (the wheel scrolls); F2 on any screen turns it off, so the terminal selects text again.
// Over telnet (CP437 for BBS clients, the profile from the client's terminal type): php examples/serve.php
declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Nitzer\Ansi;
use Nitzer\Art;
use Nitzer\Canvas;
use Nitzer\Chart;
use Nitzer\Color;
use Nitzer\Columns;
use Nitzer\Config;
use Nitzer\IdleTimeout;
use Nitzer\Input;
use Nitzer\Json;
use Nitzer\Layout;
use Nitzer\Console;
use Nitzer\Effect\FadeIn;
use Nitzer\Effect\FadeOut;
use Nitzer\Effect\Pulse;
use Nitzer\Effect\Shimmer;
use Nitzer\Effect\Typewriter;
use Nitzer\Loop;
use Nitzer\Markup;
use Nitzer\Screen;
use Nitzer\Table;
use Nitzer\Terminal;
use Nitzer\Text;
use Nitzer\Theme;
use Nitzer\Widget\Button;
use Nitzer\Widget\Choices;
use Nitzer\Widget\DatePicker;
use Nitzer\Widget\Dropdown;
use Nitzer\Widget\FilePicker;
use Nitzer\Widget\Focus;
use Nitzer\Widget\HalfStepProgressBar;
use Nitzer\Widget\HorizontalLightbar;
use Nitzer\Widget\LogView;
use Nitzer\Widget\MaskedField;
use Nitzer\Widget\Menu;
use Nitzer\Widget\MenuBar;
use Nitzer\Widget\MessageBox;
use Nitzer\Widget\NumberField;
use Nitzer\Widget\Pager;
use Nitzer\Widget\ProgressBar;
use Nitzer\Widget\Prompt;
use Nitzer\Widget\SearchList;
use Nitzer\Widget\Scrollbar;
use Nitzer\Widget\Slider;
use Nitzer\Widget\Spinner;
use Nitzer\Widget\Tabs;
use Nitzer\Widget\TextArea;
use Nitzer\Widget\Tree;

const NAMES = [16 => '16', 256 => '256', 16777216 => 'truecolor'];

function rainbow(float $h): Color
{
    return Color::rgb(
        (int) (127 + 127 * sin($h)),
        (int) (127 + 127 * sin($h + 2.094)),
        (int) (127 + 127 * sin($h + 4.188))
    );
}

function frame(Canvas $c, string $title, string $note, string $exit = 'any key: back'): void
{
    $c->clear();
    $c->text(2, 0, 'NITZER', Color::ansi(Color::LIGHT_CYAN), null, Ansi::BOLD);
    $c->text(9, 0, '· ' . $title, Color::ansi(Color::YELLOW));
    $c->text(2, 1, str_repeat('═', $c->width() - 4), Color::ansi(Color::BLUE));
    $c->text(2, $c->height() - 1, $note . '   [' . $exit . ']', Color::ansi(Color::DARK_GRAY));
}

/** What the mouse does on this screen, the row above the key help (nothing happens without mouse reports). */
function mouseHint(Canvas $c, string $hint): void
{
    $c->text(2, $c->height() - 2, 'Mouse: ' . $hint, Color::ansi(Color::DARK_GRAY));
}

/**
 * For screens that move the focus themselves (not in a Focus): the index of the widget a mouse press landed on.
 *
 * @param object[] $widgets anything with contains($x, $y)
 */
function clicked(string $key, array $widgets): ?int
{
    $at = Input::mouse($key);
    if ($at === null || $at[3] !== 'press') {
        return null;
    }
    foreach ($widgets as $i => $w) {
        if ($w->contains($at[1], $at[2])) {
            return $i;
        }
    }

    return null;
}

function pageSixteen(Canvas $c, Config $cfg): void
{
    frame($c, 'the classic 16', $cfg->terminal() === 'ansi' && !$cfg->ice()
        ? 'ansi: bright backgrounds clamp to dark (try ice=1)'
        : 'all 16 as foreground and background');
    for ($bg = 0; $bg < 16; $bg++) {
        $c->text(8 + $bg * 4, 2, sprintf('%2d', $bg), Color::ansi(Color::LIGHT_GRAY));
    }
    for ($fg = 0; $fg < 16; $fg++) {
        $c->text(3, 3 + $fg, sprintf('%2d', $fg), Color::ansi(Color::LIGHT_GRAY));
        for ($bg = 0; $bg < 16; $bg++) {
            $c->text(7 + $bg * 4, 3 + $fg, ' Ab ', Color::ansi($fg), Color::ansi($bg));
        }
    }
}

function pageDeep(Canvas $c, Config $cfg): void
{
    frame($c, 'xterm-256 and truecolor', sprintf('requested exactly, shown with %s colors', NAMES[$cfg->colors()]));
    $c->text(2, 2, 'truecolor rainbow', Color::ansi(Color::LIGHT_GRAY));
    $span = $c->width() - 4;
    for ($x = 0; $x < $span; $x++) {
        $c->put(2 + $x, 3, ' ', null, rainbow($x / $span * 6.28));
        $c->put(2 + $x, 4, ' ', null, Color::rgb((int) (255 * $x / $span), 0, 0));
    }
    $c->text(2, 6, 'xterm 6x6x6 cube', Color::ansi(Color::LIGHT_GRAY));
    for ($i = 0; $i < 216; $i++) {
        $c->text(2 + ($i % 36) * 2, 7 + intdiv($i, 36), '  ', null, Color::xterm(16 + $i));
    }
    $c->text(2, 14, 'grays', Color::ansi(Color::LIGHT_GRAY));
    for ($i = 0; $i < 24; $i++) {
        $c->text(2 + $i * 2, 15, '  ', null, Color::xterm(232 + $i));
    }
}

function pageAttrs(Canvas $c, Config $cfg): void
{
    frame($c, 'attributes', 'compare the two blinks: Nitzer-drawn (like DOS) and the terminal\'s own');
    $white = Color::ansi(Color::WHITE);
    $green = Color::ansi(Color::LIGHT_GREEN);
    $xterm = $cfg->terminal() === 'xterm' ? '' : ' (xterm only)';
    $rows = [
        ['normal', 0], ['bold', Ansi::BOLD], ['underline', Ansi::UNDERLINE], ['reverse', Ansi::REVERSE],
        ['BLINK (' . $cfg->blink() . ')', Ansi::BLINK],
        ['BLINK_NATIVE (SGR 5)', Ansi::BLINK_NATIVE],
        ["dim$xterm", Ansi::DIM], ["italic$xterm", Ansi::ITALIC], ["strike$xterm", Ansi::STRIKE],
    ];
    foreach ($rows as $i => [$label, $attrs]) {
        $c->text(4, 3 + $i + intdiv($i, 3), str_pad($label, 22), $white, null, $attrs & ~(Ansi::BLINK | Ansi::BLINK_NATIVE));
        $c->text(28, 3 + $i + intdiv($i, 3), 'The quick brown fox', $green, null, $attrs);
    }
    $c->text(4, 16, 'BLINK: Screen draws it, off phase = background. Same everywhere, works with iCE.', $white);
    $c->text(4, 17, 'BLINK_NATIVE: sent as SGR 5; how it looks is up to your terminal.', $white);
    $c->text(4, 18, 'Run with blink=native to make BLINK use SGR 5 too; with ice=1 native blink is unavailable.', $white);
    $c->text(4, 19, 'Dim, italic and strike: xterm profile only (BBS clients don\'t have them).', $white);
}

function previewBox(Canvas $c, int $x, int $y, int $w, int $h, array $v, string $title, array $lines): void
{
    $border = Color::ansi($v['border']);
    $fill = Color::ansi($v['box']);
    if ($v['shadow'] < 16) { // 16 = off
        $c->shadow(
            $x + 2,
            $y + 1,
            $w,
            $h,
            Color::ansi($v['shadow'] === Color::BLACK ? Color::DARK_GRAY : Color::BLACK),
            Color::ansi($v['shadow'])
        );
    }
    $c->fill($x, $y, $w, $h, ' ', null, $fill);
    $c->box($x, $y, $w, $h, Canvas::styles()[$v['style']], $border, $fill, 0, $title);
    foreach ($lines as $i => $line) {
        $c->text($x + 3, $y + 2 + $i, $line, Color::ansi($v['text']), $fill);
    }
}

function demoBoxes(): callable
{
    $names = ['Black', 'Blue', 'Green', 'Cyan', 'Red', 'Magenta', 'Brown', 'Light gray', 'Dark gray',
        'Light blue', 'Light green', 'Light cyan', 'Light red', 'Light magenta', 'Yellow', 'White', 'off'];
    $rows = ['style' => 'Style', 'border' => 'Border', 'box' => 'Box', 'text' => 'Text', 'shadow' => 'Shadow'];
    $count = ['style' => count(Canvas::styles()), 'border' => 16, 'box' => 16, 'text' => 16, 'shadow' => 17];
    // start with the Turbo Vision look: white double frame, blue window, yellow text
    $v = ['style' => count(Canvas::styles()) - 1, 'border' => Color::WHITE, 'box' => Color::BLUE,
        'text' => Color::YELLOW, 'shadow' => Color::BLACK];
    $sel = 0;

    return function (float $dt, array $keys, Canvas $c) use ($names, $rows, $count, &$v, &$sel): bool {
        $keysOfRows = array_keys($rows);
        foreach ($keys as $k) {
            $at = Input::mouse($k); // a click on a row picks it; on ◄ or ► it changes the setting too
            if ($at !== null && $at[0] === 'left' && $at[3] === 'press' && $at[1] >= 3 && $at[1] <= 34
                && $at[2] >= 5 && $at[2] < 5 + count($rows)) {
                $sel = $at[2] - 5;
                $k = $at[1] >= 11 && $at[1] <= 13 ? 'left' : ($at[1] >= 32 ? 'right' : '');
            }
            $name = $keysOfRows[$sel];
            if ($k === 'esc') {
                return false;
            } elseif ($k === 'up' || $k === 'down') {
                $sel = ($sel + ($k === 'up' ? count($rows) - 1 : 1)) % count($rows);
            } elseif ($k === 'left' || $k === 'right' || $k === 'enter' || $k === 'space') {
                $v[$name] = ($v[$name] + ($k === 'left' ? $count[$name] - 1 : 1)) % $count[$name];
            }
        }
        frame($c, 'boxes', 'up/down: pick a setting  left/right: change it', 'esc: back');
        $c->fill(0, 2, $c->width(), $c->height() - 3, '░', Color::ansi(Color::DARK_GRAY), Color::ansi(Color::BLACK));

        // the controls
        $c->fill(2, 3, 34, 9, ' ', null, Color::ansi(Color::BLACK));
        $c->box(2, 3, 34, 9, 'single', Color::ansi(Color::LIGHT_GRAY), Color::ansi(Color::BLACK), 0, 'Settings');
        $i = 0;
        foreach ($rows as $key => $label) {
            $on = $i === $sel;
            $bg = Color::ansi($on ? Color::BLUE : Color::BLACK);
            $white = Color::ansi($on ? Color::WHITE : Color::LIGHT_GRAY);
            $y = 5 + $i++;
            $c->fill(3, $y, 32, 1, ' ', null, $bg);
            $c->text(4, $y, $label, $white, $bg);
            $c->text(12, $y, '◄', Color::ansi(Color::DARK_GRAY), $bg);
            if ($key === 'style') {
                $c->text(15, $y, Canvas::styles()[$v['style']], $white, $bg);
            } else {
                $swatch = $v[$key] < 16 ? Color::ansi($v[$key]) : null;
                $c->text(15, $y, $swatch ? '██' : '  ', $swatch, $bg);
                $c->text(18, $y, $names[$v[$key]], $white, $bg);
            }
            $c->text(33, $y, '►', Color::ansi(Color::DARK_GRAY), $bg);
        }
        $c->text(4, 11, 'Everything above is a plain argument.', Color::ansi(Color::DARK_GRAY), Color::ansi(Color::BLACK));

        // the previews: one fully visible, one clipped by the screen edge
        $style = Canvas::styles()[$v['style']];
        previewBox($c, 40, 3, 36, 10, $v, $style, ['Nitzer box styles:', 'single, double, block,', 'solid and Turbo Vision.']);
        previewBox($c, $c->width() - 14, $c->height() - 8, 20, 6, $v, 'clipped', ['drawn off-screen']);
        $c->text(4, 12, 'Mouse: click a setting, ◄ or ►', Color::ansi(Color::DARK_GRAY), Color::ansi(Color::BLACK));

        return true;
    };
}

/** A page that redraws every frame (so blink animates) and goes back on any key. */
function demoPage(callable $draw): callable
{
    return function (float $dt, array $keys, Canvas $c) use ($draw): bool {
        $draw($c);

        return $keys === [];
    };
}

function demoMotion(): callable
{
    $t = 0.0;

    return function (float $dt, array $keys, Canvas $c) use (&$t): bool {
        $t += $dt;
        $w = $c->width();
        $h = $c->height();
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $v = sin($x / 6 + $t) + sin($y / 3 + $t * 1.3) + sin(($x + $y) / 9 - $t);
                $c->put($x, $y, ' ', null, rainbow($v * 1.5 + $t));
            }
        }
        $bx = (int) (abs(sin($t * 0.7)) * ($w - 26));
        $by = (int) (abs(sin($t * 1.1)) * ($h - 8));
        $black = Color::ansi(Color::BLACK);
        $c->fill($bx, $by, 26, 6, ' ', null, $black);
        $c->box($bx, $by, 26, 6, 'double', Color::ansi(Color::LIGHT_CYAN), $black);
        $c->text($bx + 3, $by + 2, 'Screen::flush() sends', Color::ansi(Color::WHITE), $black);
        $c->text($bx + 3, $by + 3, 'only what changed', Color::ansi(Color::WHITE), $black);
        $c->text(2, $h - 1, ' any key: back ', Color::ansi(Color::WHITE), $black);

        return $keys === [];
    };
}

function demoTypewriter(): callable
{
    $bauds = [110, 300, 1200, 2400, 9600];
    $text = "ATDT 555-0199\nCONNECT %d\n\n*** Welcome to NITZER BBS ***\n\nYou are caller #1,337.\n"
        . "Last caller: Zero Cool\nSysop: Acid Burn\n\nPress any key to continue...";
    $i = 1; // starts at 300 baud; b cycles on through the rest and wraps to 110
    $shiny = true;
    $deep = false;
    $width = 1;
    // [shiny chain (0 = cursor, then the trail), color the text settles to]
    $scheme = function () use (&$deep): array {
        if (!$deep) {
            return [
                [
                    Color::ansi(Color::WHITE),       // 0: the cursor
                    Color::ansi(Color::WHITE),       // 1: white
                    Color::ansi(Color::LIGHT_GREEN), // 2: bright green
                    Color::ansi(Color::GREEN),       // 3: dark green
                ],
                Color::ansi(Color::DARK_GRAY),       // the text settles to dark gray
            ];
        }
        // the same scheme as above, as xterm-256 palette entries closest to the VGA colors:
        // white, white, bright green (#5fff5f), dark green (#00af00), settling to dark gray (#585858)
        return [array_map([Color::class, 'xterm'], [231, 231, 83, 34]), Color::xterm(240)];
    };
    $make = function () use (&$i, &$shiny, &$width, $bauds, $text, $scheme): Typewriter {
        $tw = Typewriter::baud(sprintf($text, $bauds[$i]), $bauds[$i]);
        if ($shiny) {
            $tw->shinyCursor($scheme()[0], $width);
        }

        return $tw;
    };
    $tw = $make();

    return function (float $dt, array $keys, Canvas $c) use (&$tw, &$i, &$shiny, &$deep, &$width, $bauds, $make, $scheme): bool {
        foreach ($keys as $k) {
            if ($k === 'esc') {
                return false;
            }
            if ($k === 'b') {
                $i = ($i + 1) % count($bauds);
            } elseif ($k === 's') {
                $shiny = !$shiny;
            } elseif ($k === 'w') {
                $width = $width % 3 + 1;
            } elseif ($k === 'c') {
                $deep = !$deep;
            }
            if (in_array($k, ['b', 'r', 's', 'w', 'c'], true)) {
                $tw = $make();
            }
        }
        $tw->advance($dt);
        frame($c, 'typewriter', 'b speed  s shiny  w width  c colors  r restart', 'esc: back');
        $yellow = Color::ansi(Color::YELLOW);
        $c->text(2, 2, sprintf('%d baud = %d characters/second', $bauds[$i], $bauds[$i] / 10), $yellow);
        $c->text(2, 3, sprintf(
            'cursor: %s   scheme: %s',
            $shiny ? 'shiny, ' . $width . ' wide' : 'plain',
            $deep ? 'xterm-256' : '16 colors'
        ), $yellow);
        $tw->draw($c, 2, 5, $scheme()[1]);

        return true;
    };
}

function demoShimmer(): callable
{
    $speeds = ['slow', 'medium', 'fast'];
    $speed = 1;
    $direction = 'right';
    $loop = true;
    // text, shimmer colors (brightest to darkest), base color
    $lines = [
        ['This is an example text', [Color::ansi(Color::WHITE), Color::ansi(Color::LIGHT_GRAY)],
            Color::ansi(Color::DARK_GRAY)],
        ['*** NITZER BBS: now with shimmering text ***', [Color::ansi(Color::WHITE), Color::ansi(Color::LIGHT_GREEN)],
            Color::ansi(Color::GREEN)],
        ['A smoother sweep through the xterm-256 grays', array_map([Color::class, 'xterm'], [255, 252, 249, 246, 243]),
            Color::xterm(237)],
    ];
    $make = function () use (&$speed, &$direction, &$loop, $speeds, $lines): array {
        return array_map(function (array $l) use ($speeds, $speed, $direction, $loop): Shimmer {
            return new Shimmer($l[0], $l[1], $speeds[$speed], $direction, $loop);
        }, $lines);
    };
    $shimmers = $make();

    return function (float $dt, array $keys, Canvas $c) use (
        &$shimmers,
        &$speed,
        &$direction,
        &$loop,
        $speeds,
        $lines,
        $make
    ): bool {
        foreach ($keys as $k) {
            if ($k === 'esc') {
                return false;
            } elseif ($k === 's') {
                $speed = ($speed + 1) % count($speeds);
            } elseif ($k === 'd') {
                $direction = $direction === 'right' ? 'left' : 'right';
            } elseif ($k === 'l') {
                $loop = !$loop;
            }
            if (in_array($k, ['s', 'd', 'l', 'r'], true)) {
                $shimmers = $make();
            }
        }
        frame($c, 'shimmer', 's speed  d direction  l loop  r restart', 'esc: back');
        $finished = true;
        foreach ($shimmers as $i => $sh) {
            $sh->advance($dt);
            $sh->draw($c, 4, 6 + $i * 3, $lines[$i][2]);
            $finished = $finished && $sh->done();
        }
        $c->text(2, 2, sprintf(
            'speed: %s   direction: %s   loop: %s',
            $speeds[$speed],
            $direction,
            $loop ? 'on' : 'off'
        ), Color::ansi(Color::YELLOW));
        if ($finished) {
            $c->text(2, 3, 'One pass is done. r: again', Color::ansi(Color::DARK_GRAY));
        }

        return true;
    };
}

function demoPulse(): callable
{
    $speeds = ['slow', 'medium', 'fast'];
    $pauses = [0.0, 0.5, 1.0, 2.0];
    $speed = 1;
    $pause = 2;
    $loop = true;
    // text, colors to flash through, original color
    $lines = [
        ['Carrier detected: pulsing green', [Color::ansi(Color::LIGHT_GREEN), Color::ansi(Color::WHITE),
            Color::ansi(Color::LIGHT_GREEN)], Color::ansi(Color::GREEN)],
        ['*** NEW MAIL WAITING ***', [Color::ansi(Color::YELLOW), Color::ansi(Color::LIGHT_RED),
            Color::ansi(Color::RED)], Color::ansi(Color::LIGHT_GRAY)],
        ['A softer pulse through the xterm-256 grays', array_map([Color::class, 'xterm'], [240, 244, 248, 252, 255]),
            Color::xterm(237)],
    ];
    $make = function () use (&$speed, &$pause, &$loop, $speeds, $pauses, $lines): array {
        return array_map(function (array $l) use ($speeds, $pauses, $speed, $pause, $loop): Pulse {
            return new Pulse($l[0], $l[1], $speeds[$speed], $loop, $pauses[$pause]);
        }, $lines);
    };
    $pulses = $make();

    return function (float $dt, array $keys, Canvas $c) use (
        &$pulses,
        &$speed,
        &$pause,
        &$loop,
        $speeds,
        $pauses,
        $lines,
        $make
    ): bool {
        foreach ($keys as $k) {
            if ($k === 'esc') {
                return false;
            } elseif ($k === 's') {
                $speed = ($speed + 1) % count($speeds);
            } elseif ($k === 'p') {
                $pause = ($pause + 1) % count($pauses);
            } elseif ($k === 'l') {
                $loop = !$loop;
            }
            if (in_array($k, ['s', 'p', 'l', 'r'], true)) {
                $pulses = $make();
            }
        }
        frame($c, 'pulse', 's speed  p pause  l loop  r restart', 'esc: back');
        $c->fill(0, 5, $c->width(), 10, ' ', null, Color::ansi(Color::BLACK));
        $finished = true;
        foreach ($pulses as $i => $p) {
            $p->advance($dt);
            $p->draw($c, 4, 6 + $i * 3, $lines[$i][2], Color::ansi(Color::BLACK));
            $finished = $finished && $p->done();
        }
        $c->text(2, 2, sprintf(
            'speed: %s   pause: %.1fs   loop: %s',
            $speeds[$speed],
            $pauses[$pause],
            $loop ? 'on' : 'off'
        ), Color::ansi(Color::YELLOW));
        if ($finished) {
            $c->text(2, 3, 'One flash is done. r: again', Color::ansi(Color::DARK_GRAY));
        }

        return true;
    };
}

function demoFade(): callable
{
    $speeds = ['slow', 'medium', 'fast'];
    $speed = 1;
    $black = Color::ansi(Color::BLACK);
    // text, steps from the background toward the text, the text's own color
    $lines = [
        ['N I T Z E R  B B S', [Color::ansi(Color::DARK_GRAY), Color::ansi(Color::LIGHT_GRAY)], Color::ansi(Color::WHITE)],
        ['Fading in from black, in 16 colors', [Color::ansi(Color::GREEN)], Color::ansi(Color::LIGHT_GREEN)],
        ['Eight steps through the xterm-256 grays', array_map([Color::class, 'xterm'], [233, 236, 239, 242, 245, 248, 251]),
            Color::xterm(255)],
    ];
    $out = false;
    $hold = 0.0;
    $make = function () use (&$speed, &$out, $speeds, $lines, $black): array {
        return array_map(function (array $l) use ($speeds, $speed, $out, $black) {
            return $out
                ? new FadeOut($l[0], $l[1], $black, $speeds[$speed])
                : new FadeIn($l[0], $l[1], $black, $speeds[$speed]);
        }, $lines);
    };
    $fades = $make();

    return function (float $dt, array $keys, Canvas $c) use (
        &$fades,
        &$speed,
        &$out,
        &$hold,
        $speeds,
        $lines,
        $make,
        $black
    ): bool {
        foreach ($keys as $k) {
            if ($k === 'esc') {
                return false;
            } elseif ($k === 's') {
                $speed = ($speed + 1) % count($speeds);
            }
            if ($k === 's' || $k === 'r') {
                $out = false;
                $hold = 0.0;
                $fades = $make();
            }
        }
        frame($c, 'fade in / out', 's speed  r restart', 'esc: back');
        $c->fill(0, 5, $c->width(), 10, ' ', null, $black);
        $finished = true;
        foreach ($fades as $i => $f) {
            $f->advance($dt);
            $f->draw($c, 4, 6 + $i * 3, $lines[$i][2], $black);
            $finished = $finished && $f->done();
        }
        if ($finished && ($hold += $dt) >= 1.0) { // rest a moment, then go the other way
            $out = !$out;
            $hold = 0.0;
            $fades = $make();
        }
        $c->text(2, 2, sprintf('speed: %s   now fading %s', $speeds[$speed], $out ? 'out' : 'in'), Color::ansi(Color::YELLOW));

        return true;
    };
}

/**
 * A lightbar screen of demos. $demos rows are [label, description, factory]; the label's first letter is its
 * hotkey, and a factory returns the demo's tick (null on the top-level menu = quit). A demo that returns false
 * goes back here; on a submenu esc goes back to the parent.
 */
/** With idle=N: a warning across the top for the last 30 seconds (or third of the time) before logging off. */
function idleWarning(Input $input, callable $tick): callable
{
    return function (float $dt, array $keys, Canvas $c, bool $resized = false) use ($input, $tick) {
        $result = $tick($dt, $keys, $c, $resized);
        $left = $input->left();
        if ($left !== null && $left < min(30, ($left + $input->idle()) / 3)) {
            $c->text(0, 0, Text::pad(sprintf(' Press a key: logged off in %d seconds.', ceil($left)), $c->width()),
                Color::ansi(Color::WHITE), Color::ansi(Color::RED));
        }

        return $result;
    };
}

/** F2 on any screen: the mouse on or off (off, the terminal selects text again). */
function mouseSwitch(Terminal $term, callable $tick): callable
{
    return function (float $dt, array $keys, Canvas $c, bool $resized = false) use ($term, $tick) {
        if (in_array('f2', $keys, true)) {
            $term->mouse(!$term->mouse());
            $keys = array_values(array_diff($keys, ['f2']));
        }

        return $tick($dt, $keys, $c, $resized);
    };
}

function demoMenu(string $title, array $demos, Config $cfg, bool $top, ?Terminal $term = null): callable
{
    $menu = new Menu(4, 4, array_column($demos, 0));
    $child = null;

    return function (float $dt, array $keys, Canvas $c, bool $resized = false) use (
        $title,
        $demos,
        $cfg,
        $top,
        $term,
        $menu,
        &$child
    ): bool {
        if ($child !== null) {
            if ($child($dt, $keys, $c, $resized) !== false) {
                return true;
            }
            $child = null;
            $keys = [];
        }
        foreach ($keys as $k) {
            if (!$top && $k === 'esc') {
                return false;
            }
            $i = $menu->handle($k);
            if ($i !== null) {
                if ($demos[$i][2] === null) {
                    return false;
                }
                $child = ($demos[$i][2])();
                break;
            }
        }

        frame(
            $c,
            $title,
            'up/down move  enter select  or press a first letter',
            $top ? 'q: quit' : 'esc: back'
        );
        $n = count($demos);
        $c->box(2, 3, $menu->width() + 4, $n + 2, 'double', Color::ansi(Color::LIGHT_CYAN)); // fits the labels
        $dx = $menu->width() + 10; // the description box, after a gap
        $menu->draw($c);
        $rows = 0;
        foreach ($demos as $d) {
            $rows = max($rows, count(Text::wrap($d[1] ?? '', 44))); // headings and separators have none
        }
        $c->box($dx, 3, 48, max($n + 2, $rows + 3), 'single', Color::ansi(Color::LIGHT_MAGENTA)); // fits any description
        $c->text($dx + 2, 3, ' ' . $demos[$menu->selected()][0] . ' ', Color::ansi(Color::YELLOW));
        foreach (Text::wrap($demos[$menu->selected()][1], 44) as $row => $line) {
            $c->text($dx + 2, 5 + $row, $line, Color::ansi(Color::LIGHT_GRAY));
        }
        if ($top) {
            $gray = Color::ansi(Color::DARK_GRAY);
            if ($term !== null) {
                $mouse = $term->mouse() ? 'mouse: on   F2: off, to select text' : 'mouse: off   F2: on';
                $c->text($dx + 2, $n + 1, $mouse, $gray);
            }
            $c->text($dx + 2, $n + 2, sprintf('terminal: %s   colors: %s', $cfg->terminal(), NAMES[$cfg->colors()]), $gray);
            $c->text($dx + 2, $n + 3, sprintf(
                'iCE: %s   blink: %s   size: %dx%d',
                $cfg->ice() ? 'on' : 'off',
                $cfg->blink(),
                $c->width(),
                $c->height()
            ), $gray);
        }

        return true;
    };
}

function demoLightbar(): callable
{
    $menu = new Menu(6, 5, [
        Menu::heading('Messages'), 'Read messages', 'Post a message', Menu::separator(),
        Menu::heading('Files'), 'File library', 'Upload', 'Download', Menu::separator(),
        'Doors / games', 'Page the sysop', 'Who is online', Menu::separator(['·', ' ']), 'Goodbye',
    ], 7);
    $menu->scrollbar = new Scrollbar();
    $last = '(nothing yet)';

    return function (float $dt, array $keys, Canvas $c) use ($menu, &$last): bool {
        foreach ($keys as $k) {
            if ($k === 'esc') {
                return false;
            }
            $r = $menu->handle($k);
            if ($r !== null) {
                $last = sprintf('%s (index %d)', $menu->label($r), $r);
            }
        }
        frame($c, 'lightbar menu', 'up/down/home/end/pgup/pgdn  enter  or a first letter', 'esc: back');
        $c->box(4, 4, 20, 9, 'double', Color::ansi(Color::LIGHT_CYAN));
        $menu->draw($c);
        $c->text(30, 5, '9 items, 2 headings, 3 separators in 7 rows:', Color::ansi(Color::LIGHT_GRAY));
        $c->text(30, 6, 'it scrolls, and the highlight skips the rest.', Color::ansi(Color::LIGHT_GRAY));
        $c->text(30, 7, 'Last chosen:', Color::ansi(Color::LIGHT_GRAY));
        $c->text(43, 7, $last, Color::ansi(Color::YELLOW));
        mouseHint($c, 'click an item to pick it  wheel: move  click or drag the scrollbar');

        return true;
    };
}

function demoMenuBar(): callable
{
    // classic gray bar with a green selection, spaced-out bar, and a 256-color bar
    $classic = new MenuBar(0, 5, ['File', 'Edit', 'Search', 'Run', 'Window', 'Help']);
    $classic->fg = Color::ansi(Color::BLACK);
    $classic->bg = Color::ansi(Color::LIGHT_GRAY);
    $classic->selFg = Color::ansi(Color::BLACK);
    $classic->selBg = Color::ansi(Color::GREEN);
    $spaced = new MenuBar(2, 9, ['Messages', 'Files', 'Doors', 'Who\'s online', 'Goodbye'], 3);
    $spaced->fg = Color::ansi(Color::LIGHT_CYAN);
    $spaced->selFg = Color::ansi(Color::WHITE);
    $spaced->selBg = Color::ansi(Color::BLUE);
    $deep = new MenuBar(2, 13, ['Read', 'Post', 'Forward', 'Search', 'Quit'], 1);
    $deep->fg = Color::xterm(252);
    $deep->bg = Color::xterm(237);
    $deep->selFg = Color::xterm(16);
    $deep->selBg = Color::xterm(214);
    // [bar, caption, a strip drawn behind the whole row (or null)]
    $bars = [
        [$classic, 'Classic gray bar, green selection', $classic->bg],
        [$spaced, 'No background, 3 cells between the labels', null],
        [$deep, 'xterm-256 colors, 1 cell between (nearest 16 on ansi)', $deep->bg],
    ];
    $focus = 0;
    $chose = ['-', '-', '-'];

    return function (float $dt, array $keys, Canvas $c) use ($bars, &$focus, &$chose): bool {
        foreach ($keys as $k) {
            if ($k === 'esc') {
                return false;
            } elseif ($k === 'up') {
                $focus = ($focus + count($bars) - 1) % count($bars);
            } elseif ($k === 'down') {
                $focus = ($focus + 1) % count($bars);
            } else {
                $focus = clicked($k, array_column($bars, 0)) ?? $focus;
                $r = $bars[$focus][0]->handle($k);
                if ($r !== null) {
                    $chose[$focus] = $r;
                }
            }
        }
        frame($c, 'menu bars', 'up/down: pick a bar  left/right  enter  or a first letter', 'esc: back');
        foreach ($bars as $i => [$bar, $caption, $strip]) {
            $y = 5 + $i * 4;
            if ($strip !== null) {
                $c->fill(0, $y, $c->width(), 1, ' ', null, $strip);
            }
            $bar->draw($c);
            $c->text(0, $y, $i === $focus ? '▶' : ' ', Color::ansi(Color::YELLOW));
            $c->text(2, $y + 1, $caption . '   chose: ' . $chose[$i], Color::ansi(Color::DARK_GRAY));
        }
        mouseHint($c, 'click a label on any bar to choose it');

        return true;
    };
}

function demoHLightbar(): callable
{
    $gray = Color::ansi(Color::LIGHT_GRAY);
    // fg, bg, active fg, active bg: plain strings next to each other, the background moves between them
    $bars = [
        [new HorizontalLightbar(4, 6, ['Yes', 'No', 'Cancel'], $gray, null, Color::ansi(Color::BLACK), $gray),
            'Gray on default, black on gray when active'],
        [new HorizontalLightbar(
            4,
            10,
            ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'],
            Color::ansi(Color::LIGHT_CYAN),
            Color::ansi(Color::BLUE),
            Color::ansi(Color::WHITE),
            Color::ansi(Color::RED),
            2
        ), 'Light cyan on blue, white on red, 2 cells between'],
        [new HorizontalLightbar(
            4,
            14,
            ['all', 'new', 'hot', 'top', 'rising'],
            Color::xterm(245),
            Color::xterm(236),
            Color::xterm(16),
            Color::xterm(214),
            1
        ), 'xterm-256 grays and amber (nearest 16 on ansi)'],
    ];
    $focus = 0;
    $chose = ['-', '-', '-'];

    return function (float $dt, array $keys, Canvas $c) use ($bars, &$focus, &$chose): bool {
        foreach ($keys as $k) {
            if ($k === 'esc') {
                return false;
            } elseif ($k === 'up') {
                $focus = ($focus + count($bars) - 1) % count($bars);
            } elseif ($k === 'down') {
                $focus = ($focus + 1) % count($bars);
            } else {
                $focus = clicked($k, array_column($bars, 0)) ?? $focus;
                $r = $bars[$focus][0]->handle($k);
                if ($r !== null) {
                    $chose[$focus] = $bars[$focus][0]->label($r);
                }
            }
        }
        frame($c, 'horizontal lightbars', 'up/down: pick a bar  left/right  enter  or a first letter', 'esc: back');
        foreach ($bars as $i => [$bar, $caption]) {
            $y = 6 + $i * 4;
            $bar->draw($c);
            $c->text(2, $y, $i === $focus ? '▶' : ' ', Color::ansi(Color::YELLOW));
            $c->text(4, $y + 1, $caption . '   chose: ' . $chose[$i], Color::ansi(Color::DARK_GRAY));
        }
        mouseHint($c, 'click a label on any bar to choose it');

        return true;
    };
}

function demoDropdown(): callable
{
    // bar, dropdown, highlight and frame colors for each scheme (f2 cycles them)
    $schemes = [
        'Turbo Vision' => [Color::ansi(Color::BLACK), Color::ansi(Color::LIGHT_GRAY), Color::ansi(Color::BLACK),
            Color::ansi(Color::GREEN), Color::ansi(Color::BLACK), Color::ansi(Color::LIGHT_GRAY),
            Color::ansi(Color::BLACK), Color::ansi(Color::GREEN), Color::ansi(Color::BLACK)],
        'Blue' => [Color::ansi(Color::WHITE), Color::ansi(Color::BLUE), Color::ansi(Color::BLACK),
            Color::ansi(Color::CYAN), Color::ansi(Color::WHITE), Color::ansi(Color::BLUE),
            Color::ansi(Color::BLACK), Color::ansi(Color::CYAN), Color::ansi(Color::LIGHT_CYAN)],
        'xterm-256 amber' => [Color::xterm(252), Color::xterm(236), Color::xterm(16), Color::xterm(214),
            Color::xterm(252), Color::xterm(238), Color::xterm(16), Color::xterm(214), Color::xterm(214)],
    ];
    $names = array_keys($schemes);
    $styles = ['single', 'double', 'turbo', 'solid'];
    $bar = new MenuBar(0, 2, [
        'File' => ['New', 'Open...', 'Save', '-', 'Exit'],
        'Edit' => ['Undo', 'Redo', '-', 'Copy', 'Paste', 'Delete'],
        'View' => ['Zoom in', 'Wrap lines', '-', 'Full screen'],
        'Options' => ['Colors...', 'Keys...', 'Save settings'],
        'Help' => ['Contents', 'About Nitzer'],
    ]);
    $scheme = 0;
    $style = 0;
    $apply = function () use ($bar, $schemes, $names, $styles, &$scheme, &$style): void {
        [$bar->fg, $bar->bg, $bar->selFg, $bar->selBg, $bar->dropFg, $bar->dropBg, $bar->dropSelFg,
            $bar->dropSelBg, $bar->borderFg] = $schemes[$names[$scheme]];
        $bar->style = $styles[$style];
    };
    $apply();
    $last = '(none yet)';

    return function (float $dt, array $keys, Canvas $c) use ($bar, $names, $styles, $apply, &$scheme, &$style, &$last): bool {
        foreach ($keys as $k) {
            if ($k === 'esc') {
                if (!$bar->isOpen()) {
                    return false;
                }
                $bar->close();
            } elseif ($k === 'f2') {
                $scheme = ($scheme + 1) % count($names);
                $apply();
            } elseif ($k === 'f3') {
                $style = ($style + 1) % count($styles);
                $apply();
            } else {
                $r = $bar->handle($k);
                if ($r !== null) {
                    $last = $r;
                }
            }
        }
        frame($c, 'dropdown menus', 'left/right  down/enter: open  or a first letter  f2: colors  f3: frame', 'esc: close/back');
        $w = $c->width();
        $h = $c->height();
        // a pretend editor under the bar, so the dropdown and its shadow have something to cover
        $c->fill(0, 3, $w, $h - 4, ' ', Color::ansi(Color::LIGHT_GRAY), Color::ansi(Color::BLUE));
        foreach (['Welcome to the Nitzer text editor.', '', 'Open a menu with the arrow keys or a letter:',
            'File, Edit, View, Options or Help.', '', 'The dropdown slides left to stay on the screen,',
            'skips separators, and casts a shadow.', '', 'Mouse: click a label to open it, an item to run it,',
            'anywhere else to close it.'] as $i => $line) {
            $c->text(4, 5 + $i, $line, Color::ansi(Color::LIGHT_GRAY), Color::ansi(Color::BLUE));
        }
        $c->text(4, $h - 3, 'Last command: ' . $last, Color::ansi(Color::YELLOW), Color::ansi(Color::BLUE));
        $c->text(4, $h - 2, $names[$scheme] . ', ' . $styles[$style] . ' frame', Color::ansi(Color::DARK_GRAY), Color::ansi(Color::BLUE));
        $c->fill(0, 2, $w, 1, ' ', null, $bar->bg);
        $bar->draw($c); // last: the dropdown goes over everything

        return true;
    };
}

function demoPrompt(): callable
{
    $prompts = [new Prompt(4, 5, 'Handle:  ', 16), new Prompt(4, 7, 'Password:', 12, null, '*')];
    $form = new Focus($prompts); // tab, up/down and enter move between the two
    $result = '';

    return function (float $dt, array $keys, Canvas $c) use ($prompts, $form, &$result): bool {
        foreach ($keys as $k) {
            if ($k === 'esc' && $form->focused()->text() === '') {
                return false;
            }
            $event = $form->handle($k);
            if ($event !== null && $event[0] === $prompts[1]) {
                $result = sprintf('Welcome, %s! Your password is: %s', $prompts[0]->text() ?: 'Guest', $prompts[1]->text());
            }
        }
        frame($c, 'line input', 'tab: next field  enter: submit  esc: clear', 'esc on an empty field: back');
        $form->draw($c);
        $c->text(4, 10, $result, Color::ansi(Color::LIGHT_GREEN));
        $dim = Color::ansi(Color::DARK_GRAY);
        $c->text(4, 12, 'Editing: left/right, home/end, backspace/delete, ctrl-a/e/u/k.', $dim);
        $c->text(4, 14, 'Paste works too (xterm-type terminals): it is typed in as one piece, and a', $dim);
        $c->text(4, 15, 'line break in it becomes a space, so pasting never submits the field.', $dim);
        mouseHint($c, 'click a field to focus it and put the cursor there');

        return true;
    };
}

/**
 * A form in a Focus: tab order through all of it, a group (the member fields) disabled as a whole, single
 * widgets disabled until they make sense, and buttons that report back.
 */
function demoForm(): callable
{
    $handle = new Prompt(4, 4, 'Handle:    ', 20);
    $account = new Choices(15, 6, ['Member', 'Guest'], false, ...Choices::ASCII_RADIO);
    $password = new Prompt(6, 10, 'Password:', 16, null, '*');
    $birthday = new MaskedField(6, 11, 'Birthday:', MaskedField::DATE);
    $member = new Focus([$password, $birthday]);
    $sign = new Choices(15, 14, ['Add a signature'], true);
    $signature = new TextArea(15, 15, 40, 3);
    $save = new Button(15, 19, 'Save');
    $cancel = new Button(25, 19, 'Cancel');
    $form = new Focus([$handle, $account, $member, $sign, $signature, new Focus([$save, $cancel])]);
    $result = '';

    return function (float $dt, array $keys, Canvas $c) use (
        $form,
        $handle,
        $account,
        $member,
        $birthday,
        $sign,
        $signature,
        $save,
        $cancel,
        &$result
    ): bool {
        foreach ($keys as $k) {
            if ($k === 'esc') {
                return false;
            }
            $event = $form->handle($k);
            if ($event !== null && $event[0] === $cancel) {
                return false;
            }
            if ($event !== null && $event[0] === $save) {
                $result = sprintf(
                    'Saved: %s, %s%s.',
                    $handle->text(),
                    $account->isChecked(0) ? 'member, born ' . ($birthday->value() ?: '?') : 'guest',
                    $sign->isChecked(0) ? ', with a signature' : ''
                );
            }
            // what can be filled in follows what has been: a disabled widget is skipped and dimmed
            $form->disable($member, $account->isChecked(1));
            $form->disable($signature, !$sign->isChecked(0));
            $form->disable($save, $handle->text() === '');
        }
        $form->disable($save, $handle->text() === '');
        frame($c, 'sign-up form', 'tab/shift-tab: move  up/down: between fields  space: tick, press', 'esc: back');
        $c->text(4, 6, 'Account:', Color::ansi(Color::LIGHT_GRAY));
        $gray = Color::ansi(Color::DARK_GRAY);
        $c->box(4, 9, 40, 4, 'single', $form->isDisabled($member) ? $gray : Color::ansi(Color::CYAN), null, 0, 'members');
        $c->text(4, 14, 'Signature:', Color::ansi(Color::LIGHT_GRAY));
        $form->draw($c);
        $c->text(4, 21, $result, Color::ansi(Color::LIGHT_GREEN));
        $c->text(48, 3, 'One Focus runs the form:', $gray);
        $c->text(48, 4, 'tab goes through every', $gray);
        $c->text(48, 5, 'widget, up/down and enter', $gray);
        $c->text(48, 6, 'through the text fields.', $gray);
        $c->text(48, 7, 'Save and Cancel are a', $gray);
        $c->text(48, 8, 'nested group.', $gray);
        $c->text(48, 10, 'Guest disables the members', $gray);
        $c->text(48, 11, 'group, Save waits for a', $gray);
        $c->text(48, 12, 'handle, the signature for', $gray);
        $c->text(48, 13, 'its box to be ticked.', $gray);
        $c->text(4, 22, 'Pasting into a field types it in; only the signature keeps the line breaks.', $gray);
        mouseHint($c, 'click any field, choice or button: it takes the focus and the click');

        return true;
    };
}

/**
 * A sysop log that keeps coming (a Loop timer adds the lines), next to a JSON document in colors (two themes),
 * each in a LogView.
 */
function demoLogJson(Loop $loop): callable
{
    $log = new LogView(3, 4, 38, 16, 200);
    $doc = new LogView(45, 4, 32, 16);
    $json = new Json();
    $data = json_decode('{"bbs":"Nitzer","nodes":4,"online":true,"sysop":null,"baud":[2400,14400,33600],'
        . '"areas":{"General chat":{"messages":1204,"new":12},"Files":{"messages":88,"new":0}},'
        . '"motd":"Be excellent to each other, and keep your quotes short.","ratio":0.25}');
    $themes = [Theme::of($json), new Theme([ // amber: one color in three brightnesses
        'Json.keyFg' => Color::ansi(Color::YELLOW), 'Json.stringFg' => Color::ansi(Color::BROWN),
        'Json.numberFg' => Color::ansi(Color::YELLOW), 'Json.boolFg' => Color::ansi(Color::BROWN),
        'Json.nullFg' => Color::ansi(Color::DARK_GRAY), 'Json.punctFg' => Color::ansi(Color::BROWN),
    ])];
    $theme = 0;
    $show = function () use ($doc, $json, $data): void {
        $top = $doc->lines() === [] ? 0 : $doc->top();
        $doc->clear();
        $doc->addLines($json->lines($data));
        $doc->scrollTo($top);
    };
    $show();
    $names = ['Darkstar', 'Zippy', 'Phreak', 'Lunatic', 'Sysop', 'Cyberwolf'];
    $events = [
        ['%s logged on', Color::LIGHT_GREEN], ['%s logged off', Color::GREEN],
        ['%s downloaded DOOM19S.ZIP', Color::LIGHT_CYAN], ['%s posted in General chat', Color::WHITE],
        ['%s paged the sysop: is anyone there? it has been a while since the last reply', Color::YELLOW],
        ['%s was logged off: no key for 300 seconds', Color::LIGHT_RED],
    ];
    $panes = [$log, $doc];
    $focus = 0;
    $paused = false;
    $timer = $loop->every(0.7, function () use ($log, $names, $events, &$paused): void {
        if (!$paused) {
            [$text, $color] = $events[array_rand($events)];
            $log->addLines([[
                [date('H:i:s') . ' ', Color::ansi(Color::DARK_GRAY)],
                [sprintf($text, $names[array_rand($names)]), Color::ansi($color)],
            ]]);
        }
    });

    return function (float $dt, array $keys, Canvas $c) use (
        $loop,
        $timer,
        $log,
        $doc,
        $json,
        $themes,
        $show,
        $panes,
        &$theme,
        &$focus,
        &$paused
    ): bool {
        foreach ($keys as $k) {
            $hit = clicked($k, $panes);
            $focus = $hit ?? ($k === 'tab' ? 1 - $focus : $focus);
            if ($k === 'esc' || $k === 'q') {
                $loop->cancel($timer); // the timer belongs to the Loop: it would keep adding lines

                return false;
            } elseif ($k === 'p') {
                $paused = !$paused;
            } elseif ($k === 't') {
                $theme = 1 - $theme;
                $themes[$theme]->apply($json);
                $show();
            } elseif ($k !== 'tab') {
                $panes[$focus]->handle($k);
            }
        }
        frame($c, 'json and a log', 'tab: switch  arrows/page/home/end: scroll  p: pause  t: theme', 'esc: back');
        $state = $paused ? ', paused' : ($log->following() ? '' : ', scrolled back');
        foreach ([[2, "log$state"], [44, 'json']] as $i => [$x, $title]) {
            $fg = Color::ansi($focus === $i ? Color::LIGHT_CYAN : Color::DARK_GRAY);
            $c->box($x, 3, $x === 2 ? 40 : 34, 18, 'single', $fg, null, 0, " $title ");
        }
        $log->draw($c);
        $doc->draw($c);
        mouseHint($c, 'click a pane to focus it  wheel: scroll  drag the scrollbar');

        return true;
    };
}

/** One form in three themes: the widgets' own colors, Theme::borland(), and a green screen made on the spot. */
function demoThemes(): callable
{
    $pick = new Choices(17, 5, ['Default', 'Borland', 'Green screen'], false, ...Choices::ASCII_RADIO);
    $pick->set(0);
    $handle = new Prompt(7, 9, 'Handle: ', 20);
    $options = new Choices(17, 11, ['Hot keys', 'Expert mode']);
    $volume = new Slider(17, 14, 20, 0, 10, 5);
    $areas = new Menu(46, 6, ['Main board', 'Files', 'Doors', 'Mail', 'Who is on']);
    $ok = new Button(30, 16, 'OK');
    $cancel = new Button(38, 16, 'Cancel');
    $widgets = [$pick, $handle, $options, $volume, $areas, $ok, $cancel];
    $form = new Focus($widgets);
    $green = Color::ansi(Color::GREEN);
    $bright = Color::ansi(Color::LIGHT_GREEN);
    $black = Color::ansi(Color::BLACK);
    $themes = [
        Theme::of(...$widgets), // what they have now, to go back to
        Theme::borland(),
        new Theme([
            'fg' => $green, 'bg' => null, 'labelFg' => $green, 'leftFg' => $green, 'rightFg' => $green,
            'onFg' => $bright, 'offFg' => $green, 'selFg' => $black, 'selBg' => $green, 'focusFg' => $black,
            'focusBg' => $bright, 'trackFg' => $green, 'knobFg' => $bright, 'thumbFg' => $bright,
            'borderFg' => $green, 'Prompt.fg' => $black, 'Prompt.bg' => $green,
        ]),
    ];
    $shown = 0;

    return function (float $dt, array $keys, Canvas $c) use ($form, $widgets, $pick, $themes, &$shown): bool {
        foreach ($keys as $k) {
            $event = $form->handle($k);
            if ($k === 'esc' || ($event !== null && $event[0] === $widgets[6])) {
                return false;
            }
        }
        if ($pick->checked()[0] !== $shown) {
            $shown = $pick->checked()[0];
            $themes[$shown]->apply(...$widgets);
        }
        $colors = $themes[$shown]->colors();
        $bg = $colors['bg'] ?? null;
        $fg = $colors['labelFg'] ?? Color::ansi(Color::LIGHT_GRAY);
        frame($c, 'themes', 'tab: move  space: pick  enter: press', 'esc: back');
        $c->fill(4, 3, 60, 16, ' ', $fg, $bg);
        $c->box(4, 3, 60, 16, 'double', $colors['borderFg'] ?? Color::ansi(Color::CYAN), $bg, 0, ' Settings ');
        $c->text(7, 5, 'Theme:', $fg, $bg);
        $c->text(7, 11, 'Options:', $fg, $bg);
        $c->text(7, 14, 'Volume:', $fg, $bg);
        $c->text(47, 5, 'Areas:', $fg, $bg);
        $form->draw($c);
        $dim = Color::ansi(Color::DARK_GRAY);
        $c->text(4, 20, '$theme = Theme::borland();  // or new Theme([\'Menu.selBg\' => $blue, ...])', $dim);
        $c->text(4, 21, '$theme->apply($menu, $prompt, $ok);  // Theme::of(...$w) saves what they had', $dim);
        mouseHint($c, 'click a theme, a field, an area or a button');

        return true;
    };
}

/** A dropdown, a long one with a scrollbar, and a combo box, in one Focus. */
function demoDropdowns(): callable
{
    $baud = new Dropdown(18, 4, 10, ['300', '1200', '2400', '9600', '14400', '28800', '33600']);
    $protocol = new Dropdown(18, 6, 16, ['Xmodem', 'Xmodem-1K', 'Ymodem', 'Ymodem-G', 'Zmodem', 'Kermit',
        'SEAlink', 'Telink', 'Hydra', 'Janus', 'BiModem', 'Puma'], false, 5);
    $protocol->select(4);
    $city = new Dropdown(18, 8, 20, ['Amsterdam', 'Berlin', 'Gothenburg', 'Helsinki', 'Malmö', 'Oslo',
        'Stockholm', 'Stuttgart', 'Uppsala'], true, 6);
    $form = new Focus([$baud, $protocol, $city]);
    $said = 'Pick something.';

    return function (float $dt, array $keys, Canvas $c) use ($form, $baud, $protocol, $city, &$said): bool {
        foreach ($keys as $k) {
            $open = $form->focused()->isOpen();
            if ($k === 'esc' && !$open && !($form->focused() === $city && $city->text() !== '')) {
                return false; // esc closes a list (or clears the combo box) first
            }
            $event = $form->handle($k);
            if ($event !== null) {
                $said = sprintf('%s baud, %s, calling %s.', $baud->text(), $protocol->text(), $city->text() ?: '?')
                    . ($event[0] === $city && $city->selected() === null ? ' (not in the list: typed in)' : '');
            }
        }
        frame($c, 'dropdown and combo box', 'tab: next  enter/space/down: open  enter: pick  esc: close', 'esc: back');
        $gray = Color::ansi(Color::LIGHT_GRAY);
        $c->text(4, 4, 'Speed:', $gray);
        $c->text(4, 6, 'Protocol:', $gray);
        $c->text(4, 8, 'Call:', $gray);
        $dim = Color::ansi(Color::DARK_GRAY);
        $c->text(44, 4, 'A dropdown: a letter jumps.', $dim);
        $c->text(44, 6, '12 items in 5 rows: it scrolls.', $dim);
        $c->text(44, 8, 'A combo box: type to narrow', $dim);
        $c->text(44, 9, 'the list, or enter a name that', $dim);
        $c->text(44, 10, 'is not in it.', $dim);
        $c->text(4, 18, $said, Color::ansi(Color::LIGHT_GREEN));
        mouseHint($c, 'click a field to open it, an item to pick it  drag the scrollbar');
        $form->draw($c); // last: an open list lies over the rest

        return true;
    };
}

/** Date pickers: a date() format, and locales (with ext-intl) for the names and the first day of the week. */
function demoDates(): callable
{
    $intl = class_exists(\IntlDateFormatter::class);
    $pickers = [
        ['Y-m-d (default)', new DatePicker(4, 5)],
        ["format 'D j M Y'", new DatePicker(23, 5, null, 'D j M Y')],
        ['locale de_DE', new DatePicker(42, 5, null, null, 'de_DE')],
        ['locale en_US', new DatePicker(61, 5, null, null, 'en_US')],
    ];
    $form = new Focus(array_column($pickers, 1));
    $said = 'Enter opens a calendar.';

    return function (float $dt, array $keys, Canvas $c) use ($form, $pickers, $intl, &$said): bool {
        foreach ($keys as $k) {
            if ($k === 'esc' && !$form->focused()->isOpen()) {
                return false;
            }
            $event = $form->handle($k);
            if ($event !== null) {
                $said = 'Picked ' . $event[0]->text() . ': ' . $event[0]->value()->format('l, j F Y') . '.';
            }
        }
        frame($c, 'date picker', 'tab: next  enter: open/pick  arrows: day/week  pgup/pgdn: month', 'esc: back');
        foreach ($pickers as $i => [$label]) {
            $c->text(4 + $i * 19, 4, $label, Color::ansi(Color::LIGHT_GRAY));
        }
        $c->text(4, 17, $said, Color::ansi(Color::LIGHT_GREEN));
        $c->text(4, 19, $intl ? 'de_DE starts weeks on Monday, en_US on Sunday: names and all from ext-intl.'
            : 'Without ext-intl the locales fall back to English names and Monday first.', Color::ansi(Color::DARK_GRAY));
        mouseHint($c, 'click a field to open it, a day to pick it, < or > for the month');
        $form->draw($c);

        return true;
    };
}

/** A NumberField and two sliders. */
function demoNumbers(): callable
{
    $lines = new NumberField(4, 4, 'Lines per page:', 10, 60, 25);
    $timeout = new NumberField(4, 6, 'Idle timeout: ', 1, 120, 15, 5);
    $volume = new Slider(20, 9, 21, 0, 100, 50, 5);
    $speed = new Slider(20, 11, 21, 300, 33600, 2400, 300);
    $form = new Focus([$lines, $timeout, $volume, $speed]);

    return function (float $dt, array $keys, Canvas $c) use ($form, $lines, $timeout, $volume, $speed): bool {
        foreach ($keys as $k) {
            if ($k === 'esc') {
                return false;
            }
            $form->handle($k);
        }
        frame($c, 'numbers', 'tab: next  fields: up/down, +/-, digits  sliders: left/right', 'esc: back');
        $gray = Color::ansi(Color::LIGHT_GRAY);
        $c->text(4, 9, 'Volume:', Color::ansi(Color::LIGHT_CYAN));
        $c->text(4, 11, 'Modem speed:', Color::ansi(Color::LIGHT_CYAN));
        $c->text(43, 9, $volume->value() . '%  ', $gray);
        $c->text(43, 11, $speed->value() . ' baud  ', $gray);
        $c->text(4, 14, sprintf('%d lines a page, logged off after %d idle minutes.', $lines->value(), $timeout->value()), $gray);
        $dim = Color::ansi(Color::DARK_GRAY);
        $c->text(40, 4, '10 to 60, a step at a time.', $dim);
        $c->text(40, 6, '1 to 120, five at a time.', $dim);
        $c->text(4, 16, 'Typed digits are kept between min and max when enter or a step takes them.', $dim);
        mouseHint($c, 'click ▲ or ▼ to step  click or drag along a slider  wheel: up/down');
        $form->draw($c);

        return true;
    };
}

/** Tabs over pages of their own. */
function demoTabs(): callable
{
    $tabs = new Tabs(4, 3, ['Messages', 'Files', 'Doors', 'Settings'], 72);
    $pages = [
        ['12 new in General chat', '3 new in ANSI art', '1 private message from the sysop'],
        ['File areas: Uploads, Utilities, Art packs', 'Newest: tdc22.zip (VileR)'],
        ['Trade Wars 2002', 'Legend of the Red Dragon', 'Usurper'],
        ['Screen: 80x25, ansi', 'Editor: full screen', 'Protocol: Zmodem'],
    ];

    return function (float $dt, array $keys, Canvas $c) use ($tabs, $pages): bool {
        foreach ($keys as $k) {
            if ($k === 'esc') {
                return false;
            }
            $tabs->handle($k);
        }
        frame($c, 'tabs', 'left/right: switch tabs  home/end: first/last', 'esc: back');
        $tabs->draw($c);
        foreach ($pages[$tabs->selected()] as $i => $line) {
            $c->text(6, 6 + $i, $line, Color::ansi(Color::LIGHT_GRAY));
        }
        $c->text(6, 12, 'Tabs only draws the tabs and the line; the page under it is yours.', Color::ansi(Color::DARK_GRAY));
        mouseHint($c, 'click a tab');

        return true;
    };
}

/** Browse the examples directory: it can't go above it. */
function demoFiles(): callable
{
    $files = new FilePicker(5, 4, 40, 15, __DIR__);
    $said = 'Enter opens a directory or picks a file.';

    return function (float $dt, array $keys, Canvas $c) use ($files, &$said): bool {
        foreach ($keys as $k) {
            if ($k === 'esc') {
                return false;
            }
            if ($k === 'tab') {
                $files->pattern = $files->pattern === null ? '*.{ans,txt}' : null;
            } elseif ($files->handle($k)) {
                $said = sprintf('Picked %s (%d bytes).', basename((string) $files->path()), filesize((string) $files->path()));
            }
        }
        frame($c, 'file picker', 'enter: open/pick  left/backspace: up  a letter: jump  tab: filter', 'esc: back');
        $c->box(4, 3, 42, 17, 'single', Color::ansi(Color::CYAN));
        $files->draw($c);
        $dim = Color::ansi(Color::DARK_GRAY);
        $c->text(49, 4, 'Rooted at examples/: \'..\' and', $dim);
        $c->text(49, 5, 'symlinks never lead above it.', $dim);
        $c->text(49, 7, 'Filter: ' . ($files->pattern ?? 'none'), Color::ansi(Color::LIGHT_GRAY));
        $c->text(4, 21, $said, Color::ansi(Color::LIGHT_GREEN));
        mouseHint($c, 'click: highlight, again: open or pick  wheel: move  drag the scrollbar');

        return true;
    };
}

/** A long list narrowed by typing, fuzzy like fzf. */
function demoSearch(): callable
{
    $bands = ['Front 242', 'A Split-Second', 'Nitzer Ebb', 'DAF', 'Cabaret Voltaire', 'Portion Control', 'Borghesia', 'The Cassandra Complex', 'Front Line Assembly', 'Skinny Puppy', 'SPK', 'The Neon Judgement', 'Liaisons Dangereuses', 'Clock DVA', 'Einstürzende Neubauten', 'Klinik', 'Parade Ground'];
    $list = new SearchList(4, 4, 36, 16, $bands);
    $said = 'Type to search, enter to pick.';

    return function (float $dt, array $keys, Canvas $c) use ($list, $bands, &$said): bool {
        foreach ($keys as $k) {
            if ($k === 'esc' && $list->query() === '') {
                return false;
            }
            $i = $list->handle($k);
            if ($i !== null) {
                $said = 'Picked: ' . $bands[$i];
            }
        }
        frame($c, 'search a list', 'type: search  up/down/pgup/pgdn  enter: pick  esc: clear', 'esc on an empty search: back');
        $c->box(3, 3, 38, 18, 'single', Color::ansi(Color::CYAN), null, 0, 'legends');
        $list->draw($c);
        $dim = Color::ansi(Color::DARK_GRAY);
        foreach (['A bunch of bands. Try:', '', '  skinny  g the text as typed', '  cl      c, then l: closest first',
            '  fr      Front 242, Frontline assembly', '', 'Where the text is found comes', 'first, then letters in order',
            '(the closer together, the better).'] as $i => $line) {
            $c->text(44, 4 + $i, $line, $i === 0 ? Color::ansi(Color::LIGHT_GRAY) : $dim);
        }
        $c->text(44, 16, $said, Color::ansi(Color::LIGHT_GREEN));
        mouseHint($c, 'click an item to pick it  wheel: move  drag the scrollbar');

        return true;
    };
}

/** Sparklines, a bar chart and a column chart: block characters, UTF-8 only. */
function demoCharts(Config $cfg): callable
{
    $calls = [12, 18, 9, 22, 31, 27, 40, 35, 19, 24, 44, 38, 29, 33, 50, 46, 21, 17, 26, 39];
    $load = array_fill(0, 40, 50);
    $hours = [3, 2, 1, 1, 0, 0, 1, 2, 4, 6, 7, 8, 9, 8, 7, 9, 11, 14, 18, 22, 25, 21, 14, 7];
    $areas = ['ANSI art' => 412, 'Demoscene' => 288, 'Tracker music' => 167, 'Door games' => 94, 'Utilities' => 53];
    $wait = 0.0;

    return function (float $dt, array $keys, Canvas $c) use ($cfg, $calls, &$load, $hours, $areas, &$wait): bool {
        foreach ($keys as $k) {
            if ($k === 'esc') {
                return false;
            }
        }
        for ($wait += $dt; $wait >= 0.25; $wait -= 0.25) { // a new load reading four times a second
            $load[] = max(0, min(100, end($load) + mt_rand(-18, 18)));
            array_shift($load);
        }
        frame($c, 'bar charts and sparklines', 'Chart::spark(), bar(), bars() and columns(): strings to draw or print', 'esc: back');
        $gray = Color::ansi(Color::LIGHT_GRAY);
        $dim = Color::ansi(Color::DARK_GRAY);
        $c->text(4, 3, 'Callers, the last 20 days', $gray);
        $c->text(4, 4, Chart::spark($calls), Color::ansi(Color::YELLOW));
        $c->text(26, 4, sprintf('%d to %d a day', min($calls), max($calls)), $dim);
        $c->text(44, 3, 'Node load, live', $gray);
        $c->text(44, 4, Chart::spark($load, 0, 100), Color::ansi(Color::LIGHT_GREEN));
        $c->text(44, 5, sprintf('now %d%%', end($load)), $dim);
        $c->text(4, 7, 'Downloads by area', $gray);
        foreach (Chart::bars($areas, 50) as $i => $line) {
            $c->text(4, 8 + $i, $line, Color::ansi(Color::LIGHT_CYAN));
        }
        $c->text(4, 14, 'Calls by hour of the day', $gray);
        foreach (Chart::columns($hours, 5, 1) as $i => $line) {
            $c->text(4, 15 + $i, $line, Color::ansi(Color::LIGHT_MAGENTA));
        }
        foreach ([0, 6, 12, 18, 23] as $h) {
            $c->text(4 + $h * 2, 20, (string) $h, $dim);
        }
        $c->text(56, 15, 'Eighths of a cell:', $dim);
        $c->text(56, 16, 'bars grow 8 steps', $dim);
        $c->text(56, 17, 'a character.', $dim);
        $c->text(4, 21, $cfg->charset() === 'cp437'
            ? 'Charset cp437: CP437 has no eighth blocks, so these come out as ? marks.'
            : 'UTF-8 only: CP437 has no eighth blocks, so a BBS client would get ? marks.', $dim);

        return true;
    };
}

/** OSC 8 links and OSC 52 clipboard: xterm-type terminals only. */
function demoLinks(Terminal $term, Config $cfg): callable
{
    $copy = new Button(4, 12, 'Copy it');
    $text = 'php examples/serve.php';
    $said = '';

    return function (float $dt, array $keys, Canvas $c) use ($term, $cfg, $copy, $text, &$said): bool {
        foreach ($keys as $k) {
            if ($k === 'esc') {
                return false;
            }
            if ($copy->handle($k)) {
                $term->write($term->ansi()->clipboard($text));
                $said = 'Sent. Paste somewhere else to see if your terminal took it.';
            }
        }
        frame($c, 'links and clipboard', 'enter or space: copy', 'esc: back');
        $gray = Color::ansi(Color::LIGHT_GRAY);
        $dim = Color::ansi(Color::DARK_GRAY);
        $link = Color::ansi(Color::LIGHT_CYAN);
        $c->text(4, 3, 'Links (OSC 8): click to open (some terminals want ctrl- or cmd-click).', $gray);
        $c->text(6, 5, 'Nitzer on GitHub', $link, null, Ansi::UNDERLINE, 'https://github.com/nahkampf/nitzer');
        $c->text(6, 6, 'Nitzer on Packagist', $link, null, Ansi::UNDERLINE, 'https://packagist.org/packages/nahkampf/nitzer');
        $c->text(4, 7, "\$canvas->text(x, y, 'text', \$fg, \$bg, Ansi::UNDERLINE, 'https://...')", $dim);
        $c->text(4, 10, 'Clipboard (OSC 52): onto the clipboard of the machine the terminal runs on.', $gray);
        $c->text(4, 11, $text, Color::ansi(Color::YELLOW));
        $copy->draw($c);
        $c->text(16, 12, '$term->write($term->ansi()->clipboard($text))', $dim);
        $c->text(4, 14, $said, Color::ansi(Color::LIGHT_GREEN));
        $notes = $cfg->terminal() === 'ansi'
            ? [['The ansi profile: neither is sent here, so the links are plain text and copy does nothing.',
                Color::ansi(Color::LIGHT_RED)]]
            : [['Both work in iTerm2, kitty, WezTerm, Windows Terminal and foot; links in GNOME', $dim],
                ['Terminal and Konsole too. xterm: the clipboard needs allowWindowOps; tmux needs', $dim],
                ['set-clipboard on. Terminals don\'t send a return, so a program can\'t tell if it worked.', $dim],
                ['BBS clients get the plain text.', $dim]];
        foreach ($notes as $i => [$line, $color]) {
            $c->text(4, 16 + $i, $line, $color);
        }
        mouseHint($c, 'with the mouse on, a link may need Shift-click (F2 turns the mouse off)');

        return true;
    };
}

/** CJK, emoji, flags and accents: measured in cells, so boxes, menus and cut text stay lined up. */
function demoWide(Config $cfg): callable
{
    $samples = [
        ['日本語のテキスト', 'Japanese: 2 cells a character'],
        ['한국어 텍스트', 'Korean Hangul'],
        ['ＦＵＬＬＷＩＤＴＨ', 'fullwidth Latin'],
        ['🙂 👍🏽 🇸🇪', 'emoji, a skin tone, a flag'],
        ["Ame\u{301}lie", 'e + a separate accent: one cell'],
        ['Zoë Ångström', 'accents built in: one cell each'],
    ];
    $menu = new Menu(6, 15, ['寿司 Sushi', 'ラーメン Ramen', '🍕 Pizza', 'Café crème', 'Smörgåsbord']);
    $menu->hotkeys = false;
    $picked = '';

    return function (float $dt, array $keys, Canvas $c) use ($cfg, $samples, $menu, &$picked): bool {
        foreach ($keys as $k) {
            if ($k === 'esc') {
                return false;
            }
            $r = $menu->handle($k);
            if ($r !== null) {
                $picked = 'Picked ' . $menu->label($r) . ': ' . Text::width($menu->label($r)) . ' cells wide.';
            }
        }
        frame($c, 'wide characters', 'up/down/enter: the menu', 'esc: back');
        $gray = Color::ansi(Color::LIGHT_GRAY);
        $dim = Color::ansi(Color::DARK_GRAY);
        $c->box(2, 3, 24, count($samples) + 2, 'single', Color::ansi(Color::CYAN), null, 0, '漢字 in a title');
        foreach ($samples as $i => [$text, $about]) {
            $c->text(4, 4 + $i, $text, Color::ansi(Color::YELLOW));
            $c->text(28, 4 + $i, sprintf('%2d cells  %s', Text::width($text), $about), $gray);
        }
        $c->text(4, 11, 'Cut to 9 cells:', $gray);
        $c->text(20, 11, '[' . Text::cut('日本語のテキスト', 9) . ']', Color::ansi(Color::YELLOW));
        $c->text(33, 11, 'Text::cut() never splits a wide character', $dim);
        $c->text(4, 12, 'Borders stay straight: Text::width() counts cells, not characters.', $dim);
        $c->box(4, 14, 22, 7, 'single', Color::ansi(Color::CYAN));
        $menu->draw($c);
        $c->text(28, 15, 'Menu labels are measured the same way,', $dim);
        $c->text(28, 16, 'so the highlight fills the whole row.', $dim);
        $c->text(28, 18, $picked, Color::ansi(Color::LIGHT_GREEN));
        $c->text(4, 21, $cfg->charset() === 'cp437'
            ? 'Charset cp437: CP437 has no wide characters; each shows as ? and a space.'
            : 'Needs a font that has them; a missing one shows as a box, still 2 cells.', $dim);
        mouseHint($c, 'click a menu item to pick it');

        return true;
    };
}

/** Clicks as keys with coordinates, the wheel as up/down, and a button and a box that react to clicks. */
function demoMouse(Terminal $term): callable
{
    $open = new Button(4, 12, 'Open a box');
    $box = [20, 13, 40, 9];                                  // x, y, width, height of the box when it is open
    $close = new Button(36, 19, 'Close');
    $state = ['key' => '(none yet)', 'at' => null, 'up' => 0, 'down' => 0, 'side' => 0, 'boxed' => false];

    $hit = function (array $at, int $x, int $y, int $w, int $h): bool {
        return $at[1] >= $x && $at[1] < $x + $w && $at[2] >= $y && $at[2] < $y + $h;
    };

    return function (float $dt, array $keys, Canvas $c) use ($term, $open, $box, $close, &$state, $hit): bool {
        foreach ($keys as $k) {
            $at = Input::mouse($k);
            $click = $at !== null && $at[0] === 'left' && $at[3] === 'press'; // not a drag across the button
            if ($at !== null) {
                $state['key'] = $k;
                $state['at'] = $at;
            }
            if ($k === 'up' || $k === 'down') {
                $state[$k]++;
            } elseif ($k === 'left' || $k === 'right') {
                $state['side']++;
            }
            [$bx, $by] = $box;
            if (!$state['boxed']) {
                if ($k === 'esc') {
                    return false;
                }
                $state['boxed'] = $open->handle($k);              // enter, space, or a click on it
            } elseif ($k === 'esc' || $close->handle($k) || ($click && $hit($at, $bx + 2, $by, 3, 1))) {
                $state['boxed'] = false;                         // the Close button, or [■] in the corner
            }
        }
        frame($c, 'mouse', 'click anywhere  wheel: scroll  enter or a click: the button', 'esc: back');
        $gray = Color::ansi(Color::LIGHT_GRAY);
        $dim = Color::ansi(Color::DARK_GRAY);
        $c->text(4, 3, 'Needs a terminal that reports the mouse (most do today, and SyncTERM).', $dim);
        $c->text(4, 4, 'If yours doesn\'t, nothing happens here when you click or scroll.', $dim);
        $red = Color::ansi(Color::LIGHT_RED);
        if ($term->mouse()) {
            $c->text(4, 5, 'The mouse is on: F2 turns it off, so the terminal selects text again.', $red);
            $c->text(4, 6, 'Or hold Shift while you select (iTerm2: Option).', $red);
        } else {
            $c->text(4, 5, 'The mouse is off, so nothing reaches this screen: F2 turns it on.', $red);
        }
        $c->text(4, 7, 'Last mouse key:', $gray);
        $c->text(20, 7, $state['key'], Color::ansi(Color::YELLOW));
        $c->text(4, 8, 'Input::mouse():', $gray);
        $c->text(20, 8, $state['at'] === null ? '-' : sprintf("['%s', %d, %d, '%s']", ...$state['at']), Color::ansi(Color::YELLOW));
        $c->text(4, 10, 'Wheel:', $gray);
        $c->text(20, 10, sprintf("'up' %d   'down' %d   'left'/'right' %d", $state['up'], $state['down'], $state['side']),
            Color::ansi(Color::YELLOW));
        $open->active = !$state['boxed'];
        $open->draw($c);
        if ($state['boxed']) {
            [$bx, $by, $bw, $bh] = $box;
            $c->shadow($bx + 2, $by + 1, $bw, $bh);
            $c->fill($bx, $by, $bw, $bh, ' ', null, Color::ansi(Color::BLUE));
            $c->box($bx, $by, $bw, $bh, 'turbo', Color::ansi(Color::WHITE), Color::ansi(Color::BLUE), 0, 'a box');
            $c->text($bx + 3, $by + 2, 'Click [■] in the corner or Close.', Color::ansi(Color::LIGHT_CYAN), Color::ansi(Color::BLUE));
            $c->text($bx + 3, $by + 3, 'Enter, space or esc close it too.', Color::ansi(Color::LIGHT_CYAN), Color::ansi(Color::BLUE));
            $close->draw($c);
        }
        if ($state['at'] !== null) {                          // a marker where the last click was
            $c->put($state['at'][1], $state['at'][2], '×', Color::ansi(Color::LIGHT_RED));
        }

        return true;
    };
}

/** The demo's own validation (Nitzer has none): a reason the value is wrong, or null. */
function check(string $field, string $value): ?string
{
    $n = array_map('intval', preg_split('/\D+/', $value) ?: []);
    if ($field === 'Date' && !checkdate($n[1], $n[2], $n[0])) {
        return 'there is no such day. Fix it, or esc to clear.';
    }
    if ($field === 'Time' && ($n[0] > 23 || $n[1] > 59)) {
        return 'hours go to 23 and minutes to 59.';
    }
    if ($field === 'IP address' && max($n) > 255) {
        return 'each part goes up to 255.';
    }

    return null;
}

/** Masked fields: each takes only what its mask allows and puts the punctuation in itself. */
function demoMasked(): callable
{
    $fields = [
        ['Phone', MaskedField::PHONE_INTL, 'country code 2-3 digits, groups of 3'],
        ['Date', MaskedField::DATE, 'ISO date'],
        ['Time', MaskedField::TIME, '24-hour'],
        ['IP address', MaskedField::IPV4, 'type a dot to end a short part'],
        ['Card', MaskedField::CARD, '16 digits'],
        ['Postcode', 'LL-000 00', 'a mask of your own: two letters, then digits'],
    ];
    foreach ($fields as $i => [$label, $mask, $about]) {
        $fields[$i][3] = new MaskedField(4, 4 + $i * 2, str_pad($label . ':', 12), $mask);
    }
    $focus = 0;
    $said = 'Enter accepts a complete field, then our own check runs: try 2026-02-30, 25:00 or 300.1.1.1.';

    return function (float $dt, array $keys, Canvas $c) use ($fields, &$focus, &$said): bool {
        $n = count($fields);
        foreach ($keys as $k) {
            $field = $fields[$focus][3];
            if ($k === 'esc' && $field->value() === '') {
                return false;
            }
            $focus = clicked($k, array_column($fields, 3)) ?? $focus;
            $field = $fields[$focus][3];
            if ($k === 'tab' || $k === 'down' || $k === 'up') {
                $focus = ($focus + ($k === 'up' ? $n - 1 : 1)) % $n;
            } elseif ($field->handle($k)) {
                $problem = check($fields[$focus][0], $field->value());
                if ($problem !== null) {
                    $field->invalid(); // the check is ours; the field only shows the result
                    $said = $fields[$focus][0] . ': ' . $problem;
                    continue;
                }
                $field->valid();
                $said = sprintf('%s accepted: %s  (typed: %s)', $fields[$focus][0], $field->value(), $field->raw());
                $focus = ($focus + 1) % $n;
            } elseif ($k === 'enter') {
                $said = $fields[$focus][0] . ' is not complete yet.';
            }
        }
        frame($c, 'formatted fields', 'tab/up/down: next field  left/right: move  enter: accept  esc: clear', 'esc on an empty field: back');
        foreach ($fields as $i => [, $mask, $about, $field]) {
            $field->active = $i === $focus;
            $field->draw($c);
            $c->text(42, 4 + $i * 2, str_pad($mask, 21), Color::ansi(Color::YELLOW));
            $c->text(42, 5 + $i * 2, $about, Color::ansi(Color::DARK_GRAY));
        }
        $c->text(4, 17, $said, Color::ansi(Color::LIGHT_GREEN));
        mouseHint($c, 'click a field to move to it');

        return true;
    };
}

/** Fields that take one kind of character: fixed length with a mask, any length with a Prompt and $allow. */
function demoAllowed(): callable
{
    $fields = [
        ['Initials', new MaskedField(4, 5, 'Initials: ', 'LLL'), "mask 'LLL': exactly 3 letters"],
        ['PIN', new MaskedField(4, 7, 'PIN:      ', '0000'), "mask '0000': exactly 4 digits"],
        ['Username', new MaskedField(4, 9, 'Username: ', 'aaaaaaaaaaaa'), "mask 'a' x 12: letters/digits, up to 12"],
    ];
    $any = [
        ['Name', Prompt::LETTERS, 'Prompt::LETTERS'],
        ['Amount', Prompt::DIGITS, 'Prompt::DIGITS'],
        ['Code', Prompt::ALNUM, 'Prompt::ALNUM'],
        ['Hex', '/^[0-9a-fA-F]$/', 'a pattern of your own'],
    ];
    foreach ($any as $i => [$label, $pattern, $about]) {
        $p = new Prompt(4, 13 + $i * 2, str_pad($label . ':', 10), 20, PHP_INT_MAX);
        $p->allow = $pattern;
        $fields[] = [$label, $p, $about . ', any length'];
    }
    $focus = 0;
    $said = 'Type anything: only what the field allows shows up.';

    return function (float $dt, array $keys, Canvas $c) use ($fields, &$focus, &$said): bool {
        $n = count($fields);
        foreach ($keys as $k) {
            $focus = clicked($k, array_column($fields, 1)) ?? $focus;
            [$label, $field] = $fields[$focus];
            $text = $field instanceof Prompt ? $field->text() : $field->value();
            if ($k === 'esc' && $text === '') {
                return false;
            }
            if ($k === 'tab' || $k === 'down' || $k === 'up') {
                $focus = ($focus + ($k === 'up' ? $n - 1 : 1)) % $n;
            } elseif ($field->handle($k)) {
                $said = $label . ' accepted: ' . $text;
                $focus = ($focus + 1) % $n;
            } elseif ($k === 'enter') {
                $said = $label . ' is not complete yet.';
            }
        }
        frame($c, 'allowed characters', 'tab: next field  enter: accept  esc: clear', 'esc on an empty field: back');
        $c->text(4, 3, 'Fixed length (MaskedField)', Color::ansi(Color::YELLOW));
        $c->text(4, 11, 'Any length (Prompt with $allow): scrolls', Color::ansi(Color::YELLOW));
        foreach ($fields as $i => [, $field, $about]) {
            $field->active = $i === $focus;
            $field->draw($c);
            $c->text(40, $field->area()[1], $about, Color::ansi(Color::DARK_GRAY));
        }
        $c->text(4, 21, $said, Color::ansi(Color::LIGHT_GREEN));
        mouseHint($c, 'click a field to move to it');

        return true;
    };
}

/** Simple progress bars: width, value, max, and the track's and fill's colors and characters. */
function simpleBars(): array
{
    $plain = Color::ansi(Color::LIGHT_GRAY);

    return [
        ['the defaults', new ProgressBar(4, 5, 50, 0, 100)],
        ["ascii: '-' and '='", new ProgressBar(4, 8, 50, 0, 100, $plain, null, '-', $plain, null, '=')],
        ['spaces on backgrounds', new ProgressBar(4, 11, 50, 0, 100, null, Color::ansi(Color::BLUE), ' ', null,
            Color::ansi(Color::LIGHT_CYAN), ' ')],
        ['shades on a background', new ProgressBar(4, 14, 50, 0, 100, Color::ansi(Color::BLUE), Color::ansi(Color::BLACK),
            '▒', Color::ansi(Color::LIGHT_MAGENTA), Color::ansi(Color::MAGENTA), '▓')],
        ['max 7 on a width of 49: 7 cells a step', new ProgressBar(4, 17, 49, 0, 7)],
    ];
}

/** Half-step bars: █ cells and a ▌ edge, so they grow twice as finely. */
function halfStepBars(): array
{
    return [
        ['the defaults', new HalfStepProgressBar(4, 5, 50, 0, 100)],
        ['light green on green', new HalfStepProgressBar(4, 8, 50, 0, 100, Color::ansi(Color::GREEN), null,
            Color::ansi(Color::LIGHT_GREEN))],
        ['yellow on blue', new HalfStepProgressBar(4, 11, 50, 0, 100, Color::ansi(Color::BLUE), null,
            Color::ansi(Color::YELLOW))],
        ['width 5, max 10: one half cell a step', new HalfStepProgressBar(4, 14, 5, 0, 10)],
    ];
}

/**
 * Bars filling up over and over.
 *
 * @param array[] $bars [title, bar] with public value and max
 * @param string[] $signature the constructor, a line each
 */
function demoProgress(string $title, array $bars, array $signature): callable
{
    $t = 0.0;
    $paused = false;

    return function (float $dt, array $keys, Canvas $c) use ($title, $bars, $signature, &$t, &$paused): bool {
        foreach ($keys as $k) {
            if ($k === 'esc') {
                return false;
            }
            if ($k === 'space') {
                $paused = !$paused;
            } elseif ($k === 'left' || $k === 'right') {
                $paused = true;
                $t = max(0.0, min(1.0, $t + ($k === 'left' ? -0.02 : 0.02)));
            }
        }
        if (!$paused) {
            $t = fmod($t + $dt / 6, 1.25); // 6 seconds from empty to full, 1.5 held full, then again
        }
        frame($c, $title, 'space: pause  left/right: step', 'esc: back');
        foreach ($bars as [$title, $bar]) {
            $share = min(1.0, $t);
            $bar->value = $bar->max < 50 ? floor($bar->max * $share) : $bar->max * $share; // small max: whole steps
            $bar->draw($c);
            $c->text(4, $bar->y - 1, $title, Color::ansi(Color::YELLOW));
            $c->text(56, $bar->y, sprintf('%5.1f / %d', $bar->value, $bar->max), Color::ansi(Color::LIGHT_GRAY));
        }
        foreach ($signature as $i => $line) {
            $c->text($i === 0 ? 4 : 8, 20 + $i, $line, Color::ansi(Color::DARK_GRAY));
        }

        return true;
    };
}

/** Spinners: one cell looping through its frames, each shown for an interval in microseconds. */
function demoSpinners(): callable
{
    $rows = [
        ['ASCIISpin, the default', new Spinner(4, 4)],
        ['ASCIISpin, yellow on blue, 250000', new Spinner(4, 5, Spinner::ASCII_SPIN, Color::ansi(Color::YELLOW),
            Color::ansi(Color::BLUE), 250000)],
        ['Block, light cyan, 150000', new Spinner(4, 6, Spinner::BLOCK, Color::ansi(Color::LIGHT_CYAN), null, 150000)],
        ['Block, light red on red, 400000', new Spinner(4, 7, Spinner::BLOCK, Color::ansi(Color::LIGHT_RED),
            Color::ansi(Color::RED), 400000)],
        ['Flip (ascii), 70000', new Spinner(4, 9, Spinner::FLIP, null, null, 70000)],
        ['Star2 (ascii), light magenta, 80000', new Spinner(4, 10, Spinner::STAR2, Color::ansi(Color::LIGHT_MAGENTA),
            null, 80000)],
        ['Dots (utf-8), light green, 80000', new Spinner(4, 11, Spinner::DOTS, Color::ansi(Color::LIGHT_GREEN), null,
            80000)],
        ['Arc (utf-8), white, 100000', new Spinner(4, 12, Spinner::ARC, Color::ansi(Color::WHITE))],
        ['ArcQuadrants (utf-8), white, 150000', new Spinner(4, 13, Spinner::ARC_QUADRANTS, Color::ansi(Color::WHITE),
            null, 150000)],
    ];
    $wait = new Spinner(4, 15, Spinner::ASCII_SPIN, Color::ansi(Color::LIGHT_GREEN));
    $speed = 1.0;

    return function (float $dt, array $keys, Canvas $c) use ($rows, $wait, &$speed): bool {
        foreach ($keys as $k) {
            if ($k === 'esc') {
                return false;
            }
            if ($k === '+' || $k === '-') {
                $speed = max(0.25, min(4.0, $speed * ($k === '+' ? 2 : 0.5)));
            }
        }
        frame($c, 'spinners', sprintf('+/-: speed (%sx)', $speed), 'esc: back');
        foreach ($rows as [$title, $spin]) {
            $spin->advance($dt * $speed);
            $spin->draw($c);
            $c->text(7, $spin->y, $title, Color::ansi(Color::LIGHT_GRAY));
        }
        $wait->advance($dt * $speed);
        $wait->draw($c);
        $c->text(6, 15, 'Dialing the board, please wait...', Color::ansi(Color::LIGHT_GRAY));
        $c->text(4, 18, 'new Spinner(x, y, frames, fg, bg, interval)', Color::ansi(Color::DARK_GRAY));
        $c->text(4, 19, 'Spinner::ASCII_SPIN, BLOCK, FLIP, STAR2, DOTS, ARC, ARC_QUADRANTS, any list',
            Color::ansi(Color::DARK_GRAY));

        return true;
    };
}

/** Tables: headings, column definitions, padding, wrapping, alignment and colors, live. */
function demoTables(): callable
{
    $rows = [
        ['This is data', 'This is also data', "Here's even more data, this column is a bit longer and wraps two lines"],
        ['Another line', 'More data', "Here's some more data"],
        ['Even more here', 'Wohoo!!!', 'Yeah'],
    ];
    $styles = ['open', 'single', 'double', 'ascii', 'none'];
    $aligns = ['left', 'right', 'center', 'justify'];
    $state = ['style' => 0, 'padding' => 1, 'hyphenate' => false, 'align' => 0, 'rowLines' => true,
        'stripes' => false, 'width' => 76];

    return function (float $dt, array $keys, Canvas $c) use ($rows, $styles, $aligns, &$state): bool {
        foreach ($keys as $k) {
            if ($k === 'esc') {
                return false;
            }
            $state['style'] = ($state['style'] + ($k === 's' ? 1 : 0)) % count($styles);
            $state['padding'] = ($state['padding'] + ($k === 'p' ? 1 : 0)) % 4;
            $state['align'] = ($state['align'] + ($k === 'a' ? 1 : 0)) % count($aligns);
            $state['hyphenate'] = ($state['hyphenate'] xor $k === 'h');
            $state['rowLines'] = ($state['rowLines'] xor $k === 'r');
            $state['stripes'] = ($state['stripes'] xor $k === 'z');
            if ($k === 'left' || $k === 'right') {
                $state['width'] = max(40, min(76, $state['width'] + ($k === 'left' ? -4 : 4)));
            }
        }
        $yellow = Color::ansi(Color::YELLOW);
        $gray = Color::ansi(Color::LIGHT_GRAY);
        $table = new Table($rows, [
            'headers' => ['Column heading 1', 'Column heading 2', 'Column heading 3'],
            'style' => $styles[$state['style']],
            'padding' => $state['padding'],
            'wrap' => $state['hyphenate'] ? 'hyphenate' : 'break-word',
            'rowLines' => $state['rowLines'],
            'borderFg' => Color::ansi(Color::GREEN),
            'headerFg' => Color::ansi(Color::WHITE),
            'headerAttrs' => 0,
            'columns' => [
                ['fg' => $yellow],
                ['fg' => $yellow],
                ['fg' => $gray, 'headerFg' => $gray, 'align' => $aligns[$state['align']]],
            ],
            'rowColors' => $state['stripes'] ? [[null, null], [null, Color::ansi(Color::BLUE)]] : [],
        ]);
        frame($c, 'tables', 's style  p pad  h hyphen  a align  r rules  z stripes  ←/→ width', 'esc: back');
        $below = 3 + $table->draw($c, 2, 3, $state['width']) + 1;
        $c->text(2, $below, sprintf(
            "style %s   padding %d   wrap %s   column 3: %s   width %d",
            $styles[$state['style']],
            $state['padding'],
            $state['hyphenate'] ? 'hyphenate' : 'break-word',
            $aligns[$state['align']],
            $state['width']
        ), Color::ansi(Color::LIGHT_CYAN));
        $c->text(2, $below + 1, "new Table(\$rows, ['headers' => [...], 'style' => 'open', 'columns' => [...]])",
            Color::ansi(Color::DARK_GRAY));

        return true;
    };
}

/** Columns: a list laid out like ls (down, then across), or rows lined up in columns. */
function demoColumns(): callable
{
    $areas = ['General chat', 'Sysop corner', 'ANSI art', 'Demoscene', 'Modems', 'Door games', 'Trade wars',
        'Retro computing', 'Amiga', 'Atari ST', 'C64', 'MS-DOS', 'Linux', 'Programming', 'Music trackers',
        'Fidonet echoes', 'Hardware', 'For sale', 'Off topic', 'Announcements', 'Help desk', 'Uploads'];
    $rows = [['Caller', 'Baud', 'Calls', 'Last on'], ['Phantom', 2400, 312, 'today'], ['Zero Cool', 14400, 87,
        'yesterday'], ['Acid Burn', 28800, 1024, '3 days ago']];
    $state = ['width' => 76, 'count' => 0, 'gap' => 2];

    return function (float $dt, array $keys, Canvas $c) use ($areas, $rows, &$state): bool {
        foreach ($keys as $k) {
            if ($k === 'esc') {
                return false;
            }
            if ($k === 'left' || $k === 'right') {
                $state['width'] = max(32, min(76, $state['width'] + ($k === 'left' ? -4 : 4)));
            } elseif (ctype_digit($k)) {
                $state['count'] = (int) $k;
            } elseif ($k === '+' || $k === '-') {
                $state['gap'] = max(0, min(6, $state['gap'] + ($k === '+' ? 1 : -1)));
            }
        }
        frame($c, 'columns', '←/→ width  1-9 columns, 0 auto  +/- gap', 'esc: back');
        $c->text(2, 3, sprintf('A list, filled down then across: width %d, %s, gap %d', $state['width'],
            $state['count'] === 0 ? 'as many columns as fit' : $state['count'] . ' columns', $state['gap']),
            Color::ansi(Color::YELLOW));
        $c->text(2, 4, str_repeat('·', $state['width']), Color::ansi(Color::DARK_GRAY));
        $lines = Columns::lines($areas, $state['width'], $state['count'] ?: null, $state['gap']);
        foreach (array_slice($lines, 0, 11) as $i => $line) {
            $c->text(2, 5 + $i, $line, Color::ansi(Color::LIGHT_CYAN));
        }
        if (count($lines) > 11) {
            $c->text(2, 16, sprintf('... and %d more lines', count($lines) - 11), Color::ansi(Color::DARK_GRAY));
        }
        $c->text(2, 17, 'Rows, each kept on its line, the cells lined up:', Color::ansi(Color::YELLOW));
        foreach (Columns::lines($rows, $state['width'], null, $state['gap']) as $i => $line) {
            $c->text(2, 18 + $i, $line, Color::ansi($i === 0 ? Color::WHITE : Color::LIGHT_GRAY));
        }

        return true;
    };
}

/** Markup: @@tags@@ in text for colors, attributes and the cursor. Each sample, then how it draws. */
function demoMarkup(Terminal $term): callable
{
    $samples = [
        ['@@fg:15@@White text, @@bg:1@@now on blue@@reset@@, and back to normal.', 1],
        ['@@bold@@bold@@/bold@@ @@underline@@underline@@reset@@ @@reverse@@reverse', 1],
        ['@@blink@@blink (SGR 5)@@/blink@@ and @@nblink@@nblink (drawn by Nitzer)', 1],
        ['@@fg:light_cyan@@name @@fg:208@@xterm @@fg:#ff00aa@@rgb@@fg:default@@ default', 1],
        ['@@fg:10@@one@@down@@two@@down@@three@@up:2@@@@right:2@@<- up 2, right 2', 3],
        ['@@fg:12@@100@@@@ sure, and @@this@@ is not a tag, so it stays text', 1],
    ];
    $markup = new Markup($term->ansi());

    return function (float $dt, array $keys, Canvas $c) use ($samples, $markup): bool {
        if ($keys !== []) {
            return false;
        }
        frame($c, 'markup', 'the markup in gray, then Markup::draw() of it');
        $y = 3;
        foreach ($samples as [$text, $rows]) {
            $c->text(2, $y, $text, Color::ansi(Color::DARK_GRAY));
            $markup->draw($c, $text, 4, $y + 1);
            $y += $rows + 2;
        }
        $c->text(2, $y, 'parse() of the first one, for write() (ESC shown as \\e):', Color::ansi(Color::YELLOW));
        $raw = str_replace("\e", '\\e', $markup->parse($samples[0][0]));
        $c->text(2, $y + 1, $raw, Color::ansi(Color::LIGHT_GRAY));

        return true;
    };
}

/**
 * Screen::save() keeps a copy of the frame, Screen::restore() puts it back and resends all of it: a "saved
 * screen" that works on any terminal. Only key presses draw here, so what is on screen stays until restored.
 */
/** What Config size [80, 25] gives: an 80x25 layout, whatever the window does (drawn on its own canvas). */
function demoFixedSize(): callable
{
    $fixed = new Canvas(80, 25);

    return function (float $dt, array $keys, Canvas $c) use ($fixed): bool {
        if ($keys !== []) {
            return false;
        }
        $c->fill(0, 0, $c->width(), $c->height(), '░', Color::ansi(Color::DARK_GRAY)); // outside the layout
        frame($fixed, 'fixed size', 'resize the window: the layout stays 80x25');
        $fixed->box(10, 6, 60, 11, 'double', Color::ansi(Color::LIGHT_CYAN));
        $gray = Color::ansi(Color::LIGHT_GRAY);
        $fixed->text(14, 8, "new Config(['size' => [80, 25]])   or   Config::bbs()", Color::ansi(Color::YELLOW));
        $fixed->text(14, 10, 'Nitzer never looks at the window: the canvas is always', $gray);
        $fixed->text(14, 11, '80x25. A bigger window leaves the rest unused (░ here);', $gray);
        $fixed->text(14, 12, 'a smaller one cuts the layout off. The right choice for', $gray);
        $fixed->text(14, 13, 'BBS doors and ANSI art that is made for 80x25.', $gray);
        $fixed->text(14, 15, sprintf('window now: %dx%d   layout: 80x25', $c->width(), $c->height()), $gray);
        for ($y = 0; $y < 25; $y++) {
            for ($x = 0; $x < 80; $x++) {
                $c->put($x, $y, ...$fixed->cell($x, $y)); // clipped to the window
            }
        }

        return true;
    };
}

/** Config size 'dynamic': the canvas follows the window, and the tick lays out again when $resized says so. */
/** A screen split by Layout; on a resize the same widgets move() to the new rectangles, keeping their state. */
function demoLayout(Config $cfg): callable
{
    $menu = new Menu(0, 0, ['General chat', 'ANSI art', 'Demoscene', 'Modems', 'Trading post', 'Sysop corner',
        'Fidonet', 'Retro games', 'Music', 'Hardware', 'Programming', 'Amiga', 'Atari', 'C64', 'PC', 'Off topic'], 1);
    $menu->hotkeys = false;
    $menu->scrollbar = new Scrollbar();
    $tree = new Tree(0, 0, 1, 1, ['Uploads' => ['demo.zip', 'tune.mod', 'logo.ans'], 'Utilities' => ['pkzip.exe',
        'arj.exe'], 'Art packs' => ['acid-96.zip', 'ice-9603.zip', 'blocktronics.zip'], 'readme.txt'], true);
    $tree->scrollbar = new Scrollbar();
    $search = new Prompt(0, 0, 'Search:', 1, 40);
    $form = new Focus([$menu, $tree, $search]);
    $rects = null;

    return function (float $dt, array $keys, Canvas $c, bool $resized = false) use (
        $cfg,
        $menu,
        $tree,
        $search,
        $form,
        &$rects
    ): bool {
        foreach ($keys as $k) {
            if ($k === 'esc') {
                return false;
            }
            $form->handle($k);
        }
        if ($resized || $rects === null) { // lay out once, and again after every resize
            [, $body] = Layout::rows([0, 0, $c->width(), $c->height()], [2, '*', 2]);
            [$left, $right] = Layout::cols($body, ['30%', '*'], 1);
            [$files, $bottom] = Layout::rows($right, ['*', 3]);
            $rects = [$left, $files, $bottom];
            $menu->move(...Layout::inset($left));
            $tree->move(...Layout::inset($files));
            $search->move(...Layout::inset($bottom));
        }
        frame($c, 'layout', 'tab: next  resize the window: the same widgets move', 'esc: back');
        $titles = ['message areas', 'files', 'search'];
        foreach ($rects as $i => [$x, $y, $w, $h]) {
            $c->box($x, $y, $w, $h, 'single', Color::ansi(Color::CYAN), null, 0, $titles[$i]);
        }
        $form->draw($c);
        mouseHint($c, 'click a pane to focus it  wheel: move  drag a scrollbar');
        $note = sprintf('%dx%d%s', $c->width(), $c->height(), $cfg->size() !== null ? ' (fixed: run without size=)' : '');
        $c->text($c->width() - Text::width($note) - 2, 0, $note, Color::ansi(Color::DARK_GRAY));

        return true;
    };
}

function demoDynamicSize(Config $cfg): callable
{
    $resizes = 0;
    $box = [0, 0, 0, 0];

    return function (float $dt, array $keys, Canvas $c, bool $resized = false) use ($cfg, &$resizes, &$box): bool {
        if ($keys !== []) {
            return false;
        }
        if ($resized || $box === [0, 0, 0, 0]) { // place things once, and again after every resize
            $resizes += $resized ? 1 : 0;
            $w = min(64, $c->width() - 4);
            $box = [intdiv($c->width() - $w, 2), max(2, intdiv($c->height() - 12, 2)), $w, 12];
        }
        frame($c, 'dynamic size', 'resize the window: everything is placed again');
        $c->box(0, 2, $c->width(), $c->height() - 3, 'single', Color::ansi(Color::DARK_GRAY)); // the whole canvas
        [$x, $y, $w, $h] = $box;
        $c->box($x, $y, $w, $h, 'double', Color::ansi(Color::LIGHT_GREEN));
        $gray = Color::ansi(Color::LIGHT_GRAY);
        $lines = [
            ["new Config(['size' => 'dynamic'])   (the default)", Color::ansi(Color::YELLOW)],
            ['', $gray],
            ['The canvas follows the window: SIGWINCH on a tty, NAWS on', $gray],
            ['telnet. Loop hands the tick $resized = true once, and this', $gray],
            ['screen centers its box again from the canvas size.', $gray],
            ['', $gray],
            [sprintf('window: %dx%d   resizes seen: %d', $c->width(), $c->height(), $resizes), Color::ansi(Color::WHITE)],
        ];
        if ($cfg->size() !== null) {
            $lines[] = ['(started with a fixed size: run without size= to try it)', Color::ansi(Color::LIGHT_RED)];
        }
        foreach ($lines as $i => [$text, $fg]) {
            $c->text($x + intdiv($w - Text::width($text), 2), $y + 2 + $i, $text, $fg);
        }

        return true;
    };
}

function demoSaveRestore(Screen $screen): callable
{
    $saved = null;
    $scene = 0;
    $status = function (Canvas $c, string $text): void {
        $c->fill(2, 21, 76, 1, ' ');
        $c->text(2, 21, $text, Color::ansi(Color::LIGHT_GREEN));
    };
    $draw = function (Canvas $c) use (&$scene): void {
        $scene++;
        frame($c, 'save/restore screen', 'n: new scene  s: save  r: restore', 'esc: back');
        mt_srand($scene);
        for ($i = 0; $i < 140; $i++) {
            $c->put(mt_rand(2, 77), mt_rand(3, 19), ['*', '+', '.', '·', '°'][mt_rand(0, 4)], Color::ansi(mt_rand(1, 15)));
        }
        $w = 30;
        $c->box(25, 9, $w, 5, 'double', Color::ansi(Color::WHITE), Color::ansi(Color::BLUE));
        $c->fill(26, 10, $w - 2, 3, ' ', null, Color::ansi(Color::BLUE));
        $label = sprintf('Scene %d', $scene);
        $c->text(25 + intdiv($w - strlen($label), 2), 11, $label, Color::ansi(Color::YELLOW), Color::ansi(Color::BLUE));
    };

    return function (float $dt, array $keys, Canvas $c) use ($screen, &$saved, &$scene, $draw, $status): bool {
        if ($scene === 0) {
            $draw($c);
            $status($c, 's saves this screen; n draws another; r brings the saved one back.');
        }
        foreach ($keys as $k) {
            if ($k === 'esc') {
                return false;
            }
            if ($k === 'n') {
                $draw($c);
                $status($c, $saved === null ? 'Nothing saved yet.' : 'A new scene. r brings the saved one back.');
            } elseif ($k === 's') {
                $status($c, sprintf('Saved scene %d with Screen::save().', $scene));
                $saved = $screen->save();
            } elseif ($k === 'r' && $saved !== null) {
                $screen->restore($saved); // resends every cell, whatever is on screen now
                $status($c, 'Restored with Screen::restore(): the whole frame was sent again.');
            }
        }

        return true;
    };
}

/** A tree view: browse a multidimensional array on the left; the same kind of array drawn static on the right. */
function demoTree(): callable
{
    $areas = [
        'Message bases' => ['Local' => ['General chat', 'Sysop corner'], 'Fidonet' => ['ANSI art', 'Demoscene',
            'Modems']],
        'File areas' => ['Uploads' => ['demo.zip', 'tune.mod', 'logo.ans'], 'Utilities' => ['pkzip.exe',
            'arj.exe', 'readme.txt'], 'readme.txt'],
        'Door games' => ['Trade Wars 2002', 'Legend of the Red Dragon', 'Usurper'],
        'Bulletins',
        'Log off',
    ];
    $tree = new Tree(4, 4, 34, 15, $areas);
    $tree->scrollbar = new Scrollbar(); // shows its thumb once the open branches take more than 15 rows
    $static = new Tree(44, 4, 34, 15, ['Nitzer' => ['src' => ['Widget' => ['Tree.php', 'Menu.php'], 'Ansi.php',
        'Canvas.php'], 'examples' => ['showcase.php'], 'README.md']], true);
    $static->active = false; // never handed a key: a static tree, fully open
    $said = 'right opens, left closes, enter picks a leaf.';

    return function (float $dt, array $keys, Canvas $c) use ($tree, $static, &$said): bool {
        foreach ($keys as $k) {
            if ($k === 'esc') {
                return false;
            }
            if ($k === 'a') {
                $tree->guides = $static->guides = $tree->guides === Tree::UTF8 ? Tree::ASCII : Tree::UTF8;
            } elseif ($tree->handle($k)) {
                $said = sprintf('Picked: %s   selectedId(): %s', implode(' / ', $tree->selected()),
                    json_encode($tree->selectedId(), JSON_UNESCAPED_UNICODE));
            }
        }
        frame($c, 'tree view', 'arrows: move, open, close  enter: pick  a: ascii/utf-8', 'esc: back');
        $c->text(4, 3, 'Browse it', Color::ansi(Color::LIGHT_CYAN));
        $c->text(44, 3, 'Static, fully open', Color::ansi(Color::LIGHT_CYAN));
        $tree->draw($c);
        $static->draw($c);
        $c->text(4, 20, 'At: ' . implode(' / ', $tree->selected()), Color::ansi(Color::LIGHT_GRAY));
        $c->text(4, 21, $said, Color::ansi(Color::LIGHT_GREEN));
        mouseHint($c, 'click ▸ or ▾: open/close  a row, then again: pick  drag the scrollbar');

        return true;
    };
}

/** A message editor: ctrl-d saves it and moves the focus to the options below it; tab switches back. */
function demoTextArea(): callable
{
    $area = new TextArea(4, 4, 60, 8, 'ctrl-d', "Dear sysop,\n\n");
    $options = new Choices(4, 14, ['Post anonymously', 'Email me the replies'], true, ...Choices::UTF8_BOX);
    $editing = true;
    $saved = '';

    return function (float $dt, array $keys, Canvas $c) use ($area, $options, &$editing, &$saved): bool {
        foreach ($keys as $k) {
            if ($k === 'esc') {
                return false;
            }
            $hit = clicked($k, [$area, $options]);
            $editing = $hit === null ? $editing : $hit === 0;
            if ($k === 'tab') {
                $editing = !$editing;
            } elseif ($editing && $area->handle($k)) {
                $text = $area->text();
                $saved = sprintf(
                    'Saved: %d lines, %d characters. The focus moved to the options.',
                    substr_count($text, "\n") + 1,
                    (int) preg_match_all('/./su', $text)
                );
                $editing = false;
            } elseif (!$editing) {
                $options->handle($k);
            }
        }
        $area->active = $editing;
        $options->active = !$editing;
        frame($c, 'multiline', 'ctrl-d: save and move on  tab: switch field  space: tick an option', 'esc: back');
        $c->text(4, 3, 'Message', Color::ansi(Color::LIGHT_CYAN));
        $area->draw($c);
        $c->text(4, 13, 'Options', Color::ansi(Color::LIGHT_CYAN));
        $options->draw($c);
        $c->text(4, 17, $saved, Color::ansi(Color::LIGHT_GREEN));
        $c->text(4, 19, 'Paste works (xterm-type terminals): typed at the cursor, line breaks and all.',
            Color::ansi(Color::DARK_GRAY));
        $c->text(4, 20, 'Undo: ctrl-/ (a word at a time), redo: ctrl-y. Over telnet ctrl-z undoes too;',
            Color::ansi(Color::DARK_GRAY));
        $c->text(4, 21, 'in a local terminal ctrl-z would suspend the process.', Color::ansi(Color::DARK_GRAY));
        mouseHint($c, 'click in the text to put the cursor there, or on an option to tick it');

        return true;
    };
}

/** Three groups of checkboxes or radio buttons: the ascii and utf-8 formats, and one with its own characters. */
function demoChoices(bool $multiple): callable
{
    $items = $multiple
        ? ['ANSI graphics', 'Hot keys', 'Expert mode', 'New mail scan']
        : ['300 baud', '2400 baud', '9600 baud', '14400 baud'];
    $custom = $multiple ? ['<', '>', '-', '*'] : ['{', '}', '·', '♦'];
    $groups = [
        [$multiple ? 'ascii (the default)' : 'ascii', new Choices(4, 5, $items, $multiple, ...($multiple
            ? Choices::ASCII_BOX : Choices::ASCII_RADIO))],
        ['utf-8', new Choices(28, 5, $items, $multiple, ...($multiple ? Choices::UTF8_BOX : Choices::UTF8_RADIO))],
        [sprintf("custom: '%s' '%s' '%s' '%s'", ...$custom), new Choices(52, 5, $items, $multiple, ...$custom)],
    ];
    $mine = $groups[2][1];
    $mine->leftFg = $mine->rightFg = Color::ansi(Color::LIGHT_MAGENTA);
    $mine->offFg = Color::ansi(Color::DARK_GRAY);
    $mine->onFg = Color::ansi(Color::YELLOW);
    $mine->labelFg = Color::ansi(Color::LIGHT_CYAN);
    $mine->focusBg = Color::ansi(Color::MAGENTA);
    $focus = 0;

    return function (float $dt, array $keys, Canvas $c) use ($groups, $items, $multiple, &$focus): bool {
        foreach ($keys as $k) {
            if ($k === 'esc') {
                return false;
            }
            $focus = clicked($k, array_column($groups, 1)) ?? $focus;
            if ($k === 'tab' || $k === 'right' || $k === 'left') {
                $focus = ($focus + ($k === 'left' ? 2 : 1)) % 3;
            } else {
                $groups[$focus][1]->handle($k);
            }
        }
        $note = 'up/down move  space/enter ' . ($multiple ? 'toggle' : 'pick') . '  tab, left/right: next group';
        frame($c, $multiple ? 'checkboxes' : 'radio buttons', $note, 'esc: back');
        foreach ($groups as $i => [$title, $choices]) {
            $choices->active = $i === $focus;
            $c->text($i * 24 + 4, 3, $title, Color::ansi($i === $focus ? Color::YELLOW : Color::DARK_GRAY));
            $choices->draw($c);
        }
        $on = array_map(function (int $i) use ($items): string {
            return $items[$i];
        }, $groups[$focus][1]->checked());
        $c->text(4, 11, 'On: ' . ($on === [] ? '(none)' : implode(', ', $on)), Color::ansi(Color::LIGHT_GREEN));
        mouseHint($c, 'click an item in any group to ' . ($multiple ? 'toggle' : 'pick') . ' it');

        return true;
    };
}

/**
 * Console's cursor control on a live screen. The page never changes after the first paint, so Screen::flush()
 * sends nothing and the cursor stays wherever the keys put it.
 */
function demoCursor(Terminal $term, Screen $screen): callable
{
    $con = new Console($term);
    $visible = true;
    $started = false;
    // key => [method, its arguments, what to show, the sequence it sends]
    $keymap = [
        'up' => ['up', [], 'up()', 'ESC[1A'],
        'down' => ['down', [], 'down()', 'ESC[1B'],
        'left' => ['left', [], 'left()', 'ESC[1D'],
        'right' => ['right', [], 'right()', 'ESC[1C'],
        'home' => ['bol', [], 'bol()', 'CR'],
        'end' => ['eol', [], 'eol()', 'CR ESC[999C'],
        '1' => ['ctl', [], 'ctl()', 'ESC[1;1H'],
        '2' => ['ctr', [], 'ctr()', 'ESC[1;999H'],
        '3' => ['cbl', [], 'cbl()', 'ESC[999;1H'],
        '4' => ['cbr', [], 'cbr()', 'ESC[999;999H'],
        'l' => ['locate', [12, 40], 'locate(12, 40)', 'ESC[12;40H'],
        's' => ['saveDec', [], 'saveDec()', 'ESC 7'],
        'r' => ['restoreDec', [], 'restoreDec()', 'ESC 8'],
        'S' => ['saveSco', [], 'saveSco()', 'ESC[s'],
        'R' => ['restoreSco', [], 'restoreSco()', 'ESC[u'],
        'h' => [null, [], 'hideCursor() / showCursor()', 'ESC[?25l / ESC[?25h'],
    ];

    return function (float $dt, array $keys, Canvas $c) use ($con, $screen, $keymap, &$visible, &$started): bool {
        frame($c, 'cursor control', 'move the cursor with the keys below', 'esc: back');
        $row = 3;
        foreach ($keymap as $key => [, , $call, $seq]) {
            $c->text(4, $row, str_pad((string) $key, 7), Color::ansi(Color::YELLOW));
            $c->text(12, $row, str_pad($call, 30), Color::ansi(Color::LIGHT_GRAY));
            $c->text(42, $row++, $seq, Color::ansi(Color::DARK_GRAY));
        }
        $note = 'Save with s, move, restore with r. S and R are the SCO pair, kept separately.';
        $c->text(4, $row + 1, $note, Color::ansi(Color::DARK_GRAY));
        if (!$started) {
            $screen->flush(); // paint now, so the cursor moves below come after it
            $con->locate(12, 40)->showCursor();
            $started = true;
        }
        foreach ($keys as $k) {
            if ($k === 'esc') {
                $con->hideCursor(); // the rest of the showcase runs without it

                return false;
            }
            if ($k === 'h') {
                $visible = !$visible;
                $visible ? $con->showCursor() : $con->hideCursor();
            } elseif (isset($keymap[$k])) {
                [$method, $args] = $keymap[$k];
                $con->$method(...$args);
            }
        }

        return true;
    };
}

/** The Nitzer logo, centered, for two seconds. */
function demoIntro(): callable
{
    $canvas = Art::load(__DIR__ . '/art/nitzer.ans')->canvas();
    $shown = 0.0;

    return function (float $dt, array $keys, Canvas $c) use ($canvas, &$shown): bool {
        $shown += $dt;
        $c->clear();
        $left = max(0, intdiv($c->width() - $canvas->width(), 2));
        $top = max(0, intdiv($c->height() - $canvas->height(), 2));
        for ($y = 0; $y < $canvas->height(); $y++) {
            for ($x = 0; $x < $canvas->width(); $x++) {
                [$ch, $fg, $bg, $attrs] = $canvas->cell($x, $y);
                $c->put($left + $x, $top + $y, $ch, $fg, $bg, $attrs);
            }
        }

        return $shown < 2.0;
    };
}

/** A text file in a centered 60x15 window, or full screen (f). The text is wrapped to whichever width is shown, or (w) not, and scrolls sideways. */
function demoText(string $file): callable
{
    $bytes = (string) file_get_contents(__DIR__ . '/art/' . $file);
    $full = false;
    $wrap = true;
    $pager = null;
    $lines = 0;

    return function (float $dt, array $keys, Canvas $c) use ($bytes, &$full, &$wrap, &$pager, &$lines): bool {
        foreach ($keys as $k) {
            if ($k === 'esc' && !$full) {
                return false;
            }
            if ($k === 'f' || $k === 'esc') {
                $full = !$full;
                $pager = null; // rewrap for the new width
            } elseif ($k === 'w') {
                $wrap = !$wrap;
                $pager = null;
            } elseif ($pager !== null) {
                $pager->handle($k);
            }
        }
        [$w, $h] = $full ? [$c->width(), $c->height()] : [min(60, $c->width() - 2), min(15, $c->height() - 5)];
        $x = $full ? 0 : intdiv($c->width() - $w, 2);
        $y = $full ? 0 : 3;
        if ($pager === null) {
            $canvas = Art::fit($bytes, $w - 1, $wrap)->canvas(); // the last column is the scrollbar's
            $lines = $canvas->height();
            $pager = new Pager($canvas, $x, $y, $full ? null : $w, $full ? null : $h);
            $pager->scrollbar = new Scrollbar();
        }
        if ($full) {
            $c->clear();
        } else {
            $note = sprintf(
                'row %d/%d  col %d  arrows pgup/dn home/end  f: full  w: wrap',
                $pager->top() + 1,
                $lines,
                $pager->left() + 1
            );
            frame($c, 'text file', $note, 'esc: back');
            $c->box($x - 1, $y - 1, $w + 2, $h + 2, 'single', Color::ansi(Color::DARK_GRAY));
            $c->text($x - 1, $y + $h + 2, 'Mouse: the wheel scrolls; click or drag the scrollbar to jump.', Color::ansi(Color::DARK_GRAY));
            $c->text($x - 1, $y + $h + 3, '(Only if your terminal reports the mouse.)', Color::ansi(Color::DARK_GRAY));
        }
        $pager->draw($c);

        return true;
    };
}

/** The art centered; with a column to spare (a window wider than the art) a scrollbar right of it. */
function artPager(Art $art, Canvas $c, int $h): Pager
{
    $w = $art->canvas()->width();
    $bar = $c->width() > $w ? 1 : 0;
    $pager = new Pager($art->canvas(), max(0, intdiv($c->width() - $w - $bar, 2)), 2, $w + $bar, $h);
    $pager->scrollbar = $bar ? new Scrollbar() : null;

    return $pager;
}

function demoArt(string $file): callable
{
    $bytes = (string) file_get_contents(__DIR__ . '/art/' . $file);
    $art = Art::parse($bytes);
    $ice = $art->ice(); // what the file's SAUCE record says; i flips it
    $pager = null;

    return function (float $dt, array $keys, Canvas $c) use ($bytes, &$ice, &$art, &$pager): bool {
        $h = $c->height() - 3;
        if ($pager === null) {
            $pager = artPager($art, $c, $h);
        }
        foreach ($keys as $k) {
            if ($k === 'esc') {
                return false;
            }
            if ($k === 'i') {
                $ice = !$ice;
                $top = $pager->top();
                $art = Art::parse($bytes, null, $ice);
                $pager = artPager($art, $c, $h);
                $pager->scrollTo($top);
            }
            $pager->handle($k);
        }
        $mouse = $pager->scrollbar ? 'mouse: wheel, drag the bar' : 'mouse: the wheel';  // a bar only when wider than the art
        frame($c, 'ANSI art', 'arrows  pgup/pgdn  home/end  i: iCE  ' . $mouse, 'esc: back');
        $pager->draw($c);
        $s = $art->sauce();
        $c->text(
            $c->width() - 40,
            0,
            sprintf('%s   iCE %s   row %d/%d', $s['title'] ?? '', $ice ? 'on ' : 'off', $pager->top() + 1, $art->canvas()->height()),
            Color::ansi(Color::DARK_GRAY)
        );

        return true;
    };
}

function demoWindows(): callable
{
    $dialogs = [
        '1' => ['Notice', 'The line dropped. Try calling back later.', ['OK']],
        '2' => ['Confirm', 'Delete all of your messages? This cannot be undone.', ['Yes', 'No']],
        '3' => ['Transfer', 'Choose a protocol for the download.', ['Zmodem', 'Xmodem', 'Ymodem', 'Cancel']],
    ];
    $box = null;
    $buttons = [];
    $said = 'Press 1, 2 or 3 to open a dialog.';

    return function (float $dt, array $keys, Canvas $c) use ($dialogs, &$box, &$buttons, &$said): bool {
        foreach ($keys as $k) {
            if ($box !== null) {
                $r = $box->handle($k);
                if ($r !== null) {
                    $said = $r === -1 ? 'Cancelled with esc.' : 'You chose: ' . $buttons[$r];
                    $box = null;
                }
            } elseif ($k === 'esc') {
                return false;
            } elseif (isset($dialogs[$k])) {
                [$title, $message, $buttons] = $dialogs[$k];
                $box = new MessageBox($title, $message, $buttons);
            }
        }
        frame($c, 'message boxes', '1, 2, 3: open a dialog  left/right/tab/enter, or a first letter', 'esc: back');
        $c->fill(0, 2, $c->width(), $c->height() - 4, '░', Color::ansi(Color::BLUE), Color::ansi(Color::BLACK));
        $c->text(4, 3, $said, Color::ansi(Color::YELLOW), Color::ansi(Color::BLACK));
        mouseHint($c, 'click a button in the dialog');
        if ($box !== null) {
            $box->draw($c);
        }

        return true;
    };
}

parse_str(implode('&', array_slice($argv, 1)), $opts);
if (isset($opts['ice'])) {
    $opts['ice'] = $opts['ice'] === '1';
}
$opts['mouse'] = ($opts['mouse'] ?? '1') === '1'; // on unless mouse=0: the wheel scrolls every menu here
$cfg = new Config($opts);
$term = new Terminal($cfg);
$term->enter();
$cfg = $term->config(); // on telnet, what the client said it is decided the 'auto' options
$term->title('Nitzer showcase'); // xterm-type terminals; leave() puts the old title back
$screen = new Screen($term);

// label (distinct first letters: they are the menu hotkeys), description, factory (null = quit)
$effects = [
    ['Markup', '@@tags@@ in text: @@fg:15@@ colors (DOS numbers, names, xterm, #rrggbb), attributes, reset, '
        . 'clear and the cursor. parse() gives the string, draw() puts it on a Canvas.', function () use ($term) {
            return demoMarkup($term);
        }],
    ['Typewriter', 'Text at modem speed, 110 to 9600 baud, with a plain or a shiny cursor (1 to 3 characters wide).',
        'demoTypewriter'],
    ['Shimmer', 'A highlight sweeping along text: any number of colors from brightest to darkest, three speeds, '
        . 'either direction, looping or one pass.', 'demoShimmer'],
    ['Pulse', 'The whole text flashes through a list of colors and back to its own, with a pause between '
        . 'flashes. Three speeds, looping or once.', 'demoPulse'],
    ['Fade in/out', 'Text steps out of the background through a list of colors, or back into it. '
        . 'FadeIn and FadeOut take a background color and three speeds.', 'demoFade'],
];
$viewer = [
    ['JSON and a log', 'A sysop log that keeps coming and wraps, and a JSON document pretty printed in colors, '
        . 'each in a LogView you can scroll back.', function () use (&$loop) {
            return demoLogJson($loop);
        }],
    ['Sample', 'A small piece made for Nitzer: block shading, cursor forward, iCE colors, and enough rows to scroll '
        . '(examples/art/make-sample.php writes it).', function () {
            return demoArt('sample.ans');
    }],
    ['Long + ICE', 'TDC22 by VileR: 200 rows with iCE colors. Press i to see it without iCE.', function () {
        return demoArt('viler-tdc22.ans');
    }],
    ['Text file', 'Plain UTF-8 text, wrapped to a 60x15 window or (f) the full screen at any terminal size, or (w) unwrapped, '
        . 'scrolling left and right. '
        . 'Page keys work in both the VT (ESC[5~) and the ANSI-BBS (ESC[V) form.', function () {
            return demoText('sample.txt');
    }],
];
$menus = [
    ['Menu bar', 'A row of menu labels with a highlight that moves between them: padded labels, gaps, any colors.',
        'demoMenuBar'],
    ['Dropdown menus', 'Menus that fold out: open a label for its submenu, with separators, hotkeys, a shadow '
        . 'and a choice of frame styles and colors.', 'demoDropdown'],
    ['Lightbar', 'The standard (vertical) lightbar: arrows, paging, first-letter hotkeys, scrolling.', 'demoLightbar'],
    ['Horizontal lightbar', 'Strings next to each other; the background changes as you move between them. '
        . 'Takes a color, a background, an active color and an active background.', 'demoHLightbar'],
    ['Tree view', 'A multidimensional array as a tree: open and close branches, pick a leaf. Or drawn static, '
        . 'every branch open.', 'demoTree'],
    ['Search a list', 'A long list with a search line: typing narrows it, fuzzy like fzf, best matches first.',
        'demoSearch'],
];
$inputs = [
    ['Sign-up form', 'Fields, choices and buttons in one Focus: tab moves through all of them, groups and single widgets '
        . 'can be disabled (skipped and dimmed), and buttons report back.', 'demoForm'],
    ['Dropdown and combo box', 'Pick from a list that opens under the field; the combo box narrows it as you '
        . 'type, or takes a value of its own. Long lists scroll, with a scrollbar.', 'demoDropdowns'],
    ['Pick a date', 'A month calendar that opens under the field: a date() format, or a locale for the names, '
        . 'the first day of the week and the date format.', 'demoDates'],
    ['Numbers', 'A number field that steps with the arrows or takes typed digits, and sliders.', 'demoNumbers'],
    ['Tabs', 'A row of tabs over pages you draw yourself.', 'demoTabs'],
    ['Browse files', 'Directories and files, filtered by a pattern, and never above the directory it is rooted in.',
        'demoFiles'],
    ['Wheel and clicks', 'The mouse: a click is a key with its column and row, the wheel is up and down, and a button '
        . 'and a box answer clicks.', function () use ($term) {
            return demoMouse($term);
        }],
    ['Line input', 'One line with editing keys, a blinking cursor and a masked password field.', 'demoPrompt'],
    ['Formatted fields', 'Fields with a mask: they take only what fits and add the punctuation themselves. Phone, '
        . 'date, time, IP address, card number, or a mask of your own.', 'demoMasked'],
    ['Allowed characters', 'Letters only, digits only, letters and digits, or a pattern of your own; fixed or '
        . 'any length. Any other key is dropped before it is drawn.', 'demoAllowed'],
    ['Multiline', 'A text area that scrolls both ways. A save key of your choice (ctrl-d here) hands the text over '
        . 'and moves the focus on.', 'demoTextArea'],
    ['Checkboxes', 'Any number on. [X] ascii, ☐/☑ utf-8, or your own borders and markers, each in its own color.',
        function () {
            return demoChoices(true);
        }],
    ['Radio buttons', 'Exactly one on. (∙) ascii, ○/◉ utf-8, or your own borders and markers, each in its own color.',
        function () {
            return demoChoices(false);
        }],
];
$colors = [
    ['ANSI colors', 'The classic 16 colors as foreground and background, numbered in DOS order. In the ansi '
        . 'profile bright backgrounds clamp to the dark ones, unless iCE is on.', function () use ($cfg) {
            return demoPage(function (Canvas $c) use ($cfg) {
                pageSixteen($c, $cfg);
            });
    }],
    ['Deep color', 'xterm-256 and truecolor, requested exactly and shown with whatever the profile allows '
        . '(nearest of the 16 on ansi).', function () use ($cfg) {
            return demoPage(function (Canvas $c) use ($cfg) {
                pageDeep($c, $cfg);
            });
    }],    ['Themes', 'One set of colors for many widgets: Theme::borland(), one of your own, and back to the '
        . 'widgets\' own colors.', 'demoThemes'],
];
$redraw = [
    ['Plasma', 'Plasma and a bouncing window through Screen::flush(), which only sends changed cells.',
        'demoMotion'],
    ['Fixed size', 'Config size [80, 25]: the layout stays 80x25 whatever the window does, like a BBS door.',
        'demoFixedSize'],
    ['Dynamic size', 'Config size \'dynamic\' (the default): the canvas follows the window, and the screen lays '
        . 'itself out again when the tick gets $resized.', function () use ($cfg) {
            return demoDynamicSize($cfg);
        }],
    ['Layout', 'Layout::rows() and cols() split the screen; after a resize the same widgets move() to the new '
        . 'places, keeping their state.', function () use ($cfg) {
            return demoLayout($cfg);
        }],
    ['Save/restore screen', 'Screen::save() keeps a copy of the frame and Screen::restore() resends it: a '
        . 'saved screen on any terminal, BBS ones too.', function () use ($screen) {
            return demoSaveRestore($screen);
        }],
];
$grids = [
    ['Tables', 'Optional headings, padding, wrapping (break-word or hyphenate), alignment, and colors for '
        . 'headings, borders, columns and rows.', 'demoTables'],
    ['Columns', 'A list laid out in as many columns as fit (or as many as you say), filled down then across; '
        . 'or rows of cells lined up.', 'demoColumns'],
    ['Bar charts and sparklines', 'Sparklines, bar charts and column charts in eighths of a cell, as strings to '
        . 'draw or print. UTF-8 only.', function () use ($cfg) {
            return demoCharts($cfg);
        }],
];
$progress = [
    ['Progress bar (simple)', 'Width, value and max; the track and the fill each take a foreground, a background '
        . 'and a character.', function () {
            return demoProgress('progress bar (simple)', simpleBars(), ['new ProgressBar(x, y, width, value, max,',
                'trackFg, trackBg, trackChar, fillFg, fillBg, fillChar)']);
        }],
    ['Progress bar (half step)', 'Grows half a cell at a time with █ and ▌. The usual values without the '
        . 'characters; the track color shows as a background in the edge cell.', function () {
            return demoProgress('progress bar (half step)', halfStepBars(), ['new HalfStepProgressBar(x, y, width,',
                'value, max, trackFg, trackBg, fillFg, fillBg)']);
        }],
];
$newer = [
    ['Emoji and CJK', 'Wide characters (CJK, emoji, flags) and accents, measured in cells: boxes, menus and '
        . 'cut text stay lined up.', function () use ($cfg) {
            return demoWide($cfg);
    }],
    ['Hyperlinks and clipboard', 'Clickable links and copying to the clipboard (OSC 8 and 52), where the terminal '
        . 'does them.', function () use ($term, $cfg) {
            return demoLinks($term, $cfg);
        }],
];
$demos = [
    [Menu::heading('Basics')],
    ['Colors', 'The 16 ANSI colors, xterm-256 and truecolor, each shown with what the profile allows, and themes.',
        function () use ($cfg, $colors) {
            return demoMenu('colors', $colors, $cfg, false);
        }],
    ['Attributes', 'Bold, underline, reverse and two kinds of blink: drawn by Nitzer like DOS, and the '
        . 'terminal\'s own SGR 5.', function () use ($cfg) {
            return demoPage(function (Canvas $c) use ($cfg) {
                pageAttrs($c, $cfg);
            });
    }],
    ['Newer terminals', 'What xterm-type terminals add: wide characters (CJK, emoji), clickable links and '
        . 'copying to the clipboard.', function () use ($cfg, $newer) {
            return demoMenu('newer terminals', $newer, $cfg, false);
    }],
    ['Input', 'Fields to fill in: forms, line input, dropdowns, dates, numbers, tabs, files, multiline text, '
        . 'checkboxes and radio buttons.',
        function () use ($cfg, $inputs) {
            return demoMenu('input', $inputs, $cfg, false);
        }],
    [Menu::heading('Utility')],
    ['Locate cursor', 'Cursor control: move the real cursor with ANSI sequences. Up/down/left/right, line ends, '
        . 'corners, locate, DEC and SCO save/restore, hide and show.', function () use ($term, $screen) {
            return demoCursor($term, $screen);
    }],
    ['Menus', 'Menu bars, menus that fold out into submenus, lightbars, vertical and horizontal, and a list '
        . 'to search.',
        function () use ($cfg, $menus) {
            return demoMenu('menus', $menus, $cfg, false);
        }],
    ['Boxes', 'Five border styles, including block characters and Borland Turbo Vision, with live controls for '
        . 'border, box, text and shadow colors.', 'demoBoxes'],
    ['Grids', 'Tables with headings, borders, wrapping and colors, plain columns like ls, and charts.',
        function () use ($cfg, $grids) {
            return demoMenu('grids', $grids, $cfg, false);
        }],
    ['Progress bars', 'Bars that fill up: width, value and max, with the colors and characters of the track and '
        . 'the fill.', function () use ($cfg, $progress) {
            return demoMenu('progress bars', $progress, $cfg, false);
    }],
    ['Windows', 'Message boxes with drop shadows and buttons.', 'demoWindows'],
    ['Viewer', 'Loads ANSI art (CP437 bytes, SAUCE record, iCE colors), any text file, a log or JSON and scrolls '
        . 'it: with the keys, or the mouse wheel and the scrollbar where the terminal reports the mouse.',
        function () use ($cfg, $viewer) {
            return demoMenu('viewer', $viewer, $cfg, false);
        }],
    ['Redraw', 'Screen::flush(), which only sends changed cells, fixed and dynamic sizes, layouts, and saving and '
        . 'restoring a whole screen.',
        function () use ($cfg, $redraw) {
            return demoMenu('redraw', $redraw, $cfg, false);
        }],
    [Menu::heading('Eyecandy')],
    ['Text effects', 'Typewriter, shimmer, pulse and fades: effects that animate the color of a text.',
        function () use ($cfg, $effects) {
            return demoMenu('text effects', $effects, $cfg, false);
        }],
    ['Spinners', 'Waiting indicators: one cell looping through its characters. ASCIISpin, Block, Flip and '
        . 'Star2 in ascii, Dots, Arc and ArcQuadrants in utf-8, each with colors and an interval.', 'demoSpinners'],
    ['Quit', 'Restore the terminal and leave.', null],
];

$input = $term->input();
$loop = new Loop($screen, $input, 30);
try {
    $loop->run(idleWarning($input, demoIntro()));
    $loop->run(idleWarning($input, mouseSwitch($term, demoMenu('showcase', $demos, $cfg, true, $term))));
    $term->leave();
} catch (IdleTimeout $e) { // idle=N and no key for N seconds: what a BBS door does
    $term->leave();
    echo "\nLogged off: no key for " . $cfg->idle() . " seconds.\n";
}
