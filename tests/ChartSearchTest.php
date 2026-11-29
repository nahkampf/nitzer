<?php

declare(strict_types=1);

namespace Nitzer\Tests;

use Nitzer\Ansi;
use Nitzer\Canvas;
use Nitzer\Chart;
use Nitzer\Config;
use Nitzer\Screen;
use Nitzer\Terminal;
use Nitzer\Widget\SearchList;
use Nitzer\Widget\TextArea;
use PHPUnit\Framework\TestCase;

/** Charts, the search list, TextArea undo, and links and the clipboard. */
final class ChartSearchTest extends TestCase
{
    public function testCharts(): void
    {
        $this->assertSame('▁▅█▄', Chart::spark([0, 4, 7, 3]));
        $this->assertSame('▅▅', Chart::spark([5, 5]));                 // all the same: halfway
        $this->assertSame('█████▌', Chart::bar(55, 100, 10));          // 5.5 cells
        $this->assertSame('', Chart::bar(0, 100, 10));
        $this->assertSame(['Mon ██▌    5', 'Tue █████ 10'], Chart::bars(['Mon' => 5, 'Tue' => 10], 12));
        $this->assertSame(['  █', '█ █', '███'], Chart::columns([2, 1, 4], 3, 0, 3)); // 4 past max 3: full
        $this->assertSame(['▄'], Chart::columns([1], 1, 0, 2));
        $this->assertSame([' █', '██'], Chart::columns([1, 2], 2, 0));
        $this->assertSame(['  █', '█ █'], Chart::columns([1, 2], 2, 1));
    }

    public function testSearchListNarrowsFuzzilyBestFirst(): void
    {
        $names = ['Sysop corner', 'General chat', 'Gaming', 'Regional chat', 'Off topic'];
        $this->assertSame(0, SearchList::score('gen', 'General chat'));
        $this->assertNull(SearchList::score('xyz', 'General chat'));
        $this->assertGreaterThan(999, SearchList::score('gc', 'General chat'));

        $list = new SearchList(0, 0, 30, 6, $names);
        $this->assertSame([0, 1, 2, 3, 4], $list->matches());
        foreach (['c', 'h', 'a', 't'] as $k) {
            $list->handle($k);
        }
        $this->assertSame([1, 3], $list->matches());                  // 'chat' at 8 in both: the list's order
        $list->handle('backspace');
        $list->handle('backspace');
        $list->handle('backspace');
        $list->handle('backspace');
        $list->handle('g');
        $list->handle('c');
        $this->assertSame([3, 1], $list->matches());                  // g...c: closer together in Regional
        $this->assertSame(1, $list->handle('down') ?? $list->handle('enter'));
        $list->handle('esc');
        $this->assertSame('', $list->query());
        $list->handle("paste:off\ntop");                              // a line break is a space
        $this->assertSame('off top', $list->query());
        $this->assertSame([4], $list->matches());

        $list->search('zzz');
        $list->draw($c = new Canvas(30, 6));
        $this->assertNull($list->selected());
        $this->assertNull($list->handle('enter'));
        $row = implode('', array_column(array_map([$c, 'cell'], range(0, 29), array_fill(0, 30, 1)), 0));
        $this->assertStringContainsString('No matches', $row);

        $list->search('');
        $list->draw($c);
        $this->assertSame(2, $list->handle('mouse-left:3,3'));       // the third row of the list
    }

    public function testTextAreaUndoesAWordAtATimeAndRedoes(): void
    {
        $t = new TextArea(0, 0, 40, 5);
        foreach (str_split('hello world') as $k) {
            $t->handle($k === ' ' ? 'space' : $k);
        }
        $t->handle('enter');
        $t->handle('x');
        $t->handle('ctrl-z');
        $this->assertSame("hello world\n", $t->text());
        $t->handle('ctrl-z');                                         // the enter
        $this->assertSame('hello world', $t->text());
        $t->handle('ctrl-_');                                         // ctrl-/: 'world'
        $this->assertSame('hello ', $t->text());
        $t->handle('ctrl-y');
        $this->assertSame('hello world', $t->text());
        $this->assertSame([0, 11], $t->cursor());
        $t->handle('ctrl-z');
        $t->handle('ctrl-z');
        $this->assertSame('', $t->text());
        $t->handle('ctrl-z');                                         // nothing left: nothing happens
        $this->assertSame('', $t->text());

        $t->handle('a');
        $t->handle('ctrl-y');                                         // a new change ends redo
        $this->assertSame('a', $t->text());
        $t->handle('home');
        $t->handle('backspace');                                      // at the very start: no step
        $t->handle('paste:one two');                                  // one step, whatever is in it
        $this->assertSame('one twoa', $t->text());
        $t->handle('ctrl-z');
        $this->assertSame('a', $t->text());
        $t->handle('ctrl-z');
        $this->assertSame('', $t->text());
    }

    public function testLinksAndClipboard(): void
    {
        $xterm = new Ansi(new Config(['terminal' => 'xterm']));
        $this->assertSame("\e]8;;https://x.org/a\e\\here\e]8;;\e\\", $xterm->link("https://x.org/\e\x07a", 'here'));
        $this->assertSame("\e]52;c;" . base64_encode('hi') . "\e\\", $xterm->clipboard('hi'));
        $ansi = new Ansi(new Config(['terminal' => 'ansi']));
        $this->assertSame(['here', ''], [$ansi->link('https://x.org', 'here'), $ansi->clipboard('hi')]);

        $mem = fopen('php://memory', 'w+');
        $this->assertNotFalse($mem);
        $screen = new Screen(new Terminal(new Config(['terminal' => 'xterm', 'size' => [10, 1]]), $mem));
        $screen->canvas()->text(0, 0, 'ab', null, null, Ansi::UNDERLINE, 'https://x.org');
        $screen->canvas()->text(3, 0, 'c');
        $screen->flush();
        rewind($mem);
        $out = (string) stream_get_contents($mem);
        $this->assertSame(1, preg_match('/\e\]8;;https:\/\/x\.org\e\\\\(\e\[[0-9;]*m)?ab\e\]8;;\e\\\\/', $out));
        $this->assertSame(1, substr_count($out, 'https://x.org'));    // opened once for both cells
    }

    public function testWindowTitleIsSetAndPutBack(): void
    {
        $xterm = new Ansi(new Config(['terminal' => 'xterm']));
        $this->assertSame("\e]2;Nitzer BBS\e\\", $xterm->title("Nitzer\e BBS"));       // no escape gets through
        $mem = fopen('php://memory', 'w+');
        $this->assertNotFalse($mem);
        $term = new Terminal(new Config(['terminal' => 'xterm']), $mem);
        $term->title('One');
        $term->title('Two');                                          // saved once
        $term->title(null);
        $term->title(null);                                           // nothing left to put back
        rewind($mem);
        $this->assertSame("\e[22;0t\e]2;One\e\\\e]2;Two\e\\\e[23;0t", stream_get_contents($mem));

        $bbs = fopen('php://memory', 'w+');
        $this->assertNotFalse($bbs);
        (new Terminal(new Config(['terminal' => 'ansi']), $bbs))->title('One');
        rewind($bbs);
        $this->assertSame('', stream_get_contents($bbs));
    }
}
