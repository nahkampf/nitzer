<p align="center"><img src="docs/nitzer.png" alt="NITZER: That Total Terminal" width="565"></p>

# Nitzer

Oldschool BBS-style text-mode interfaces and effects for PHP: ANSI art, lightbar menus, input fields, tables, progress bars, spinners and color effects. Supports a selection of ANSI.SYS-style sequences as well as modern xterm in 16, 256 or truecolor.

Changelog in [CHANGELOG.md](./CHANGELOG.md).
```
composer require nahkampf/nitzer
```

### Requirements

- PHP 7.1 or newer. No PHP extensions are needed for line output (`Console`). Supporting as far back as 7.1 was a deliberate choice.
- Full screen (keypresses as they are typed) needs a way to put the terminal in raw mode:
  - the `stty` command, run through `shell_exec()` (any Unix-like system: Linux, macOS, BSD, WSL). This is the
    default; `stty` also reports the terminal size. `shell_exec` must not be in `disable_functions`.
  - or, when there is no `stty`, **ext-readline**, used only to switch the mode (keys are always read
    straight from STDIN). Force it with `'input' => 'readline'` in the Config.

  Without either, `Terminal::enter()` throws a `RuntimeException`. On a network connection (telnet or raw,
  see [Running over a connection](#running-over-a-connection)) neither is needed.
- Optional: **ext-pcntl**, so that Ctrl-C and SIGTERM restore the terminal before the program exits.
- __NOTE:__ As of writing this will not work on (non WSL) windows machines, as stty is not available and the windows version of PHP relies on a feature-incomplete Readline.

To see everything working, run the showcase in a terminal:

```
php examples/showcase.php                      # auto-detects the terminal
php examples/showcase.php terminal=ansi ice=1  # the BBS look: 16 colors, iCE backgrounds
php examples/serve.php                         # the showcase over telnet, on port 2323
```

## Contents

- [Two ways to draw](#two-ways-to-draw)
- [Configuration](#configuration)
- [Colors](#colors) and [attributes](#attributes)
- [Line output: Console](#line-output-console)
  - [Cursor control](#cursor-control), [screen](#screen-save-restore-and-clear), [tables](#tables),
    [columns](#columns), [trees](#trees), [progress bars](#progress-bar-console), [charts](#charts),
    [links and the clipboard](#links-and-the-clipboard), [window title](#window-title), [JSON](#json)
- [Markup](#markup)
- [Full screen: Terminal, Screen, Canvas, Loop, Input](#full-screen), [over telnet and other connections](#running-over-a-connection)
- [Widgets](#widgets), [layout and move()](#layout-and-move), [themes](#themes)
  - [Menus](#menus): lightbar, horizontal lightbar, menu bar, tree view, tabs, search list
  - [Input](#input-fields): line input, formatted fields, multiline, checkboxes and radio buttons, numbers and
    sliders, validation
  - [Pickers](#pickers): dropdown and combo box, date picker, file picker
  - [Scrollbars](#scrollbars) for menus, lists, trees and the pager
  - [Forms](#forms-focus-and-button): focus, tab order, groups, disabled widgets, buttons
  - [Progress bars](#progress-bars), [spinners](#spinners), [message boxes](#message-boxes),
    [log view](#log-view-logview), [pager](#pager-and-ansi-art)
- [Effects](#effects)
- [ANSI art](#pager-and-ansi-art)
- [Text helpers](#text-helpers)
- [Testing: Headless](#testing-headless)

## Two ways to draw

Nitzer has two ways of putting things on the screen; pick the one that fits the program.

**Line output** (`Console`) prints line after line, like `echo` with colors, tables and progress bars. Use it
for command-line tools and scripts. Nothing needs to be set up.

```php
use Nitzer\Color;
use Nitzer\Console;

$c = new Console();
$c->out('Hello, caller!', Color::ansi(Color::YELLOW))
  ->line()
  ->table([['Phantom', 2400], ['Zero Cool', 14400]], ['headers' => ['Handle', 'Baud']]);
```

**Full screen** (`Terminal`, `Screen`, `Canvas`, `Loop`) takes over the whole terminal: you draw on a grid of
cells, and only the cells that changed are sent. Use it for interactive programs: menus, input fields,
animation. All widgets and effects draw on a `Canvas`.

```php
use Nitzer\{Canvas, Color, Config, Loop, Screen, Terminal};

$term = new Terminal(new Config());
$term->enter();                       // raw keys, no echo, cursor hidden, alt screen on xterm
try {
    (new Loop(new Screen($term), $term->input(), 30))->run(function (float $dt, array $keys, Canvas $c) {
        $c->clear();
        $c->text(2, 1, 'Press any key to leave', Color::ansi(Color::LIGHT_CYAN));

        return $keys === [];          // return false to stop
    });
} finally {
    $term->leave();                   // always restore the terminal
}
```

## Configuration

`Config` holds the settings. Anything not set here Nitzer will attempt to detect from the environment. 

```php
use Nitzer\Config;

$cfg = new Config([
    'terminal' => 'ansi',      // 'ansi' (ANSI.SYS/DOS style), 'xterm', or 'auto' (default)
    'colors'   => 16,          // 16, 256, 'truecolor', or 'auto' (default); capped to 16 on 'ansi'
    'ice'      => true,        // iCE colors: blink bit = bright background (ansi profile only)
    'blink'    => 'software',  // 'software' (Screen blinks cells) or 'native' (SGR 5)
    'size'     => [80, 25],    // fixed [cols, rows], or 'dynamic' (default): detected and followed on resize
    'input'    => 'auto',      // a tty: 'auto', 'stty' or 'readline'; a connection: 'telnet' or 'raw'
    'mouse'    => false,       // true: clicks and the wheel arrive as keys (see Loop and Input)
    'baud'     => null,        // null: full speed (default); 2400: all output paced like a 2400 baud modem
    'idle'     => null,        // null: no timeout (default); 300: Input::poll() throws IdleTimeout after 5 min
    'paste'    => 'auto',      // bracketed paste: a paste is one key; 'auto' (default) = on for xterm, true, false
    'charset'  => 'auto',      // 'utf-8', 'cp437' (bytes for DOS-era BBS clients), or 'auto' (default):
                               // cp437 only for an ansi client on a connection, see below
]);

$cfg = Config::bbs();          // A shorthand to load the classic DOS style (ansi profile, 16 colors, 80x25)
```

Unknown options throw an `InvalidArgumentException`. Read the effective values back with `terminal()`,
`colors()` (a `Color::DEPTH_*` value), `ice()`, `blink()`, `size()` (`null` when dynamic), `input()` and
`mouse()`, `charset()`, `baud()`, `idle()` and `paste()`. On a connection, `Terminal::enter()` can decide the `'auto'` ones again from the
client's terminal type: see [Running over a connection](#running-over-a-connection).

### Baud rate

`'baud' => 2400` paces everything the Terminal writes to that line speed, 10 bits a byte (8N1) like a modem:
a full-screen frame in color takes seconds at 2400, and screens draw the way they did on a BBS. It sends in
pieces of about 10 ms, so output trickles rather than jumps; `write()` returns when its bytes are sent, so a
Loop runs slower too. `null` (the default) sends at full speed. For one piece of text at modem speed, inside
an otherwise fast screen, use the [Typewriter](#effects) effect instead. Try it with
`php examples/showcase.php baud=2400`.

### Terminal size: fixed or dynamic

- **Fixed** (`'size' => [80, 25]`, or `Config::bbs()`): Nitzer draws in that size and never looks at the
  window. The right choice for BBS doors and telnet, where the window size never reaches the server's tty.
- **Dynamic** (the default): the size is detected (`stty size`, else `$COLUMNS` / `$LINES`) and followed when
  the window is resized. With ext-pcntl Nitzer learns of it from SIGWINCH; without it, it looks once a second.
  A `Loop` then hands the tick a canvas of the new size (keeping what fits) and repaints everything;
  `Console` lays out new lines in the new width. `Terminal::liveSize()` is the current size, cheap enough to
  ask every frame. To place widgets again, see [Layout](#layout-and-move).

The output is profile-specific: the same code sends `ESC[1;33m` to an ANSI terminal and `ESC[93m` to an xterm.

## Colors

`Color` is immutable. The 16 classic colors are numbered **in DOS order** throughout Nitzer:

| # | Constant | # | Constant |
|---|---|---|---|
| 0 | `Color::BLACK` | 8 | `Color::DARK_GRAY` |
| 1 | `Color::BLUE` | 9 | `Color::LIGHT_BLUE` |
| 2 | `Color::GREEN` | 10 | `Color::LIGHT_GREEN` |
| 3 | `Color::CYAN` | 11 | `Color::LIGHT_CYAN` |
| 4 | `Color::RED` | 12 | `Color::LIGHT_RED` |
| 5 | `Color::MAGENTA` | 13 | `Color::LIGHT_MAGENTA` |
| 6 | `Color::BROWN` | 14 | `Color::YELLOW` |
| 7 | `Color::LIGHT_GRAY` | 15 | `Color::WHITE` |

```php
use Nitzer\Color;

Color::ansi(Color::YELLOW);   // one of the 16 (DOS numbers: Color::ansi(1) is blue)
Color::xterm(208);            // xterm-256 index (xterm's own numbering)
Color::rgb(255, 136, 0);      // truecolor
Color::fromSgr(1);            // one of the 16 by its escape-code number (ESC[31m = red); for reading ANSI
```

A color the terminal can't show is replaced by the nearest one it can (`downgrade()`), so you can always ask for truecolor. Everywhere a color is taken, `null` means the terminal's default.

## Attributes

Attributes are bit flags on `Nitzer\Ansi`, combined with `|`:

| Constant | Effect |
|---|---|
| `Ansi::BOLD` | bold (on the ansi profile: a bright foreground) |
| `Ansi::UNDERLINE` | underline |
| `Ansi::REVERSE` | swap foreground and background |
| `Ansi::BLINK` | blink; on a Screen drawn by Nitzer itself like DOS (see `blink` in Config) |
| `Ansi::BLINK_NATIVE` | always the terminal's own blink (SGR 5) |
| `Ansi::DIM` | fainter text (SGR 2); xterm profile only |
| `Ansi::ITALIC` | italic (SGR 3); xterm profile only |
| `Ansi::STRIKE` | struck through (SGR 9); xterm profile only |

Dim, italic and strike are left out on the ansi profile, because BBS clients don't have them. Most xterm-type
terminals do all three. Some show dim as a darker color, and the Linux console shows italic as a color.

`Ansi` is also where every escape sequence is built. You rarely need it directly, but it is there:

```php
use Nitzer\Ansi;

$ansi = new Ansi($cfg);
echo $ansi->wrap('OK', Color::ansi(Color::GREEN), null, Ansi::BOLD), "\n";
echo $ansi->sgr($fg, $bg, $attrs);   // the style alone (always starts with a reset)
echo $ansi->reset();                 // ESC[0m
```

## Line output: Console

`new Console(?Terminal $term = null, ?int $width = null)` writes to STDOUT with settings from the environment.
Every method returns the console, so calls chain.

| Method | Does |
|---|---|
| `out(string $text = '', ?Color $fg, ?Color $bg, int $attrs = 0)` | print a line; `"\n"` makes several |
| `inline(string $text, ?Color $fg, ?Color $bg, int $attrs = 0)` | print without the line break |
| `br(int $count = 1)` | blank lines |
| `tab(int $count = 1)` | indent the next output (`$tabWidth` spaces each, default 4) |
| `center()` | center the next output; a table or block keeps its shape |
| `line(string $pattern = '─', ?Color $fg, ?Color $bg, ?int $width)` | a rule: `'='`, `'=-'`, `'<>'`... |
| `wrap(string $text, ?int $width, bool $hyphenate = false, string $align = 'left', ?Color $fg, ?Color $bg)` | word-wrapped text; align `left`, `right`, `center`, `justify` |
| `table($rows, array $options = [])` | see [Tables](#tables) |
| `columns(array $items, ?int $count = null, int $gap = 2)` | see [Columns](#columns) |
| `tree(array $items, array $guides = Tree::UTF8)` | see [Trees](#trees) |
| `progress(int $total, int $barWidth = 30)` | returns a `ProgressBar`, see [below](#progress-bar-console) |
| `parse(string $markup): string` | see [Markup](#markup) |
| `write(string $raw)` | send a string as it is: escape sequences included, no indent, no newline |
| `link(string $text, string $url, ?Color $fg, ?Color $bg, int $attrs = 0)` | a clickable link, no line break; see [links](#links-and-the-clipboard) |
| `copy(string $text)` | put text on the user's clipboard; see [links](#links-and-the-clipboard) |
| `title(?string $title)` | set the window title; `null` puts the old one back; see [window title](#window-title) |
| `json($value, ?Json $style)` | data as pretty printed JSON in colors; see [JSON](#json) |
| `width()` / `setWidth(?int $width)` | the width used for layout (the terminal's, followed when dynamic; `null` goes back to it) |

```php
$c = new Console();
$c->center()->out('*** NITZER BBS ***', Color::ansi(Color::LIGHT_CYAN))
  ->line('=-', Color::ansi(Color::BLUE))
  ->tab()->wrap($longText, 60, true, 'justify')
  ->br();
```

### Cursor control

All of these send the matching ANSI sequence and return the console.

| Method | Sequence |
|---|---|
| `up(n = 1)`, `down(n = 1)`, `right(n = 1)`, `left(n = 1)` | `CSI n A/B/C/D` (a count below 1 does nothing) |
| `bol()` / `eol()` | start / end of the line |
| `ctl()`, `ctr()`, `cbl()`, `cbr()` | the corners: top left, top right, bottom left, bottom right |
| `locate(int $row, int $col)` | row, column, 1-based |
| `saveDec()` / `restoreDec()` | save / restore the cursor, DEC style (`ESC 7` / `ESC 8`; also the colors) |
| `saveSco()` / `restoreSco()` | save / restore the cursor, SCO style (`CSI s` / `CSI u`) |
| `hideCursor()` / `showCursor()` | `CSI ?25l` / `CSI ?25h` |

Moves stop at the screen edge, so the corners and `eol()` use 999 for "as far as it goes" and work at any size.

### Screen: save, restore and clear

| Method | Does |
|---|---|
| `clear()` | reset the colors, erase the screen, cursor home |
| `reset()` | back to the default colors and attributes (`ESC[0m`) |
| `saveScreen()` / `restoreScreen()` | xterm's alternate screen (`CSI ?1049h` / `l`): keeps the screen and the cursor, instantiates a blank one, and can restore the saved one. Only on the xterm profile; ANSI.SYS didn't support it, so on that profile it sends nothing |

For a saved screen that works on every terminal, see `Screen::save()` under [Full screen](#full-screen).

### Tables

![A table in the open style: green lines, white headings, yellow and gray columns, the third one wrapping](docs/table.png)

```php
use Nitzer\Table;

$c->table($rows, $options);                 // or build one and reuse it:
$t = new Table($rows, $options);
echo implode("\n", $t->lines(80)), "\n";               // plain text, at most 80 cells wide
echo implode("\n", $t->lines(80, $ansi)), "\n";        // with colors
$linesDrawn = $t->draw($canvas, $x, $y, $maxWidth);    // on a Canvas
```

`$rows` is a list of arrays: lists, or associative arrays whose keys become the headings. `null` is an empty
cell, `true`/`false` print as such, arrays as JSON, objects through `__toString()`. A `"\n"` makes a multi-line
cell.

| Option | Value |
|---|---|
| `headers` | `string[]`; optional |
| `style` | `single` (default), `double`, `ascii`, `none`, or `open` (lines between columns and rules only, no frame) |
| `align` | `left`, `right`, `center` or `justify`: for all columns, or an array keyed by column index or heading |
| `wrap` | `break-word` (default: wrap at spaces, cut a word longer than the column) or `hyphenate` |
| `padding` | blank cells each side of a cell's text, default 1 |
| `rowLines` | a rule between rows, default `false` |
| `columns` | per column, keyed by index or heading: `width` (fixed; the column wraps), `align`, `wrap`, `fg`, `bg`, `headerFg`, `headerBg` |
| `rowColors` | a list of `[fg, bg]` pairs used in turn: `[[null, null], [null, $blue]]` stripes the rows |
| `fg`, `bg`, `borderFg`, `borderBg`, `headerFg`, `headerBg`, `headerAttrs` | the defaults for the whole table (also public properties); `headerAttrs` defaults to `Ansi::BOLD` |

A cell takes its row's color, else its column's, else the table's, for foreground and background separately.
A table wider than the room shrinks its widest columns without a fixed width first.

```php
$c->table($rows, [
    'headers'  => ['Column heading 1', 'Column heading 2', 'Column heading 3'],
    'style'    => 'open',
    'rowLines' => true,
    'borderFg' => Color::ansi(Color::GREEN),
    'headerFg' => Color::ansi(Color::WHITE),
    'columns'  => [
        ['fg' => Color::ansi(Color::YELLOW)],
        ['fg' => Color::ansi(Color::YELLOW), 'align' => 'right'],
        ['fg' => Color::ansi(Color::LIGHT_GRAY), 'width' => 30, 'wrap' => 'hyphenate'],
    ],
]);
```

### Columns

![A list of BBS message areas laid out in five columns, filled down then across](docs/columns.png)

```php
$c->columns($names);              // as many columns as fit, filled down then across like ls
$c->columns($names, 4);           // four columns
$c->columns($names, null, 4);     // a gap of 4 cells
$c->columns([['Gary', 'Mary'], [1.2, 4.3]]);   // rows: each kept on its line, the cells lined up

$lines = Nitzer\Columns::lines($items, $width, $count, $gap);   // the lines, to draw anywhere
```

### Charts

`Nitzer\Chart` makes small charts out of block characters, as strings: print them, or draw them on a Canvas
with `text()`. They are drawn in eighths of a cell, so they are UTF-8 only: CP437 has no eighth blocks, and a
CP437 client gets `?` marks.

```php
Chart::spark([3, 7, 2, 9, 4]);                  // '▂▆▁█▃': one character a value, lowest to highest
Chart::spark($load, 0, 100);                    // a fixed scale
Chart::bar(42, 100, 20);                        // '████████▍': 42% of 20 cells
Chart::bars(['Mon' => 12, 'Tue' => 30], 40);    // lines: label, bar, value; 40 cells in all
Chart::columns($perHour, 5, 1);                 // a column chart 5 rows high, a space between, top row first

$c->out(Chart::spark($calls), Color::ansi(Color::YELLOW));
foreach (Chart::bars($downloads, 50) as $line) { $c->out($line); }
```

Bars and columns run from 0 to the highest value, or to the `$max` given as the last argument. Negative values
count as 0.

### JSON

`Nitzer\Json` pretty prints data as JSON in colors: keys, strings, numbers, `true`/`false`, `null` and the
punctuation each have a color, as public properties, so a [theme](#themes) sets them too (`'Json.keyFg'`).

```php
$c->json(json_decode($text));                   // printed; json_decode without true keeps {} and [] apart

use Nitzer\Json;
$json = new Json();
$json->keyFg = Color::ansi(Color::YELLOW);      // also stringFg, numberFg, boolFg, nullFg, punctFg; $indent (2)
$c->json($data, $json);
$json->draw($canvas, 2, 3, $data);              // on a Canvas; returns the rows drawn
$log->addLines($json->lines($data));            // into a LogView, to scroll
$json->strings($data, $ansi);                   // lines with escape sequences
```

It takes data, not JSON text. Arrays with keys 0, 1, 2... are lists and other arrays are objects. Objects
print their public properties, and `JsonSerializable` prints what it gives.

### Links and the clipboard

On terminals that support them, OSC 8 makes text a link, and OSC 52 puts text on the clipboard of the machine
the terminal runs on, even over ssh or telnet. Both work in iTerm2, kitty, WezTerm, Windows Terminal and foot.
GNOME Terminal and Konsole do links. xterm needs `allowWindowOps` for the clipboard, and tmux needs
`set-clipboard on`. Nitzer sends them on the xterm profile only. On the ansi profile a BBS client would print
the sequence, so a link is plain text there and copying does nothing. Terminals that lack them ignore them,
and no answer comes back, so a program can't tell whether they worked.

```php
$console->link('Nitzer on GitHub', 'https://github.com/nahkampf/nitzer')->br();
$console->copy('telnet bbs.example.com 2323');

$canvas->text(4, 5, 'Nitzer on GitHub', $fg, null, Ansi::UNDERLINE, 'https://github.com/nahkampf/nitzer');
$term->write($term->ansi()->clipboard($text));  // in a full-screen program

$ansi->link($url, $text);                       // the strings, to use anywhere
$ansi->clipboard($text);
```

Control characters are taken out of URLs, so text from a caller can't end the sequence early. With the mouse
on, the program gets the clicks, so a link may need Shift-click (Option in iTerm2) to open.

### Window title

```php
$term->title('Nitzer BBS · node 2');            // or $console->title(...)
$term->title(null);                             // the old title back; leave() does it too
$ansi->title('Nitzer BBS');                     // just the string (OSC 2)
```

Almost every xterm-type terminal shows it, in the window or tab. The first `title()` saves the old title on the
terminal's title stack, and `title(null)` or `leave()` puts it back. That works in xterm, GNOME Terminal and
other VTE ones, kitty, WezTerm and foot. Terminals without the stack keep the last title until something
sets another. tmux shows it only with `set-titles on`. Nitzer sends it on the xterm profile only, since a BBS
client would print it. Control characters are taken out, as in links.

### Trees

![A static tree, every branch open: Nitzer, with src, Widget, examples and their files](docs/tree.png)

```php
$c->tree(['Files' => ['Uploads' => ['demo.zip', 'tune.mod'], 'readme.txt'], 'Messages']);
//  ▾ Files
//  ├─ ▾ Uploads
//  │  ├─ demo.zip
//  │  └─ tune.mod
//  └─ readme.txt
//  Messages

$lines = Nitzer\Widget\Tree::lines($items, Nitzer\Widget\Tree::ASCII);   // |- `- | + -
```

A key with an array is a branch titled by the key; any other value is a leaf titled by the value. For an
interactive tree, see [Tree view](#tree-view).

### Progress bar (Console)

```php
$bar = $c->progress(count($files));          // drawn at once, on its own line
foreach ($files as $f) {
    // ...
    $bar->advance(1, $f);                     // the label is optional
}
// it ends its line by itself once the total is reached; $bar->finish() jumps there
```

`set(int $value, ?string $label)`, `advance(int $step = 1, ?string $label)`, `finish()`, `value()`, `total()`,
`percent()`, `done()`. Public properties: `$fillFg`, `$emptyFg`, `$textFg`, `$fillChar` (`█`), `$emptyChar`
(`░`), `$width`. `render(?Ansi $ansi, ?int $maxWidth)` builds the line without printing it.

## Markup

Text with `@@tags@@` for colors, attributes and the cursor, turned into terminal sequences.

```php
$s = $c->parse('@@reset@@Hello! @@fg:15@@this is white text, @@bg:1@@now with blue background@@reset@@');
$c->write($s);                                   // or keep $s and send it later, anywhere

use Nitzer\Markup;
$s = (new Markup($term->ansi()))->parse($text);   // the same, outside a Console
(new Markup())->draw($canvas, $text, $x, $y);     // drawn on a Canvas instead
```

| Tag | Does |
|---|---|
| `@@fg:N@@`, `@@bg:N@@` | `N` is 0-15 (DOS numbers), a name (`yellow`, `light_cyan`, ... as the Color constants, lowercase), 16-255 (xterm-256), `#rrggbb`, or `default` |
| `@@bold@@`, `@@underline@@`, `@@reverse@@` | on; `@@/bold@@` etc. turns one off |
| `@@dim@@`, `@@italic@@`, `@@strike@@` | the same; xterm profile only |
| `@@blink@@` | the terminal's blink (SGR 5) |
| `@@nblink@@` | Nitzer's blink: really blinks on a Canvas; in a string it can only be SGR 5 |
| `@@reset@@` | everything back to the default |
| `@@cls@@` | reset, clear the screen, cursor home |
| `@@eraseeol@@` | erase to the end of the line |
| `@@up@@`, `@@down@@`, `@@left@@`, `@@right@@` | move the cursor; `@@up:3@@` moves three |
| `@@bol@@`, `@@eol@@` | start / end of the line |
| `@@ctl@@`, `@@ctr@@`, `@@cbl@@`, `@@cbr@@` | the corners |
| `@@locate:R,C@@` | row R, column C (1-based) |
| `@@savedec@@`, `@@restoredec@@`, `@@savesco@@`, `@@restoresco@@` | save / restore the cursor |
| `@@hidecursor@@`, `@@showcursor@@` | |
| `@@br@@` | a new line |
| `@@@@` | a literal `@@` |

Tag names are case-insensitive and have no spaces. Anything else between `@@` and `@@` stays in the text as
it is. Tags add up: `@@bg:1@@` keeps the foreground from an earlier `@@fg:15@@`. The string depends on the
terminal's settings, so parse with the `Ansi` of the terminal it is for (`Console::parse()` does).

On a Canvas the drawing position plays the cursor: `$x, $y` is row 1, column 1 for `locate`, and where `bol`
and `br` return to.

## Full screen

### Terminal

`new Terminal(Config $config, $out = STDOUT, $in = STDIN)`. `enter()` switches to raw keys (no echo, no line
buffering), hides the cursor and, on xterm, uses the alternate screen; `leave()` undoes all of it and is safe
to call twice. Call it in a `finally`. `size()` is `[cols, rows]`, `write($s)` sends raw output, `ansi()` and
`config()` give the settings. `remote()` is true on a telnet or raw connection, and `isTty()` when input and
output are both a terminal (it needs ext-posix, and is false without it).

Ctrl-C is a signal, not a key: with ext-pcntl Nitzer restores the terminal on it. (On a connection it is the
`'ctrl-c'` key.)

### Running over a connection

Nitzer runs wherever the user's keys and screen are:

| Where | `input` | Size (`'dynamic'`) |
|---|---|---|
| A local terminal, or a pty: SSH, a telnetd, a BBS that runs doors on a pty | `'auto'` (default) | `stty`; resizes by SIGWINCH |
| A telnet connection as STDIN/STDOUT: inetd, xinetd, a BBS door given the socket | `'telnet'` | the client's NAWS, first and after every resize |
| A connection without the telnet protocol (the BBS already handles it) | `'raw'` | asked once at start |

On `'telnet'`, `enter()` negotiates with the client: Nitzer echoes, keys arrive one by one, 8-bit both ways,
and the client reports its window size (NAWS) and its terminal type (TTYPE). Protocol bytes are taken out of
the input; Enter (CR LF or
CR NUL) is one `'enter'`. If the client doesn't report a size (or on `'raw'`), Nitzer moves the cursor to the
far corner and asks where it ended up (`ESC[6n`); without an answer the size is 80x25. That takes up to half a
second at start. A fixed size skips all of it.

There are no signals on a connection: Ctrl-C arrives as the `'ctrl-c'` key, and a dropped connection ends
`Input::poll()` with a `RuntimeException('Input closed')`. Read keys with `$term->input()`, which goes through
the telnet filter.

**Terminal type and charset.** The server's `$TERM` says nothing about the caller, so on a connection the
options left on `'auto'` start out as a BBS client: ansi profile, 16 colors, CP437. On `'telnet'` the client
then names its terminal, and `enter()` decides them again from that name: `xterm-256color` (Linux telnet,
PuTTY) gives xterm, 256 colors and UTF-8; `ANSI`, `syncterm` and the like stay ansi and CP437. Options you set
are kept. Read the result from `$term->config()` after `enter()`.

With charset `'cp437'`, `write()` sends every character as its CP437 byte, so DOS-era clients (SyncTERM in its
default mode, NetRunner, mTelnet, a real DOS terminal program) show box drawing and shading as they should.
Typing works the same way back: `$term->input()` reads the
caller's CP437 bytes, so `å` or `é` arrives as that key. You still write UTF-8 everywhere. Characters CP437 lacks go out as a close stand-in (`▲` as `^`, `…` as `.`)
or `?`, one byte each so the layout holds. `Cp437::encode()` and `Cp437::glyph()` do the conversion.

```php
// app.php, started by inetd/xinetd with the connection as STDIN/STDOUT
$term = new Terminal(new Config(['input' => 'telnet']));   // profile and charset from the client
$term->enter();
(new Loop(new Screen($term), $term->input(), 30))->run($tick);
```

```
# /etc/inetd.conf
2323 stream tcp nowait bbs /usr/bin/php php /home/bbs/app.php
```

A BBS that passes the socket as a number (DOOR32.SYS on Linux) opens it with `fopen('php://fd/N', 'r+')`;
give that stream to `new Terminal($config, $socket, $socket)`.

Try it all with `examples/serve.php`, a small telnet server that runs the showcase for every caller the way
inetd would:

```
php examples/serve.php                   # listens on 127.0.0.1:2323; host=0.0.0.0 for other machines
telnet localhost 2323                    # xterm-256color: UTF-8, 256 colors
syncterm telnet://localhost:2323         # a BBS client: ansi, 16 colors, CP437
php examples/serve.php baud=2400 idle=60 # other options go on to the showcase
```

It starts one PHP process per caller; for a real service put inetd or xinetd in front instead.

### Screen and Canvas

```php
$screen = new Screen($term);       // a Canvas the size of the terminal
$c = $screen->canvas();
$c->text(2, 1, 'Hello');
$screen->flush();                  // sends only the cells that changed since the last flush
```

`Canvas` is a grid of cells, each `[char, ?Color $fg, ?Color $bg, int $attrs]`, plus the URL in a link. Drawing
is clipped to the grid, so nothing needs bounds checks.

| Method | Does |
|---|---|
| `put(x, y, string $char, ?Color $fg, ?Color $bg, int $attrs = 0, ?string $link = null)` | one cell |
| `text(x, y, string $s, ?Color $fg, ?Color $bg, int $attrs = 0, ?string $link = null)` | a string; with `$link`, a [link](#links-and-the-clipboard) |
| `fill(x, y, w, h, string $char = ' ', ?Color $fg, ?Color $bg, int $attrs = 0)` | a rectangle |
| `box(x, y, w, h, string $style = 'single', ?Color $fg, ?Color $bg, int $attrs = 0, string $title = '')` | a border; styles `single`, `double`, `block`, `solid`, `turbo` (`Canvas::styles()`) |
| `shadow(x, y, w, h, ?Color $fg, ?Color $bg)` | recolor what's underneath, dark gray on black by default; draw at `x + 2, y + 1`, then the box over it |
| `clear()`, `cell(x, y)`, `cells()`, `width()`, `height()` | |

On the xterm profile each flush is sent as synchronized output (DEC mode 2026): the terminal holds the frame
until it is complete and then draws it in one go, so animations don't tear. Terminals without it (xterm, GNOME
Terminal) ignore it. It is left out on the ansi profile, and with a `baud` rate, where the frame is meant to be
seen arriving.

`Screen` also has:

- `invalidate()`: the next flush repaints everything (after a stray write)
- `sync(): bool`: follow a dynamic terminal size; true when it changed. Loop calls it every frame, so a new
  canvas can come with a resize: take it from `canvas()` (or the tick's `$canvas`) rather than keeping an old one
- `save(): Canvas` / `restore(Canvas $saved)`: a copy of the frame, and putting it back (resending every
  cell). A saved screen that works on any terminal, BBS ones included

### Loop and Input

`new Loop(Screen $screen, Input $input, int $fps = 30)` and `run(callable $tick)` call
`$tick(float $dt, string[] $keys, Canvas $canvas, bool $resized)` every frame and flush after it; return
`false` to stop. `$dt` is the seconds since the previous frame, which is what the effects and spinners advance
by. `$resized` (leave the parameter out if you don't need it) is true on the first frame after the window
changed size: widgets have fixed positions, so that is the moment to place them again from
`$canvas->width()` and `height()`. Code that draws relative to those every frame needs nothing.

**Timers** run a function later, or again and again, just before a tick, so they're accurate to within a frame:

```php
$id = $loop->after(3.0, function () use (&$toast) { $toast = null; });   // once, in 3 seconds
$loop->every(5.0, function () use ($log) { $log->add(newMail()); });     // every 5 s; return false to stop
$loop->cancel($id);                                                      // a timer that ran already: fine
```

They belong to the Loop, not to a screen, so cancel a screen's timers when it's left. They keep counting
between `run()` calls. A repeating timer that fell behind (a slow frame) runs once, not once for every time it
missed. `$loop->fire($now)` runs the ones due at `$now`, which is what `run()` does, and is handy in tests.

Keys are plain strings: printable characters as themselves (`'a'`, `'é'`), `'space'`, `'enter'`, `'tab'`,
`'backspace'`, `'esc'`, `'up'`, `'down'`, `'left'`, `'right'`, `'home'`, `'end'`, `'insert'`, `'delete'`,
`'pageup'`, `'pagedown'`, `'f1'`..`'f12'`, with prefixes `ctrl-`, `alt-`, `shift-` (`'ctrl-d'`,
`'shift-tab'`). ANSI-BBS page keys (`CSI V`, `CSI U`) arrive as `pageup` / `pagedown`. `Input::char($key)` is
the character a key types, or `null`. Outside a Loop, `$term->input()->poll($timeout)` returns the keys that
arrived. `$term->input()` reads the terminal's own stream (through the telnet filter on a telnet connection);
`new Input($stream = STDIN)` works too on a tty.

**Idle timeout.** With `'idle' => 300` in the Config, `$term->input()` gives an Input that throws
`Nitzer\IdleTimeout` from `poll()` once 300 seconds have passed without a key (clicks and the wheel count as
keys). That ends a Loop too, so catch it around `run()` to say goodbye and hang up, the way a BBS door logs
off a caller who walked away; `Terminal::leave()` still runs at exit. `$input->idle()` is the seconds since the
last key and `$input->left()` the seconds left (`null` without a timeout), to warn in time:

```php
$input = $term->input();
try {
    (new Loop($screen, $input, 30))->run(function (float $dt, array $keys, Canvas $c) use ($input) {
        // ... the screen ...
        if ($input->left() !== null && $input->left() < 30) {
            $c->text(0, 0, sprintf('Press a key: logged off in %d seconds', ceil($input->left())));
        }
    });
} catch (Nitzer\IdleTimeout $e) {
    $term->leave();
    echo "Logged off: idle\n";
}
```

The showcase takes `idle=N` and does just that.

**Paste.** With bracketed paste on (Config `paste`; by default on the xterm profile, off on ansi, where an old
client might show the request as junk), the terminal marks a paste and it arrives as one key: `'paste:'` and
the text, line breaks as `"\n"`. `Input::paste($key)` gives the text, `Input::typed($text, $lines = false)` the
keys that type it. `Prompt`, `MaskedField`, `NumberField` and a combo box `Dropdown` type it in, with line breaks
as spaces; `TextArea` keeps them as new lines. A pasted Enter never submits a field, and a paste can't be
mistaken for keys: hundreds of characters are one event. Without it a paste arrives as typing, as before.

**Mouse.** With `'mouse' => true` in the Config, `enter()` asks the terminal for mouse reports and `leave()`
turns them off again. The protocol is xterm's (DEC modes 1000, 1002 and 1006): plain ANSI has no mouse, but nearly
every terminal today speaks it, and so does SyncTERM; it works over ssh and telnet too. A terminal without it
ignores the request, so the keyboard still does everything. It is off by default because an old ANSI-BBS client
might show the request as junk.

- A click is a key: `'mouse-left:12,5'` (also `-middle`, `-right`), with the column and row 0-based like a
  Canvas, and the usual prefixes (`'ctrl-mouse-left:12,5'`). Moving with the button held gives a key per cell,
  `'mouse-drag-left:13,5'`. `Input::mouse($key)` takes them apart into `[$button, $x, $y, 'press' or 'drag']`
  (`['ctrl-left', 12, 5, 'press']`), or gives `null` for any other key.
- The wheel arrives as `'up'` and `'down'` (and `'left'` / `'right'`), so every menu, list, tree and pager
  scrolls with it as it is.
- Releases and moves without a button are dropped (a release would close a "press any key" screen a second
  time); a drag ends at the next press. A click is a key like any other, so it also closes such a screen.

**Selecting text.** While the mouse is on, the terminal sends clicks and drags to the program instead of
selecting text, so copying with the mouse stops working. Two ways out:

- Hold a modifier while you select: **Shift** in most terminals (xterm, GNOME Terminal and other VTE ones,
  Konsole, kitty, Alacritty, WezTerm, Windows Terminal, PuTTY, tmux), **Option** in iTerm2.
- Switch it off while running: `$terminal->mouse(false)`, and `mouse(true)` to turn it on again;
  `$terminal->mouse()` says whether it is on. Offer a key for it, the way vim has `set mouse=`. Config `mouse`
  only says how it starts, and `leave()` turns it off either way.

With the mouse off the terminal selects as usual. A screen that redraws the cells under a selection (an
animation, a spinner) can clear the highlight; still screens keep it, since Screen only sends changed cells.

**Widgets take clicks** through the same `handle($key)` as keys, and each has `contains($x, $y)`. In a
[`Focus`](#forms-focus-and-button) a click first gives the widget under it the focus, then goes to it, so one
click both focuses and acts; drags go to the focused widget, where they started. A widget the click isn't on
ignores it.

| Widget | A click | A drag |
|---|---|---|
| `Button` | presses it (`handle()` returns `true`) | |
| `Menu` | picks the item; with `$hotkeys = false` (a list) the first click highlights and the second picks | from the scrollbar: through the list |
| `HorizontalLightbar`, `Tabs` | picks the item / tab | |
| `MenuBar` | on a label: opens it (again: closes); on an entry: activates it; elsewhere: closes | |
| `Tree` | focuses a row; again: toggles a branch or picks a leaf; on a branch's marker: toggles at once | from the scrollbar: through the rows |
| `SearchList` | picks the item | from the scrollbar: through the matches |
| `Choices` | toggles the row | |
| `Prompt`, `TextArea` | puts the cursor there | |
| `NumberField` | on `▲` / `▼`: a step up / down | |
| `Slider` | moves the knob there | moves the knob |
| `Dropdown` | on the field: opens / closes; on an item: picks it; elsewhere: closes | from the scrollbar: scrolls |
| `DatePicker` | on the field: opens / closes; on a day: picks it; `<` `>`: a month back / on; elsewhere: closes | |
| `FilePicker` | highlights a name, again: opens or picks it; on the path at the top: up a directory | from the scrollbar: scrolls |
| `Pager` | on the scrollbar: scrolls there | from the scrollbar: scrolls |
| `LogView` | on the scrollbar: scrolls there | from the scrollbar: scrolls |
| `MessageBox` | on a button: chooses it | |

`MaskedField` takes the focus from a click but keeps its cursor rules. Outside widgets, `Input::mouse()`
gives you where it was. The showcase turns the mouse on (`mouse=0` to start with it off) and F2 switches it
on any screen; Input → Wheel and clicks shows the keys, and every form, menu and list in it takes clicks.

## Widgets

Widgets live in `Nitzer\Widget`. They all work the same way: build one with a position, pass it keys from the
Loop with `handle($key)`, and `draw($canvas)` it every frame. Their colors are public properties you can change
at any time. Interactive ones have a public `$active` (default `true`): set it to `false` to hide the cursor or
highlight while another widget has the focus. With more than one on screen, a [`Focus`](#forms-focus-and-button)
does that for you.

### Layout and `move()`

`Nitzer\Layout` splits a rectangle `[x, y, width, height]` into rows or columns, and every widget with a
place on the screen has `move($x, $y, $width = null, $height = null)` to put it in one:

```php
use Nitzer\Layout;

// in the tick: once, and again when $resized is true
[, $body, ] = Layout::rows([0, 0, $c->width(), $c->height()], [2, '*', 1]);  // title, body, status line
[$left, $right] = Layout::cols($body, ['30%', '*'], $gap = 1);
$menu->move(...Layout::inset($left));        // inside a box drawn on $left
$tree->move(...Layout::inset($right));
```

| Size | Is |
|---|---|
| `3` | that many cells |
| `'30%'` | a share of the whole, gaps left out |
| `'*'`, `'2*'` | an equal share (or two) of what the others leave |

The parts always add up to the whole: what doesn't divide evenly goes to the first stars, and when there is
too little room the last parts shrink, down to 0. `Layout::inset($rect, $by = 1)` is the rectangle `$by`
cells smaller on each side.

`move()` takes the rectangle the widget fills, so `->move(...$rect)` fits it there; `null` keeps a size as it
is, and the widget keeps its state (text, selection, scroll position, an open list). What each one does with
the size:

| Widget | Width | Height |
|---|---|---|
| `Menu` | all of it, labels cut to fit, the scrollbar's column included | rows shown |
| `Tree`, `TextArea`, `FilePicker`, `Pager` | all of it | all of it |
| `Prompt` | all of it, the label included | ignored (one row) |
| `Dropdown` | the field | ignored (the list's rows are its own setting) |
| `Slider`, `ProgressBar`, `HalfStepProgressBar` | the bar | ignored |
| `Tabs` | the line under the tabs | ignored |
| `Button`, `Choices`, `DatePicker`, `HorizontalLightbar`, `MaskedField`, `MenuBar`, `NumberField`, `Spinner` | ignored: the content decides | ignored |

`MessageBox` centers itself and has no `move()`.

### Themes

`Nitzer\Theme` sets the colors of many widgets at once. A theme is a list of color properties: `'selBg'` goes to
every widget that has a `selBg`, and `'Menu.selBg'` only to Menus. The class name wins over the plain name.
Widgets inside a widget, such as a Menu's scrollbar, get the theme too.

```php
$theme = new Theme([
    'selFg' => Color::ansi(Color::BLACK),
    'selBg' => Color::ansi(Color::CYAN),
    'Prompt.bg' => Color::ansi(Color::BLUE),
]);
$theme->apply($menu, $prompt, $ok, $cancel);  // sets the colors they have now; build them first

$theme = Theme::borland()->with(['Button.bg' => Color::ansi(Color::CYAN)]);  // a ready one, a little changed
$saved = Theme::of($menu, $prompt);           // their colors now, to apply() again later
```

`Theme::borland()` is Turbo Vision: black on light gray, white on blue input fields, green buttons and
highlights. The same name can mean different things in different widgets: `fg` is the text field in `Prompt`
and the items in a `Menu`. So a theme that sets `fg` and `bg` for all usually sets them again by class for the
input fields, as `borland()` does. A color set to `null` is the terminal's default. Names a widget doesn't have
are skipped. `Theme::of()` keys everything by class, so two widgets of one class share their entries.

The showcase has the same form in three themes under Colors → Themes.

### Menus

#### Lightbar: `Menu`

![A lightbar menu in a double box: the headings Messages and Files, a separator, Read messages highlighted](docs/lightbar.png)

```php
use Nitzer\Widget\Menu;

$menu = new Menu(4, 4, [
    Menu::heading('Messages'),          // text the highlight skips
    'Read messages',
    'Post a message',
    Menu::separator(),                  // ─── across the width; Menu::separator(['-', '=']) for your own
    'Goodbye',
], $height = null, $width = null);     // visible rows (it scrolls when there are more items); cells wide

// in the loop:
$i = $menu->handle($key);              // the chosen index on enter or a first-letter hotkey, else null
if ($i !== null) { /* $menu->label($i) */ }
$menu->draw($c);
```

Keys: up/down (wrapping), home/end, pageup/pagedown, enter, and a first letter. Headings and separators are
skipped but keep their place in the indexes (above, `'Goodbye'` is index 4). `selected()`, `select($i)`,
`label($i)`, `isSeparator($i)`, `isHeading($i)`, `width()`. Colors: `$fg`, `$bg`, `$selFg`,
`$selBg`, `$separatorFg`, `$headingFg`. A `$width` cuts longer labels.

For a list rather than a menu, set `$hotkeys = false`: a letter then moves to the next item starting with it
(again and again, round the end) and only enter picks. `$scrollbar` takes a [`Scrollbar`](#scrollbars).

#### Horizontal lightbar

![Three horizontal lightbars: Yes No Cancel, the days of the week, and xterm-256 grays with amber](docs/hlightbar.png)

```php
use Nitzer\Widget\HorizontalLightbar;

$bar = new HorizontalLightbar(4, 6, ['Yes', 'No', 'Cancel'], $fg, $bg, $activeFg, $activeBg, $gap = 1);
$i = $bar->handle($key);               // left/right (wrapping), home/end; enter or a first letter: the index
```

`selected()` is the highlighted index, `select($i)` moves the highlight, `label($i)` is an item's text and
`width()` the cells the whole bar takes, gaps included.

#### Menu bar with dropdowns

![A gray menu bar with the File dropdown open: New, Open..., Save, a separator and Exit, with a drop shadow](docs/menubar.png)

```php
use Nitzer\Widget\MenuBar;

$bar = new MenuBar(0, 0, ['File' => ['New', 'Open', '-', 'Exit'], 'Edit' => ['Undo'], 'Help'], $gap = 0);
$path = $bar->handle($key);            // 'Help' or 'File/Open' when activated, else null
$bar->draw($c);                        // draw it last: the dropdown goes over the rest
```

`'-'` in a dropdown is a separator. Colors: `$fg`, `$bg`, `$selFg`, `$selBg`, `$dropFg`, `$dropBg`,
`$dropSelFg`, `$dropSelBg`, `$borderFg`, `$shadowFg`, `$shadowBg`; also `$style` (a box style) and `$shadow`.
`isOpen()`, `close()`. For the labels on the bar itself: `selected()` is the current one's index, `select($i)`
moves to one (closing an open dropdown), `label($i)` is its text, and `width()` the cells the bar takes.

#### Tree view

![An interactive tree: Message bases open, Local highlighted with its two areas, the other branches closed](docs/treeview.png)

```php
use Nitzer\Widget\Tree;

$tree = new Tree(2, 3, 40, 15, $items, $open = false);   // x, y, width, height
if ($tree->handle($key)) {             // true when enter picked a leaf
    $id = $tree->selectedId();         // the keys that lead to it: ['File areas', 'Uploads', 1]
    $node = $items[$id[0]][$id[1]][$id[2]];
}
$tree->draw($c);
```

A key with an array is a branch titled by the key; any other value is a leaf titled by its value. Keys:
up/down, home/end, pageup/pagedown; right opens a branch (or steps into it), left closes it (or steps out);
space toggles; enter toggles a branch or picks a leaf. `selectedId()` is unique even when titles repeat;
`selected()` gives the titles, for showing. `$guides = Tree::UTF8` (`├─ └─ │ ▸ ▾`) or `Tree::ASCII`. Colors:
`$guideFg`, `$branchFg`, `$leafFg`, `$bg`, `$focusFg`, `$focusBg`. `$scrollbar` takes a
[`Scrollbar`](#scrollbars), drawn in the last column.

A static tree, every branch open: `new Tree(..., true)` with `$active = false`, never given keys. As text:
`Tree::lines()` or `Console::tree()`.

#### Tabs

```php
use Nitzer\Widget\Tabs;

$tabs = new Tabs(2, 2, ['Files', 'Messages', 'Users'], $width = 76);   // the line under them is $width wide
$tabs->handle($key);                   // left/right (wrapping), home/end: the new index, or null
$tabs->draw($c);
if ($tabs->selected() === 0) { /* draw the Files page under the line */ }
```

The selected tab is `$focusFg` on `$focusBg` while `$active`, else `$currentFg` on `$currentBg`; the others
`$fg` on `$bg`. The line is `$lineChar` (`─`) in `$lineFg`, with `$markChar` (`▀`) under the selected tab in
its background color. `select($i)`.

#### Search list: `SearchList`

A list with a search line on top. Typing narrows the list fuzzily, like fzf, so `gc` finds "General chat".
Items that contain the text as typed come first, and the earlier it starts, the better. After them come items
that only have its letters in order, and the closer together, the better.

```php
use Nitzer\Widget\SearchList;

$areas = new SearchList(4, 4, 36, 16, $names);  // 16 rows: the search line and 15 of the list
$i = $areas->handle($key);             // the index in $names on enter or a click, else null
$areas->draw($c);
```

- **Keys:** letters, digits and space type; backspace takes one back; ctrl-u and esc clear. The arrows,
  pageup/pagedown and home/end move, and enter picks. Esc on an empty search returns null as usual, so you can
  use it to leave.
- **Paste and mouse:** a paste types its text. A click on an item picks it, the wheel moves, and the
  scrollbar can be dragged.
- **Other methods:** `query()`, `search($text)`, `matches()` (the indexes, best first), `selected()`, and
  `SearchList::score($query, $label)` for the ranking on its own.
- **Colors:** `$queryFg`/`$queryBg` for the search line, `$countFg` for the "3/40" count and "No matches",
  `$fg`/`$bg` and `$selFg`/`$selBg` for the list. `$prompt` is the text before the search, `'Search: '` by
  default. `$scrollbar` defaults to a `new Scrollbar()`.

### Input fields

#### Line input: `Prompt`

![Two line inputs: a Handle field and a Password field that shows stars, with a block cursor](docs/prompt.png)

```php
use Nitzer\Widget\Prompt;

$name = new Prompt(4, 5, 'Handle:', $width = 16, $max = null, $mask = null);
$pass = new Prompt(4, 7, 'Password:', 12, null, '*');      // shows * for each character
$amount = new Prompt(4, 9, 'Amount:', 10, PHP_INT_MAX);    // any length; it scrolls
$amount->allow = Prompt::DIGITS;                           // only digits are typed; LETTERS, ALNUM, or a regex

if ($name->handle($key)) {             // true on enter
    echo $name->text();
}
```

`$max` defaults to the width. Keys: left/right, home/end, backspace/delete, ctrl-a/e (home/end), ctrl-k (cut
to the end), esc or ctrl-u (clear). `$allow` is a pattern each character must match (`'/^[0-9a-fA-F]$/'`);
any other key is dropped before it is drawn. Colors: `$labelFg`, `$fg`, `$bg`.

#### Formatted fields: `MaskedField`

![Six formatted fields with their masks: phone, date, time, IP address, card number and a postcode](docs/masked.png)

A field that only takes what its mask allows and puts in the punctuation itself.

```php
use Nitzer\Widget\MaskedField;

$phone = new MaskedField(4, 5, 'Phone:', MaskedField::PHONE_INTL);   // +009-000 000 999 999
$date  = new MaskedField(4, 7, 'Date:', MaskedField::DATE);          // 0000-00-00
$code  = new MaskedField(4, 9, 'Postcode:', 'LL-000 00');           // a mask of your own

if ($phone->handle($key)) {            // true on enter once every required slot is filled
    $phone->value();                   // '+46-701 234 567'
    $phone->raw();                     // '46701234567'
}
```

| Mask | Takes |
|---|---|
| `0` / `9` | a digit, required / optional |
| `L` / `?` | a letter, required / optional |
| `A` / `a` | a letter or digit, required / optional |
| `&` / `C` | any character, required / optional |
| `\x` | a literal `x` |
| anything else | a literal, put in by the field |

Presets: `PHONE_INTL`, `DATE`, `TIME`, `IPV4`, `CARD`. A mask of one class makes a fixed-length restricted
field: `'0000'` is exactly four digits, `'aaaaaaaa'` up to eight letters or digits.

The cursor only ever stands on a slot: typing, left/right, home/end and backspace jump over the literals.
Right skips an empty optional slot, and so does typing the literal after it (`46-` in the phone mask).
`complete()`, `clear()`, `type($text)`, `cursor()`. Colors: `$labelFg`, `$fg`, `$bg`, `$hintFg` (the mask's
literals and placeholders); `$placeholder` (`'_'`).

#### Multiline: `TextArea`

![A message editor on a blue text area, with two checkboxes below it: Post anonymously and Email me the replies](docs/textarea.png)

```php
use Nitzer\Widget\TextArea;

$area = new TextArea(4, 4, 60, 8, $saveKey = 'ctrl-d', $text = "Dear sysop,\n\n");
if ($area->handle($key)) {             // true on the save key: hand the text over, move the focus on
    $message = $area->text();
}
```

It scrolls both ways. Keys: arrows, home/end, pageup/pagedown, backspace/delete (joining lines), ctrl-k. Tab is
not typed, so it can move the focus. `setText()`, `cursor()` (`[row, col]`).

Undo is ctrl-z, or ctrl-/ (most terminals send ctrl-_ for it), and redo is ctrl-y. Change the keys with
`$undoKeys` and `$redoKeys`.
- **Steps:** typing undoes a word at a time. Enter, deleting, ctrl-k and a whole paste are a step each.
- **History:** the last 100 steps are kept, and `setText()` starts the history over.
- **Ctrl-z in a local terminal:** the tty takes ctrl-z and suspends the program, so use ctrl-/ there. Over
  telnet both keys arrive.

The save key defaults to ctrl-d because Nitzer leaves the terminal's flow control on, so ctrl-s and ctrl-z
never reach the program.

#### Checkboxes and radio buttons: `Choices`

![Three columns of checkboxes: ascii [X], utf-8 ☐ and ☑, and custom markers <-> and <*>](docs/choices.png)

```php
use Nitzer\Widget\Choices;

$boxes = new Choices(4, 5, ['ANSI graphics', 'Hot keys'], true);                       // [X] Hot keys
$boxes = new Choices(4, 5, ['ANSI graphics', 'Hot keys'], true, ...Choices::UTF8_BOX);  // ☑ Hot keys
$radio = new Choices(4, 9, ['300', '2400'], false, ...Choices::ASCII_RADIO);           // (∙) 2400
$radio = new Choices(4, 9, ['300', '2400'], false, ...Choices::UTF8_RADIO);            // ◉ 2400
$mine  = new Choices(4, 9, $items, true, '<', '>', '-', '*');  // left, right, off and on markers

if ($boxes->handle($key)) {            // true when space or enter turned something on or off
    $boxes->checked();                 // the indexes that are on
}
```

`$multiple = true` gives checkboxes (any number on), `false` radio buttons (exactly one on). The four
characters are the left border (`[`), right border (`]`), unselected marker (`' '`) and selected marker
(`'X'`). Up/down move. `isChecked($i)`, `set($i, $on)`, `focus()`. Colors: `$leftFg`, `$rightFg`, `$offFg`,
`$onFg`, `$labelFg`, `$bg`, `$focusFg`, `$focusBg`.

#### Validation

Nitzer doesn't validate; you'll have to write your own validatation. `Prompt`, `MaskedField` and `TextArea` can however be marked like so: 

```php
if (!checkdate($m, $d, $y)) {
    $date->invalid();                                   // red background, the field's own text color
    $date->invalid(Color::ansi(Color::YELLOW));         // yellow text, red background
    $date->invalid(null, Color::ansi(Color::MAGENTA));  // only the background
} else {
    $date->valid();                                     // back to its own colors
}
$date->isInvalid();
[$x, $y, $width, $height] = $date->area();              // where the field is on screen
```

#### Numbers: `NumberField` and `Slider`

```php
use Nitzer\Widget\{NumberField, Slider};

$lines  = new NumberField(4, 5, 'Lines:', $min = 10, $max = 60, $value = 25, $step = 1);  // Lines: 25▲▼
$volume = new Slider(4, 7, $width = 20, $min = 0, $max = 100, $value = 50, $step = 5);   // ─────■──────
if ($lines->handle($key)) { $n = $lines->value(); }     // true on enter and whenever the value changed
if ($volume->handle($key)) { $v = $volume->value(); }   // true when the value changed
```

`NumberField`: up or `+` / down or `-` step, pageup/pagedown ten steps, home/end min/max; digits type a new
number, which enter, a step key or losing the focus takes (kept between min and max; losing the focus is not
reported, so read `value()` when you need it). Colors: `$labelFg`,
`$fg`, `$bg`, `$arrowFg`; `$arrows` (`▲▼`, `''` for none).

`Slider`: left/right step, pageup/pagedown a tenth of the range, home/end. It doesn't draw the value: put it
where you like. `$trackChar` (`─`), `$knobChar` (`■`), `$trackFg`, `$knobFg`, `$focusFg` (the knob while
`$active`), `$bg`. Both have `value()` and `set($n)`, and take integers only.

### Pickers

All three open over the screen under them: draw them last, or put them in a [`Focus`](#forms-focus-and-button),
which draws the focused widget last. They close when they lose the focus. `isOpen()` tells you whether esc is
theirs (closing the list) or yours.

#### Dropdown and combo box: `Dropdown`

```php
use Nitzer\Widget\Dropdown;

$baud = new Dropdown(4, 5, $width = 12, ['300', '1200', '2400', '9600'], $filter = false, $height = 8);
$city = new Dropdown(4, 7, 20, $cities, true);            // a combo box
if ($baud->handle($key)) { $rate = $baud->text(); }     // true when a value was picked
```

Closed, enter, space or down open the list, and a letter opens it on the next item starting with it. Open:
up/down, pageup/pagedown, home/end, enter picks, esc closes. `$height` rows show at a time, with a
[scrollbar](#scrollbars) (`$scrollbar`, `null` for none) when there are more.

With `$filter` it is a combo box: typing goes into the field and the list shows only the items containing it
(any case); enter takes the highlighted item, or the text as typed when nothing matches. Esc on a closed combo
box clears it.

`text()` is the value, `selected()` its index (`null` when a combo box holds text of its own), `select($i)`.
Colors: `$fg`, `$bg`, `$focusFg`, `$focusBg` (the field), `$listFg`, `$listBg`, `$selFg`, `$selBg`; `$arrow`
(`▼`).

#### Date picker: `DatePicker`

```php
use Nitzer\Widget\DatePicker;

$born = new DatePicker(4, 5);                                   // today, shown 2026-11-28
$born = new DatePicker(4, 5, new DateTime('1999-12-31'), 'd.m.Y');  // a date() format
$born = new DatePicker(4, 5, null, null, 'de_DE');              // German names, Monday first, 28.11.26
if ($born->handle($key)) { $date = $born->value(); }            // a DateTimeImmutable
```

A field that opens a month calendar. Closed, enter, space or down open it. Open: left/right a day, up/down a
week, pageup/pagedown a month (Jan 31 goes to the end of February), home/end the first/last day of the month,
enter picks, esc closes. Near the right edge the calendar slides left to stay on the canvas.

`$format` is a `date()` format. `$locale` needs ext-intl: it names the months and days, says which day starts
the week, and without a `$format` gives the locale's short date. Without ext-intl the names are English and
weeks start on Monday. Either way you can set `$months` (12 names), `$days` (7 short names, Monday first) and
`$firstDay` (1 Monday ... 7 Sunday) yourself. `value()`, `set($date)`, `text()`. Colors: `$fg`, `$bg`,
`$focusFg`, `$focusBg` (the field), `$calFg`, `$calBg`, `$headFg`, `$todayFg`, `$selFg`, `$selBg`.

#### File picker: `FilePicker`

```php
use Nitzer\Widget\FilePicker;

$files = new FilePicker(2, 3, $width = 40, $height = 15, '/srv/bbs/files', $root = null);
$files->pattern = '*.{ans,asc}';       // only these files (fnmatch, with braces); directories always show
if ($files->handle($key)) { send($files->path()); }
```

The top row shows where you are (relative to the root), the rows under it list `../`, the directories (ending
in `/`) and the files. Up/down, pageup/pagedown, home/end move, a letter goes to the next name starting with
it, enter or right opens a directory, enter on a file picks it, left or backspace goes up.

It never goes above `$root` (default: the directory it starts in), not by `..` and not through a symlink, so a
caller on the other end of a [connection](#running-over-a-connection) sees only what you meant to show.
`dir()`, `path()`, `$hidden` (show dot files). Colors: `$fg`, `$bg`, `$selFg`, `$selBg`, `$pathFg`;
`$scrollbar`.

### Scrollbars

```php
use Nitzer\Widget\Scrollbar;

$menu->scrollbar = new Scrollbar();                      // ░ track, █ thumb
$tree->scrollbar = new Scrollbar(...Scrollbar::ASCII);   // | and #
$pager->scrollbar = new Scrollbar('│', '┃', $trackFg, $thumbFg, $trackBg, $thumbBg);
```

`Menu`, `Tree` and `Pager` take one (default none); `Dropdown` and `FilePicker` have one already (set it to
`null` for none). It goes in the widget's last column: a `Menu` grows one column for it, a `Tree` or a
`Pager` window gives up one. The thumb's size and place show which part is in view; with nothing to scroll
it is the track alone. Every argument is a public property. To draw one yourself:
`$bar->draw($c, $x, $y, $height, $totalRows, $topRow)`; for a click or drag on it at `$row` (0 = its top),
`Scrollbar::top($row, $height, $totalRows)` is the top row to scroll to. The `Pager` does that itself with the
[mouse](#loop-and-input) on.

### Forms: `Focus` and `Button`

A `Focus` holds widgets in tab order and decides which one gets the keys. Only the focused one is `$active`
(shows its cursor or highlight); `draw()` draws them all.

```php
use Nitzer\Widget\{Button, Choices, Focus, MaskedField, Prompt, TextArea};

$handle   = new Prompt(4, 4, 'Handle:  ', 20);
$password = new Prompt(4, 6, 'Password:', 16, null, '*');
$birthday = new MaskedField(4, 7, 'Birthday:', MaskedField::DATE);
$member   = new Focus([$password, $birthday]);           // a group
$save     = new Button(4, 10, 'Save');
$cancel   = new Button(14, 10, 'Cancel');
$form     = new Focus([$handle, $member, new Focus([$save, $cancel])]);

// in the Loop:
foreach ($keys as $k) {
    $event = $form->handle($k);                         // null, or [widget, what its handle() returned]
    if ($event !== null && $event[0] === $save)   { store($handle->text(), $password->text()); }
    if ($event !== null && $event[0] === $cancel) { return false; }
}
$form->disable($save, $handle->text() === '');          // skipped and dimmed until there is a handle
$form->draw($canvas);
```

Keys:

| Key | Does |
|---|---|
| `tab` / `shift-tab` | next / previous widget, around from the end to the start |
| `up` / `down` | on a single-line field (`Prompt`, `MaskedField`): previous / next widget. Elsewhere they belong to the widget (a menu, a list of choices, a text area) |
| `enter` | on a field that accepts it (`Prompt`, a complete `MaskedField`, `NumberField`, a pick in `Dropdown` or `DatePicker`): reported, then the next widget |
| anything else | the focused widget's `handle()`; when it returns something other than `null` or `false`, `Focus::handle()` returns `[$widget, $result]` |

A `Focus` can hold other `Focus` objects: **groups**. Tab runs through a group's widgets and then on to what
comes after it, so to the user it is one tab order; to you a group is a part of the form you can disable, or
build once and reuse.

| Method | Does |
|---|---|
| `handle($key): ?array` | see above |
| `draw(Canvas $c)` | every widget, setting `$active` on each; the focused one last, so an open list lies on top |
| `focused()` | the widget with the focus (inside groups too), `null` when everything is disabled |
| `focus($widget): bool` | give a widget, or a group's first widget, the focus; `false` if it isn't there or is disabled |
| `disable($widget, bool $disabled = true)` | disable (or enable) a widget or a group: tab skips it and it is drawn dimmed. If it had the focus, the next one gets it |
| `isDisabled($widget): bool` | also true inside a disabled group |

Dimmed means every cell the widget draws gets the foreground `$disabledFg` (dark gray), keeping its background.
Any widget can be in a `Focus`: anything with `handle($key)` and `draw($canvas)`, and `$active` if it has a
focused look. Menus, lightbars and trees drop their highlight when not focused.

`new Button(x, y, string $label)` draws `[ Save ]`; enter or space presses it (`handle()` returns `true`).
`width()`. Colors: `$fg`, `$bg`, and `$focusFg`, `$focusBg` while `$active`.

### Progress bars

![Five simple progress bars: the defaults, ascii dashes, spaces on backgrounds, shades, and whole steps](docs/progress.png)

```php
use Nitzer\Widget\ProgressBar;
use Nitzer\Widget\HalfStepProgressBar;

$bar = new ProgressBar($x, $y, $width = 40, $value = 0, $max = 100,
    $trackFg, $trackBg, $trackChar = '░', $fillFg, $fillBg, $fillChar = '█');
$bar->value = 42;
$bar->draw($c);

$half = new HalfStepProgressBar($x, $y, 40, 0, 100, $trackFg, $trackBg, $fillFg, $fillBg);
```

Every argument is also a public property. The value is clamped to 0..max; a max of 0 or less draws a full
bar. `filled()` is the number of filled cells (`halves()` for the half-step bar).

The half-step bar grows half a cell at a time: full cells are `█` and the edge is `▌`, the fill as the
character's color and the track as its background. So the track color must be one of the 8 dark colors, unless
iCE is on. The defaults are light magenta on magenta.

The line-oriented bar is [`Console::progress()`](#progress-bar-console).

### Spinners

```php
use Nitzer\Widget\Spinner;

$spin = new Spinner($x, $y, $frames = Spinner::ASCII_SPIN, ?Color $fg = null, ?Color $bg = null, $interval = 100000);
// in the loop:
$spin->advance($dt);
$spin->draw($c);
```

`$interval` is in microseconds, the time each character is shown. It loops.

| Frames | Characters |
|---|---|
| `Spinner::ASCII_SPIN` (default) | `- \ \| /` |
| `Spinner::BLOCK` | `░ ▒ ▓ █ ▓ ▒` |
| `Spinner::FLIP` | `` _ _ _ - ` ` ' ´ - _ _ _ `` |
| `Spinner::STAR2` | `+ x *` |
| `Spinner::DOTS` | `⠋ ⠙ ⠹ ⠸ ⠼ ⠴ ⠦ ⠧ ⠇ ⠏` |
| `Spinner::ARC` | `◜ ◠ ◝ ◟ ◡ ◞` |
| `Spinner::ARC_QUADRANTS` | `◜ ◝ ◟ ◞` |

Any list of characters works as frames. `Spinner::pingpong(['a', 'b', 'c'])` gives `['a', 'b', 'c', 'b']`:
forwards, then back. `frame()` is the character shown now.

### Message boxes

![A gray Transfer dialog with a drop shadow: Choose a protocol for the download, with Zmodem, Xmodem, Ymodem and Cancel buttons](docs/messagebox.png)

```php
use Nitzer\Widget\MessageBox;

$box = new MessageBox('Log off', 'Hang up now?', ['Yes', 'No'], $maxWidth = 56);
$i = $box->handle($key);               // the button's index, -1 on esc, null otherwise
$box->draw($c);                        // centered, with a drop shadow
```

Left/right/tab move, enter or space chooses, a button's first letter jumps to it and chooses. Properties:
`$style` (`'double'`), `$fg`, `$bg`, `$borderFg`, `$titleFg`, `$selFg`, `$selBg`, `$shadow`, `$shadowFg`,
`$shadowBg`.

### Log view: `LogView`

Lines that keep coming: a chat, a sysop log, a job's output. New lines go at the bottom and the view follows
them. Scroll up and it stays where you are while more arrive; `end`, or scrolling back to the bottom, follows
again. Long lines wrap at a space, or mid-word when there is none.

```php
use Nitzer\Widget\LogView;

$log = new LogView(0, 2, 80, 20);               // x, y, width, height; a 5th argument: lines kept (1000)
$log->add('Caller 42 logged on', Color::ansi(Color::LIGHT_GREEN));   // "\n" starts another line
$log->addLines([[['16:02 ', $gray], ['Zippy posted', $white]]]);       // a line in more than one color
$log->addLines($json->lines($data));            // JSON, to scroll through
$log->handle($key);                             // up/down, pageup/pagedown, home/end
$log->draw($c);
```

- **Other methods:** `following()`, `top()`, `scrollTo($row)`, `lines()` (the text kept), `clear()`, `move()`,
  `contains()`.
- **Properties:** `$fg` (for `add()` without a color), `$bg`, `$scrollbar` (`null` for none), `$max`.
- **Mouse:** the wheel scrolls; a click or a drag on the scrollbar scrolls there.
- A wrapped line starts again at the left edge, not under its own indent.

### Pager and ANSI art
Use this to view a textfile or ANSI art. Scrollable up/down, and left/right when wider than the window. SAUCE records will be read but stripped from output.

```php
use Nitzer\Art;
use Nitzer\Widget\Pager;

$art = Art::load('logo.ans');                          // CP437 or UTF-8, SAUCE record, iCE colors
$pager = new Pager($art->canvas());                    // full screen
$pager = new Pager($art->canvas(), 10, 3, 60, 15);     // a 60x15 window at 10, 3
$pager->handle($key);                                  // up/down, left/right, pageup/pagedown, home/end
$pager->scrollbar = new Scrollbar();                   // optional, in the window's last column
$pager->draw($c);

$text = Art::fit(file_get_contents('readme.txt'), 76);  // an Art: plain text word-wrapped to 76, art as it is
$long = Art::fit(file_get_contents('server.log'), 76, false); // not wrapped: scroll it sideways
echo $art->toAnsi(new Nitzer\Ansi($cfg));               // line-oriented output
$art->sauce();                                          // title, author, group, date, width, ice; or null
$art->ice();                                            // read with iCE colors? Pass it on as Config 'ice'
```

To scroll from code, `scrollTo($row)` and `scrollLeftTo($column)` stop at the ends. `top()` and `left()` are
the first row and column in view, `maxTop()` and `maxLeft()` the furthest they go. The limits depend on the
window's size and scrollbar, so read them after the first `draw()`.

`Art::load()` and `Art::parse()` take `?int $width`, `?bool $ice` and `?bool $utf8` to override what the file
says. UTF-8 is detected by a BOM, or when there is no SAUCE record and the bytes are valid UTF-8.

## Effects

Effects animate the color of a text. Each one is fed time and drawn every frame:

```php
use Nitzer\Effect\{Typewriter, Shimmer, Pulse, FadeIn, FadeOut};

$modem = Typewriter::baud("CONNECT 2400\n", 2400);       // or new Typewriter($text, $charsPerSecond)
$modem->shinyCursor([Color::ansi(Color::WHITE), Color::ansi(Color::LIGHT_GRAY)], $width = 2);

// in the loop:
$modem->advance($dt);
$modem->draw($c, $x, $y, $fg, $bg, $attrs);
if ($modem->done()) { /* ... */ }
```

| Effect | Constructor | Does |
|---|---|---|
| `Typewriter` | `(string $text, float $charsPerSecond)`, `Typewriter::baud($text, $baud = 2400)` | types the text out; `skip()` finishes it; `$cursor` shows a cursor, `shinyCursor($colors, $width)` a fading one |
| `Shimmer` | `(string $text, array $colors, $speed = 'medium', $direction = 'right', bool $loop = true)` | a highlight sweeps along; `$colors` brightest first |
| `Pulse` | `(string $text, array $colors, $speed = 'medium', bool $loop = true, float $pause = 1.0)` | the whole text flashes through the colors and back |
| `FadeIn` / `FadeOut` | `(string $text, array $colors, ?Color $background = null, $speed = 'medium')` | from the background through the colors to the text's own color, and back |

Speeds are `'slow'`, `'medium'` or `'fast'`. The text's own color is the `$fg` you pass to `draw()`.

## Text helpers

`Nitzer\Text` works on UTF-8 without ext-mbstring:

| Method | Gives |
|---|---|
| `chars($s)` | the characters: grapheme clusters, so an accent stays with its letter and an emoji with its modifiers |
| `width($s)` | cells on screen: CJK and emoji take two, accents none |
| `cells($ch)` | cells one character takes, 1 or 2 |
| `cut($s, $width)` / `tail($s, $width)` | the first / last `$width` cells, whole characters only |
| `pad($s, $width)` | padded with spaces to `$width` cells |
| `wrap($s, $width, $hyphenate = false, $align = 'left')` | the lines, word-wrapped to `$width` cells |

**Wide and combining characters.** `Canvas::text()` gives a wide character two cells (the second holds `''`),
and Screen sends it once. When something is drawn over one half, the other half shows as a space, and a wide
character with no room at the right edge is a space too. Widgets measure in cells, so tables, menus, trees and
line input line up with CJK and emoji. With charset `cp437` a wide character goes out as `?` and a space, and
accents are joined to their letter where CP437 has the result (`é`), else dropped.

Limits: the wide ranges are the main CJK, Hangul, fullwidth and emoji blocks, not the full Unicode tables,
and ambiguous-width characters count as one cell. `TextArea` and `MaskedField` still count characters, not
cells.

## Testing: `Headless`

`Nitzer\Headless` is a screen without a terminal. It runs the same tick function you give `Loop`, with the
keys you choose, and you read back what is on screen. Nothing waits: each key is one tick of 1/30 s.

```php
$h = new Headless(80, 25);                    // Config options as a third argument; xterm, UTF-8, 256 colors
$h->run($tick, 'down', 'down', 'enter');      // a tick with no keys, as Loop starts, then one for each key
$this->assertStringContainsString('Saved', $h->line(10));
[$x, $y] = $h->find('OK');                    // where text is, in cells, to click it
$stopped = $h->run($tick, "mouse-left:$x,$y"); // true when the tick returned false
```

`text()` is the whole screen as lines, `line($y)` one row, `cell($x, $y)` one cell with its colors, and
`output()` the bytes sent so far. Code that needs a `Terminal` or `Screen` gets `terminal()` and `screen()`.

## Examples

| File | Shows |
|---|---|
| `examples/showcase.php` | everything, in a menu |
| `examples/bbs.php` | a small fake BBS: modem connect, login, lightbar menu, dialogs |
| `examples/console.php` | line output: text, rules, tables, columns, progress, cursor control |
| `examples/view.php` | the viewer: `php examples/view.php file.ans [cols=60] [rows=15]`; also `wrap=0` (don't wrap plain text), `width=132` and `ice=1` (read the file as art, so no wrapping), `dump=1` (print it and exit) |
| `examples/serve.php` | a telnet server running the showcase for each caller, see [connections](#running-over-a-connection) |
| `examples/keys.php` | prints the name of every key you press |
| `examples/testcard.php`, `examples/banner.php` | colors and attributes on your terminal |

## License

MIT, see [LICENSE](LICENSE).
