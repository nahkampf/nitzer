<?php

declare(strict_types=1);

namespace Nitzer;

use Nitzer\Widget\Tree;

/**
 * Line-oriented output with the basics: styled text, rules, tables, columns, wrapped text and progress bars.
 * Every method returns the console, so calls chain:
 *
 *   $c = new Console();                       // STDOUT, settings from the environment
 *   $c->line()->out('Report', Color::ansi(Color::YELLOW))->br();
 *   $c->tab()->table($rows)->br()->columns($names)->line('=-');
 *   $bar = $c->progress(100);                 // see ProgressBar
 *
 * tab() indents everything the next output command prints (every line of it), and that output is laid out in
 * the width that is left. Widths default to the terminal's width (Config size: fixed, or followed as the window
 * is resized; lines already printed stay as the terminal rewrapped them). setWidth() pins a width of your own.
 */
final class Console
{
    /** @var int spaces per tab() */
    public $tabWidth = 4;

    private $term;
    private $width;
    private $tabs = 0;
    private $centered = false;

    public function __construct(?Terminal $term = null, ?int $width = null)
    {
        $this->term = $term ?? new Terminal(new Config());
        $this->width = $width === null ? null : max(1, $width);
    }

    /** The width in cells: the one set, or the terminal's. */
    public function width(): int
    {
        return $this->width ?? $this->term->liveSize()[0];
    }

    public function setWidth(?int $width): self
    {
        $this->width = $width === null ? null : max(1, $width);

        return $this;
    }

    /** Print a line; "\n" in the text makes several. The colors are optional. */
    public function out(string $text = '', ?Color $fg = null, ?Color $bg = null, int $attrs = 0): self
    {
        $this->emit(explode("\n", $text), $fg, $bg, $attrs, true);

        return $this;
    }

    /** Print without the line break. */
    public function inline(string $text, ?Color $fg = null, ?Color $bg = null, int $attrs = 0): self
    {
        $pad = $this->centered ? $this->centerPad([$text]) : 0;
        $this->term->write($this->indent() . str_repeat(' ', $pad) . $this->style($text, $fg, $bg, $attrs));
        $this->centered = false;

        return $this;
    }

    public function br(int $count = 1): self
    {
        $this->term->write(str_repeat("\n", max(0, $count)));

        return $this;
    }

    /** Indent whatever is printed next by $count tabs. */
    public function tab(int $count = 1): self
    {
        $this->tabs += max(0, $count);

        return $this;
    }

    /**
     * Center whatever is printed next within the width that is left (after any tab()). Text is centered line by
     * line; a table, columns, wrapped text or progress bar is centered as one block, so its shape is kept.
     * A progress bar is placed by its width when created; a label that changes later does not move it.
     */
    public function center(): self
    {
        $this->centered = true;

        return $this;
    }

    /**
     * A horizontal rule. $pattern is repeated and cut to the width, so '─', '=-' or '<>' all work.
     * The colors default to dark gray on black; the width to what is left of the terminal.
     */
    public function line(string $pattern = '─', ?Color $fg = null, ?Color $bg = null, ?int $width = null): self
    {
        $chars = Text::chars($pattern);
        $chars = $chars === [] ? ['─'] : $chars;
        $width = max(0, $width ?? $this->usable());
        $text = '';
        for ($i = 0; $i < $width; $i++) {
            $text .= $chars[$i % count($chars)];
        }
        $this->emit([$text], $fg ?? Color::ansi(Color::DARK_GRAY), $bg ?? Color::ansi(Color::BLACK), 0);

        return $this;
    }

    /** Markup (@@fg:15@@, @@locate:5,10@@, ...: see Markup) as a string for this terminal, to write() or keep. */
    public function parse(string $markup): string
    {
        return (new Markup($this->term->ansi()))->parse($markup);
    }

    /** Send a string to the terminal as it is: escape sequences included, no indent, no newline. */
    public function write(string $raw): self
    {
        $this->term->write($raw);

        return $this;
    }

