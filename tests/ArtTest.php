<?php

declare(strict_types=1);

namespace Nitzer\Tests;

use Nitzer\Ansi;
use Nitzer\Art;
use Nitzer\Canvas;
use Nitzer\Color;
use Nitzer\Config;
use Nitzer\Widget\Pager;
use PHPUnit\Framework\TestCase;

final class ArtTest extends TestCase
{
    /** The first $cells cells of a row as text. */
    private function row(Canvas $c, int $y, ?int $cells = null): string
    {
        $s = '';
        for ($x = 0; $x < ($cells ?? $c->width()); $x++) {
            $s .= $c->cell($x, $y)[0];
        }

        return $s;
    }

    private function sauce(string $title, int $width, int $flags, int $comments = 0): string
    {
        return 'SAUCE00' . str_pad($title, 35) . str_pad('me', 20) . str_pad('grp', 20) . '20260101'
            . pack('V', 0) . chr(1) . chr(1) . pack('v4', $width, 0, 0, 0) . chr($comments) . chr($flags)
            . str_repeat("\0", 22);
    }

    public function testGlyphsAreCp437NotUtf8(): void
    {
        $c = Art::parse("\xDB\xB0\xB1\xB2\xC9\xCD\xBB\x01\x7F\xFF")->canvas();
        $this->assertSame("█░▒▓╔═╗☺⌂\u{A0}", $this->row($c, 0, 10));
    }

    public function testColorsBoldBlinkAndReverse(): void
    {
        $c = Art::parse("a\e[1;31mb\e[0;42mc\e[7md\e[0;5me")->canvas();
        $gray = Color::ansi(Color::LIGHT_GRAY);
        $black = Color::ansi(Color::BLACK);
        $this->assertEquals([$gray, $black], [$c->cell(0, 0)[1], $c->cell(0, 0)[2]]); // the default
        $this->assertEquals(Color::ansi(Color::LIGHT_RED), $c->cell(1, 0)[1]);         // bold makes it bright
        $this->assertEquals(Color::ansi(Color::GREEN), $c->cell(2, 0)[2]);
        $this->assertEquals([Color::ansi(Color::GREEN), $gray], [$c->cell(3, 0)[1], $c->cell(3, 0)[2]]); // reversed
        $this->assertSame(Ansi::BLINK, $c->cell(4, 0)[3]);
    }

    public function testBlinkBecomesBrightBackgroundWithIce(): void
    {
        $c = Art::parse("\e[5;44mx", null, true)->canvas();
        $this->assertEquals(Color::ansi(Color::LIGHT_BLUE), $c->cell(0, 0)[2]);
        $this->assertSame(0, $c->cell(0, 0)[3]); // no blink attribute: the bit means color
        $c = Art::parse("\e[5;44mx", null, false)->canvas();
        $this->assertEquals(Color::ansi(Color::BLUE), $c->cell(0, 0)[2]);
        $this->assertSame(Ansi::BLINK, $c->cell(0, 0)[3]);
    }

    public function testColorObjectsAreShared(): void
    {
        $c = Art::parse('abc')->canvas();
        $this->assertSame($c->cell(0, 0)[1], $c->cell(2, 0)[1]);
    }

    public function testCursorForwardSkipsColumnsAndOtherMovesClamp(): void
    {
        $c = Art::parse("a\e[5Cb\e[2Dc\e[3;2Hd\e[1Ae\e[99Af\e[999Cg")->canvas();
        $this->assertSame('a', $c->cell(0, 0)[0]);
        $this->assertSame(' ', $c->cell(2, 0)[0]);        // skipped by the forward move, never written
        $this->assertSame('c', $c->cell(5, 0)[0]);        // 2 back from column 7
        $this->assertSame('b', $c->cell(6, 0)[0]);
        $this->assertSame('d', $c->cell(1, 2)[0]);        // 1-based row;col
        $this->assertSame('e', $c->cell(2, 1)[0]);        // up one
        $this->assertSame('f', $c->cell(3, 0)[0]);        // up past the top stops on row 0
        $this->assertSame('g', $c->cell(79, 0)[0]);       // forward clamps at the last column
    }

    public function testDeferredWrap(): void
    {
        $full = str_repeat('x', 80) . "\r\nnext";
        $c = Art::parse($full)->canvas();
        $this->assertSame(2, $c->height());               // 80 columns then CRLF: one line, not two
        $this->assertSame('next', $this->row($c, 1, 4));
        $c = Art::parse(str_repeat('x', 81) . 'y')->canvas();
        $this->assertSame(2, $c->height());               // the 81st character wraps
        $this->assertSame('xy', $this->row($c, 1, 2));
        $c = Art::parse(str_repeat('x', 80) . "\e[31my")->canvas();
        $this->assertSame('y', $c->cell(0, 1)[0]);        // a color change doesn't cancel the pending wrap
        $this->assertSame('x', $c->cell(79, 0)[0]);
        $c = Art::parse(str_repeat('x', 80) . "\e[Da")->canvas();
        $this->assertSame('a', $c->cell(78, 0)[0]);       // moving the cursor cancels the pending wrap
        $this->assertSame(1, $c->height());
    }

    public function testNewlinesAndTabs(): void
    {
        $crlf = Art::parse("a\r\nb\r\n")->canvas();
        $this->assertSame(['a', 'b'], [$crlf->cell(0, 0)[0], $crlf->cell(0, 1)[0]]);
        $this->assertSame(2, $crlf->height()); // only rows that were written to
        $bare = Art::parse("a\nb")->canvas(); // bare LF is a newline too
        $this->assertSame(['a', 'b'], [$bare->cell(0, 0)[0], $bare->cell(0, 1)[0]]);
        $this->assertSame('t', Art::parse("\tt")->canvas()->cell(8, 0)[0]);
    }

    public function testSaveRestoreCursorAndEraseLine(): void
    {
        $this->assertSame('abXd', $this->row(Art::parse("ab\e[scd\e[uX")->canvas(), 0, 4));
        $c = Art::parse("abcd\e[1;3H\e[K")->canvas();
        $this->assertSame('ab  ', $this->row($c, 0, 4));
        $c = Art::parse("abcd\e[1;3H\e[1K")->canvas();
        $this->assertSame('   d', $this->row($c, 0, 4));
        $c = Art::parse("abcd\e[2K")->canvas();
        $this->assertSame('    ', $this->row($c, 0, 4));
    }

    public function testUnknownSequencesAreSkipped(): void
    {
        $c = Art::parse("\e[?7hA\e[=7hB\e[0;1;99;37mC\e[12tD")->canvas();
        $this->assertSame('ABCD', $this->row($c, 0, 4));
    }

    public function testSauceWidthIceAndStopAtEof(): void
    {
        $bytes = "hi\x1A" . 'junk after eof' . $this->sauce('My art', 40, 1);
        $art = Art::parse($bytes);
        $this->assertSame(['title' => 'My art', 'author' => 'me', 'group' => 'grp', 'date' => '20260101',
            'width' => 40, 'ice' => true], $art->sauce());
        $this->assertSame(40, $art->canvas()->width());
        $this->assertTrue($art->ice());
        $this->assertSame('hi', $this->row($art->canvas(), 0, 2));
        $this->assertSame(1, $art->canvas()->height());
        $this->assertSame(10, Art::parse('x', 10)->canvas()->width());       // explicit width wins
        $this->assertFalse(Art::parse($bytes, null, false)->ice());         // so does an explicit ice flag
        $this->assertNull(Art::parse('plain')->sauce());
        $this->assertSame(80, Art::parse('plain')->canvas()->width());
    }

    public function testSauceCommentBlockIsStripped(): void
    {
        $comments = 'COMNT' . str_pad('a comment', 64, ' ');
        $art = Art::parse('ok' . $comments . $this->sauce('t', 80, 0, 1));
        $this->assertSame('ok', $this->row($art->canvas(), 0, 2));
        $this->assertSame(' ', $art->canvas()->cell(2, 0)[0]);
    }

    public function testToAnsiGivesOneLinePerRowWithStyles(): void
    {
        $ansi = new Ansi(new Config(['terminal' => 'xterm', 'colors' => 16, 'size' => [80, 25]]));
        $out = Art::parse("\e[1;31mhi\e[0m yo\r\nz")->toAnsi($ansi);
        $lines = explode("\n", $out);
        $this->assertCount(3, $lines); // two rows and the empty piece after the last newline
        $this->assertSame($ansi->wrap('hi', Color::ansi(Color::LIGHT_RED), Color::ansi(Color::BLACK))
            . $ansi->wrap(' yo', Color::ansi(Color::LIGHT_GRAY), Color::ansi(Color::BLACK)), $lines[0]);
    }