    /**
     * Print $text as a clickable link to $url, without a line break (OSC 8, on the xterm profile; elsewhere
     * just the text). The colors are optional.
     */
    public function link(string $text, string $url, ?Color $fg = null, ?Color $bg = null, int $attrs = 0): self
    {
        $ansi = $this->term->ansi();

        return $this->inline($ansi->linkStart($url) . $this->style($text, $fg, $bg, $attrs) . $ansi->linkStart(''));
    }

    /** Set the window title; null puts the old one back (see Terminal::title()). */
    public function title(?string $title): self
    {
        $this->term->title($title);

        return $this;
    }

    /** Put $text on the user's clipboard (OSC 52; see Ansi::clipboard() for the terminals that do it). */
    public function copy(string $text): self
    {
        $this->term->write($this->term->ansi()->clipboard($text));

        return $this;
    }

    /** Back to the terminal's default colors and attributes (SGR 0). */
    public function reset(): self
    {
        $this->term->write($this->term->ansi()->reset());

        return $this;
    }

    /** Clear the screen and move the cursor home. */
    public function clear(): self
    {
        $this->term->write($this->term->ansi()->clearScreen());

        return $this;
    }

    /*
     * Cursor control. Moves stop at the screen edges, so 999 means "as far as it goes": that keeps the corners
     * and eol() right after a resize, without knowing the size. A count below 1 does nothing (CSI 0A moves one).
     */

    public function up(int $count = 1): self
    {
        return $this->move($count, 'A');
    }

    public function down(int $count = 1): self
    {
        return $this->move($count, 'B');
    }

    public function right(int $count = 1): self
    {
        return $this->move($count, 'C');
    }

    public function left(int $count = 1): self
    {
        return $this->move($count, 'D');
    }

    /** Beginning of the line. */
    public function bol(): self
    {
        $this->term->write("\r");

        return $this;
    }

    /** End of the line (the last column). */
    public function eol(): self
    {
        return $this->bol()->right(999);
    }

    /** Corner, top left. */
    public function ctl(): self
    {
        return $this->locate(1, 1);
    }

    /** Corner, top right. */
    public function ctr(): self
    {
        return $this->locate(1, 999);
    }

    /** Corner, bottom left. */
    public function cbl(): self
    {
        return $this->locate(999, 1);
    }

    /** Corner, bottom right. */
    public function cbr(): self
    {
        return $this->locate(999, 999);
    }

    /** Move the cursor to $row, $col (1-based; 1, 1 is the top left). */
    public function locate(int $row, int $col): self
    {
        $this->term->write($this->term->ansi()->moveTo(max(1, $col), max(1, $row)));

        return $this;
    }

    /** Save the cursor position, DEC style (ESC 7; also saves the colors). xterm and most VT terminals. */
    public function saveDec(): self
    {
        $this->term->write($this->term->ansi()->saveDec());

        return $this;
    }

    /** Restore the position saved by saveDec() (ESC 8). */
    public function restoreDec(): self
    {
        $this->term->write($this->term->ansi()->restoreDec());

        return $this;
    }

    /** Save the cursor position, SCO style (CSI s). ANSI.SYS, BBS clients and most xterms. */
    public function saveSco(): self
    {
        $this->term->write($this->term->ansi()->saveSco());

        return $this;
    }

    /** Restore the position saved by saveSco() (CSI u). */
    public function restoreSco(): self
    {
        $this->term->write($this->term->ansi()->restoreSco());

        return $this;
    }

    /**
     * Save the screen: xterm's alternate screen (CSI ?1049h) keeps the cursor and everything on screen and gives
     * a blank screen to draw on; restoreScreen() brings it all back. Only on the xterm profile: ANSI.SYS and BBS
     * terminals have no such thing, so there it sends nothing (redraw instead: see Screen::save()).
     */
    public function saveScreen(): self
    {
        $this->term->write($this->term->ansi()->altScreenOn());

        return $this;
    }

    /** Back to the screen saveScreen() kept (CSI ?1049l). */
    public function restoreScreen(): self
    {
        $this->term->write($this->term->ansi()->altScreenOff());

        return $this;
    }

    /** Hide the cursor (DECTCEM, CSI ?25l). */
    public function hideCursor(): self
    {
        $this->term->write($this->term->ansi()->cursorHide());

        return $this;
    }

    /** Show the cursor (DECTCEM, CSI ?25h). */
    public function showCursor(): self
    {
        $this->term->write($this->term->ansi()->cursorShow());

        return $this;
    }

    private function move(int $count, string $dir): self
    {
        $this->term->write($this->term->ansi()->cursorMove($count, $dir));

        return $this;
    }

    /**
     * Word-wrapped text; see Text::wrap() for the options.
     *
     * @param int|null $width default: what is left of the terminal
     */
    public function wrap(
        string $text,
        ?int $width = null,
        bool $hyphenate = false,
        string $align = 'left',
        ?Color $fg = null,
        ?Color $bg = null
    ): self {
        $this->emit(Text::wrap($text, $width ?? $this->usable(), $hyphenate, $align), $fg, $bg, 0);

        return $this;
    }

    /**
     * @param array[]|Table $rows a Table, or rows for a new one (see Table for the options)
     */
    public function table($rows, array $options = []): self
    {
        $table = $rows instanceof Table ? $rows : new Table($rows, $options);
        $this->emit($table->lines($this->usable(), $this->term->ansi()), null, null, 0);

        return $this;
    }

    /**
     * Data as pretty printed JSON in colors; $style for colors of your own (see Json).
     *
     * @param mixed $value
     */
    public function json($value, ?Json $style = null): self
    {
        $this->emit(($style ?? new Json())->strings($value, $this->term->ansi()), null, null, 0);

        return $this;
    }

    /** Items in columns, filled down then across like ls; see Columns. */
    public function columns(array $items, ?int $count = null, int $gap = 2): self
    {
        $this->emit(Columns::lines($items, $this->usable(), $count, $gap), null, null, 0);

        return $this;
    }

    /** A multidimensional array as a tree, every branch open; see Widget\Tree for the array's shape. */
    public function tree(array $items, array $guides = Tree::UTF8): self
    {
        $this->emit(Tree::lines($items, $guides), null, null, 0);

        return $this;
    }

    /** A progress bar on its own line, already drawn. */
    public function progress(int $total, int $barWidth = 30): ProgressBar
    {
        $bar = new ProgressBar($total, $barWidth);
        $pad = $this->centered ? $this->centerPad([$bar->render($this->term->ansi(), $this->usable() - 1)]) : 0;
        $this->centered = false;
        $indent = $this->indent() . str_repeat(' ', $pad);

        return $bar->attach([$this->term, 'write'], $this->term->ansi(), $this->width() - 1, $indent);
    }

    /** The width left after the pending tabs. */
    private function usable(): int
    {
        return max(1, $this->width() - $this->tabs * $this->tabWidth);
    }

    /** The pending tabs as spaces; they are used up. */
    private function indent(): string
    {
        $indent = str_repeat(' ', $this->tabs * $this->tabWidth);
        $this->tabs = 0;

        return $indent;
    }

    /** Left padding that centers the widest of $lines in the usable width (SGR codes and links do not count). */
    private function centerPad(array $lines): int
    {
        $widest = 0;
        foreach ($lines as $line) {
            $plain = (string) preg_replace('/\e\[[0-9;:]*m|\e\]8;;[^\e]*\e\\\\/', '', $line);
            $widest = max($widest, Text::width($plain));
        }

        return max(0, intdiv($this->usable() - $widest, 2));
    }

    private function style(string $text, ?Color $fg, ?Color $bg, int $attrs): string
    {
        $plain = $fg === null && $bg === null && $attrs === 0;

        return $plain ? $text : $this->term->ansi()->wrap($text, $fg, $bg, $attrs);
    }

    /** @param string[] $lines */
    private function emit(array $lines, ?Color $fg, ?Color $bg, int $attrs, bool $perLine = false): void
    {
        $block = $this->centered && !$perLine ? $this->centerPad($lines) : 0;
        $center = $this->centered && $perLine;
        $this->centered = false;
        $indent = $this->indent();
        $out = '';
        foreach ($lines as $line) {
            $pad = $center ? $this->centerPad([$line]) : $block;
            $out .= $indent . str_repeat(' ', $pad) . $this->style($line, $fg, $bg, $attrs) . "\n";
        }
        $this->term->write($out);
    }
}