    public function testPager(): void
    {
        $src = new Canvas(3, 10);
        for ($y = 0; $y < 10; $y++) {
            $src->text(0, $y, (string) $y);
        }
        $p = new Pager($src, 1, 2, 5, 4);
        $p->handle('up');
        $this->assertSame(0, $p->top());
        $p->handle('down');
        $this->assertSame(1, $p->top());
        $p->handle('pagedown');
        $this->assertSame(5, $p->top());
        $p->handle('pagedown');
        $this->assertSame(6, $p->top()); // stops when the last row is at the bottom
        $p->handle('end');
        $this->assertSame(6, $p->top());
        $p->handle('pageup');
        $this->assertSame(2, $p->top());
        $p->handle('home');
        $this->assertSame(0, $p->top());
        $p->scrollTo(3);
        $c = new Canvas(10, 8);
        $p->draw($c);
        $this->assertSame('3', $c->cell(1, 2)[0]);
        $this->assertSame('6', $c->cell(1, 5)[0]);
        $this->assertSame(' ', $c->cell(1, 6)[0]); // the window is 4 rows
        $short = new Pager(new Canvas(2, 2), 0, 0, 4, 4);
        $short->handle('end');
        $this->assertSame(0, $short->top()); // art shorter than the window doesn't scroll
    }

    public function testPagerScrollsSidewaysOverUnwrappedText(): void
    {
        $src = Art::fit("abcdefgh\nij", 4, false)->canvas();
        $this->assertSame([8, 2], [$src->width(), $src->height()]);
        $p = new Pager($src, 0, 0, 5, 2);
        $p->handle('left');
        $this->assertSame(0, $p->left());
        for ($i = 0; $i < 9; $i++) {
            $p->handle('right');
        }
        $this->assertSame(3, $p->left()); // stops when the last column is at the right edge
        $c = new Canvas(5, 2);
        $p->draw($c);
        $this->assertSame('defgh', $this->row($c, 0));
        $p->draw(new Canvas(20, 2)); // the window is still 5 wide
        $this->assertSame(3, $p->left());
        $p->move(0, 0, 8);
        $p->draw(new Canvas(20, 2));
        $this->assertSame(0, $p->left());
    }

    public function testPagerWithoutASizeFillsTheCanvasItIsDrawnOn(): void
    {
        $src = new Canvas(30, 20);
        for ($y = 0; $y < 20; $y++) {
            $src->text(0, $y, (string) $y);
        }
        $p = new Pager($src);
        $p->draw(new Canvas(10, 8));
        $p->handle('pagedown');
        $this->assertSame(8, $p->top()); // a page is the 8 rows drawn
        $p->handle('end');
        $this->assertSame(12, $p->top());
        $c = new Canvas(10, 8);
        $p->draw($c);
        $this->assertSame('19', $c->cell(0, 7)[0] . $c->cell(1, 7)[0]);
        $tall = new Canvas(10, 15); // the terminal grew: the bottom stays filled
        $p->draw($tall);
        $this->assertSame(5, $p->top());
        $this->assertSame(16, (new Pager($src, 0, 0, null, 4))->maxTop()); // only the height given
    }

    public function testUtf8TextIsReadAsUtf8AndCp437StaysCp437(): void
    {
        $this->assertSame('é═╔x', $this->row(Art::parse("é═╔x")->canvas(), 0, 4));
        $this->assertSame('éx', $this->row(Art::parse("\xEF\xBB\xBFéx")->canvas(), 0, 2)); // BOM dropped
        $this->assertSame('╔═╗', $this->row(Art::parse("\xC9\xCD\xBB")->canvas(), 0, 3));
        $this->assertSame('├⌐', $this->row(Art::parse("é", null, null, false)->canvas(), 0, 2)); // forced CP437
        $wrapped = Art::parse("\e[1;31mé\e[0m abc", 3)->canvas(); // colors and wrapping still work
        $this->assertSame('é a', $this->row($wrapped, 0, 3));
        $this->assertSame('bc', $this->row($wrapped, 1, 2));
        $this->assertEquals(Color::ansi(Color::LIGHT_RED), $wrapped->cell(0, 0)[1]);
    }

    public function testFitWordWrapsTextButLeavesArtAlone(): void
    {
        $c = Art::fit("one two three\n  ok\n\tt", 9)->canvas();
        $this->assertSame(['one two', 'three', '  ok', '        t'], array_map(function (int $y) use ($c): string {
            return rtrim($this->row($c, $y));
        }, range(0, 3)));
        $this->assertSame(80, Art::fit("\e[31mart", 9)->canvas()->width()); // escape codes: art, 80 wide
        $this->assertSame('╔', Art::fit("\xC9", 9)->canvas()->cell(0, 0)[0]); // CP437 bytes: art too
        $this->assertSame('é', Art::fit("\xEF\xBB\xBFé", 9)->canvas()->cell(0, 0)[0]);
    }
}
