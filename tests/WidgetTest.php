<?php

declare(strict_types=1);

namespace Nitzer\Tests;

use Nitzer\Ansi;
use Nitzer\Canvas;
use Nitzer\Color;
use Nitzer\Effect\Typewriter;
use Nitzer\Input;
use Nitzer\Text;
use Nitzer\Widget\Choices;
use Nitzer\Widget\HalfStepProgressBar;
use Nitzer\Widget\MaskedField;
use Nitzer\Widget\Menu;
use Nitzer\Widget\MessageBox;
use Nitzer\Widget\ProgressBar;
use Nitzer\Widget\Prompt;
use Nitzer\Widget\Spinner;
use Nitzer\Widget\TextArea;
use Nitzer\Widget\Tree;
use PHPUnit\Framework\TestCase;

final class WidgetTest extends TestCase
{
    public function testPastedTextIsTypedAndNeverSubmits(): void
    {
        $p = new \Nitzer\Widget\Prompt(0, 0, 'Name:', 20);
        $this->assertFalse($p->handle("paste:ann\nbob"));          // the line break is a space, not enter
        $this->assertSame('ann bob', $p->text());
        $t = new \Nitzer\Widget\TextArea(0, 0, 20, 3);
        $t->handle("paste:one\ntwo");
        $this->assertSame("one\ntwo", $t->text());
        $n = new \Nitzer\Widget\NumberField(0, 0, 'N:', 0, 999, 5);
        $n->handle('paste:42x');
        $n->handle('enter');
        $this->assertSame(42, $n->value());
        $this->assertTrue((new \Nitzer\Config(['terminal' => 'xterm']))->paste());
        $this->assertFalse((new \Nitzer\Config(['terminal' => 'ansi']))->paste());
    }

    public function testTextHelpers(): void
    {
        $this->assertSame(3, Text::width('aé€'));
        $this->assertSame('é   ', Text::pad('é', 4));
        $this->assertSame(['the quick', 'brown fox', '', 'new'], Text::wrap("the quick brown fox\n\nnew", 9));
        $this->assertSame(['abcd', 'ef'], Text::wrap('abcdef', 4));
        $this->assertSame('a', Input::char('a'));
        $this->assertSame(' ', Input::char('space'));
        $this->assertNull(Input::char('up'));
        $this->assertNull(Input::char('ctrl-c'));
    }

    public function testMenuNavigationAndHotkeys(): void
    {
        $m = new Menu(0, 0, ['Messages', 'Files', 'Goodbye']);
        $this->assertNull($m->handle('down'));
        $this->assertSame(1, $m->selected());
        $m->handle('up');
        $m->handle('up'); // wraps
        $this->assertSame(2, $m->selected());
        $this->assertSame(2, $m->handle('enter'));
        $this->assertSame(0, $m->handle('m')); // hotkey activates
        $this->assertSame(1, $m->handle('F'));
        $this->assertNull($m->handle('x'));
    }

    public function testMenuScrollsAndDraws(): void
    {
        $m = new Menu(2, 1, ['a', 'b', 'c', 'd', 'e'], 2);
        $m->handle('end');
        $c = new Canvas(10, 5);
        $m->draw($c);
        $this->assertSame('d', $c->cell(3, 1)[0]); // window shows d, e
        $this->assertSame('e', $c->cell(3, 2)[0]);
        $this->assertNotNull($c->cell(3, 2)[2]); // the selected row has the lightbar background
        $this->assertNull($c->cell(3, 1)[2]);
    }

    public function testPromptEditing(): void
    {
        $p = new Prompt(0, 0, 'Name:', 5);
        foreach (['a', 'b', 'left', 'c'] as $k) {
            $this->assertFalse($p->handle($k));
        }
        $this->assertSame('acb', $p->text());
        $p->handle('backspace');
        $this->assertSame('ab', $p->text());
        $p->handle('home');
        $p->handle('delete');
        $this->assertSame('b', $p->text());
        $p->handle('space');
        $p->handle('é');
        $this->assertSame(' éb', $p->text()); // typed at the cursor, which was at the start
    }

    public function testPromptAllowsOnlyItsCharactersAtAnyLength(): void
    {
        $p = new Prompt(0, 0, 'N:', 3, PHP_INT_MAX);
        $p->allow = Prompt::DIGITS;
        foreach (str_split('1a2-3 45x6') as $ch) {
            $p->handle($ch === ' ' ? 'space' : $ch);
        }
        $this->assertSame('123456', $p->text());
        $c = new Canvas(10, 1);
        $p->draw($c);
        // scrolled to the end: the last two digits, then the cursor
        $this->assertSame(['5', '6'], [$c->cell(3, 0)[0], $c->cell(4, 0)[0]]);
        $this->assertSame(Ansi::REVERSE | Ansi::BLINK, $c->cell(5, 0)[3]);
    }

    public function testPromptLimitsMasksAndSubmits(): void
    {
        $p = new Prompt(0, 0, 'PW:', 3, null, '*');
        foreach (['a', 'b', 'c', 'd'] as $k) {
            $p->handle($k);
        }
        $this->assertSame('abc', $p->text()); // max defaults to the width
        $c = new Canvas(20, 1);
        $p->draw($c);
        // field starts at x=4; with 3 chars in a 3-wide field the window scrolls to show 'bc' and the cursor
        $this->assertSame(['*', '*'], [$c->cell(4, 0)[0], $c->cell(5, 0)[0]]);
        $this->assertSame(Ansi::REVERSE | Ansi::BLINK, $c->cell(6, 0)[3]);
        $this->assertTrue($p->handle('enter'));
        $p->handle('esc');
        $this->assertSame('', $p->text());
    }

    public function testMessageBox(): void
    {
        $b = new MessageBox('Quit', 'Really log off?', ['Yes', 'No']);
        $this->assertNull($b->handle('right'));
        $this->assertSame(1, $b->handle('enter'));
        $this->assertSame(0, $b->handle('y'));
        $this->assertSame(-1, $b->handle('esc'));
        $c = new Canvas(80, 25);
        $b->draw($c);
        $found = array_filter($c->cells(), function (array $cell): bool {
            return $cell[0] === '╔';
        });
        $this->assertCount(1, $found);
    }

    public function testShinyCursorTrail(): void
    {
        $cur = Color::ansi(Color::WHITE);
        $c1 = Color::ansi(Color::YELLOW);
        $c2 = Color::ansi(Color::LIGHT_CYAN);
        $c3 = Color::ansi(Color::CYAN);
        $base = Color::ansi(Color::GREEN);
        $t = (new Typewriter('abcdef', 10.0))->shinyCursor([$cur, $c1, $c2, $c3]);
        $colors = function () use ($t, $base): array {
            $c = new Canvas(8, 1);
            $t->draw($c, 0, 0, $base);

            return array_map(function (array $cell) {
                return [$cell[0], $cell[1]];
            }, $c->cells());
        };

        $t->advance(0.55); // step 5: cursor after "abcde"; e, d, c are trailing, b and a are settled
        $this->assertSame(
            [['a', $base], ['b', $base], ['c', $c3], ['d', $c2], ['e', $c1], ['█', $cur], [' ', null], [' ', null]],
            $colors()
        );
        $t->advance(0.1); // step 6: everything shifts one along
        $this->assertSame(
            [['a', $base], ['b', $base], ['c', $base], ['d', $c3], ['e', $c2], ['f', $c1], ['█', $cur], [' ', null]],
            $colors()
        );
        $this->assertTrue($t->done());
        $t->advance(0.1); // step 7: the text is over but the trail keeps fading, the cursor stays
        $this->assertSame([['e', $c3], ['f', $c2], ['█', $cur]], array_slice($colors(), 4, 3));
        $t->advance(0.2); // step 9: faded out completely
        $this->assertSame([['e', $base], ['f', $base], ['█', $cur]], array_slice($colors(), 4, 3));
    }

    public function testShinyCursorWidth(): void
    {
        $cur = Color::ansi(Color::WHITE);
        $c1 = Color::ansi(Color::YELLOW);
        $c2 = Color::ansi(Color::CYAN);
        $base = Color::ansi(Color::GREEN);
        $t = (new Typewriter('abcdefgh', 10.0))->shinyCursor([$cur, $c1, $c2], 2);
        $t->advance(0.65); // step 6: f e are color 1, d c are color 2, b a are settled, the cursor is one cell
        $c = new Canvas(10, 1);
        $t->draw($c, 0, 0, $base);
        $this->assertSame(
            [$base, $base, $c2, $c2, $c1, $c1, $cur, null, null, null],
            array_column($c->cells(), 1)
        );
        $this->assertSame(['█', ' '], [$c->cell(6, 0)[0], $c->cell(7, 0)[0]]);

        $wide = (new Typewriter('abcdefgh', 10.0))->shinyCursor([$cur, $c1, $c2], 3);
        $wide->advance(0.65); // step 6: f e d are color 1, c b a are color 2
        $c->clear();
        $wide->draw($c, 0, 0, $base);
        $this->assertSame([$c2, $c2, $c2, $c1, $c1, $c1, $cur, null, null, null], array_column($c->cells(), 1));

        $wide->skip(); // lands after the whole (wider) trail
        $c->clear();
        $wide->draw($c, 0, 0, $base);
        $this->assertSame($base, $c->cell(7, 0)[1]);
    }

    public function testShinyCursorWidthIsLimited(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new Typewriter('x', 10.0))->shinyCursor([Color::ansi(Color::WHITE)], 4);
    }

    public function testShinyCursorMovesDownAtNewlines(): void
    {
        $cur = Color::ansi(Color::WHITE);
        $c1 = Color::ansi(Color::YELLOW);
        $t = (new Typewriter("a\nb", 10.0))->shinyCursor([$cur, $c1]);
        $t->advance(0.35); // step 3: all shown
        $c = new Canvas(3, 2);
        $t->draw($c, 0, 0);
        $this->assertSame('b', $c->cell(0, 1)[0]);
        $this->assertSame($c1, $c->cell(0, 1)[1]);
        $this->assertSame(['█', $cur], [$c->cell(1, 1)[0], $c->cell(1, 1)[1]]);
        $this->assertNull($c->cell(0, 0)[1]); // 'a' is already settled
    }

    public function testShinyCursorCanBeTurnedOffAndSkipped(): void
    {
        $t = (new Typewriter('ab', 10.0))->shinyCursor([Color::ansi(Color::WHITE), Color::ansi(Color::RED)]);
        $t->skip();
        $c = new Canvas(3, 1);
        $t->draw($c, 0, 0);
        $this->assertNull($c->cell(1, 0)[1]); // skip lands after the whole trail
        $t->shinyCursor([]);
        $c->clear();
        $t->draw($c, 0, 0);
        $this->assertSame(Ansi::REVERSE | Ansi::BLINK, $c->cell(2, 0)[3]); // the plain blinking cursor again
    }

    public function testTypewriterTiming(): void
    {
        $t = new Typewriter("ab\ncd", 10.0);
        $c = new Canvas(5, 3);
        $t->advance(0.15);
        $t->draw($c, 0, 0);
        $this->assertSame('a', $c->cell(0, 0)[0]);
        $this->assertNotSame('b', $c->cell(1, 0)[0]); // cursor sits here instead
        $this->assertFalse($t->done());
        $t->advance(0.5);
        $c->clear();
        $t->draw($c, 0, 0);
        $this->assertSame(['c', 'd'], [$c->cell(0, 1)[0], $c->cell(1, 1)[0]]);
        $this->assertTrue($t->done());

        $modem = Typewriter::baud(str_repeat('x', 30), 300); // 300 baud = 30 chars/second
        $modem->advance(0.5);
        $this->assertFalse($modem->done());
        $modem->advance(0.5);
        $this->assertTrue($modem->done());

        $skipped = Typewriter::baud(str_repeat('x', 3000), 300);
        $skipped->skip();
        $this->assertTrue($skipped->done());
    }

    public function testTextAreaEditsLinesAndSavesOnItsKey(): void
    {
        $t = new TextArea(0, 0, 4, 2, 'ctrl-x', "ab\ncd");
        $this->assertSame([1, 2], $t->cursor()); // starts at the end of the text
        foreach (['up', 'end', 'enter', 'x', 'down', 'home', 'backspace'] as $k) {
            $this->assertFalse($t->handle($k));
        }
        $this->assertSame("ab\nxcd", $t->text()); // enter made a line for x; backspace joined "cd" onto it
        $this->assertSame([1, 1], $t->cursor());
        $t->handle('home');
        $t->handle('backspace');
        $this->assertSame('abxcd', $t->text());
        $this->assertSame([0, 2], $t->cursor());
        $t->handle('delete');
        $t->handle('tab'); // not typed: tab is for moving the focus
        $this->assertSame('abcd', $t->text());
        $this->assertTrue($t->handle('ctrl-x'));
        $this->assertFalse($t->handle('ctrl-d'));
        $t->setText("1\n2\n3\n4\n5");
        $t->handle('pagedown');
        $t->handle('pagedown');
        $c = new Canvas(6, 3);
        $t->active = false;
        $t->draw($c);
        $this->assertSame(['4', '5'], [$c->cell(0, 0)[0], $c->cell(0, 1)[0]]); // scrolled to keep the cursor in view
    }

    public function testChoicesCheckboxesAndRadioButtons(): void
    {
        $box = new Choices(0, 0, ['a', 'b', 'c']);
        $this->assertSame([], $box->checked());
        $this->assertTrue($box->handle('space'));
        $box->handle('up'); // wraps to the last
        $this->assertTrue($box->handle('enter'));
        $this->assertSame([0, 2], $box->checked());
        $box->handle('space');
        $this->assertSame([0], $box->checked());
        $this->assertFalse($box->handle('x'));
        $c = new Canvas(10, 3);
        $box->draw($c);
        $row = function (int $y) use ($c): string {
            $s = '';
            for ($x = 0; $x < 5; $x++) {
                $s .= $c->cell($x, $y)[0];
            }

            return $s;
        };
        $this->assertSame(['[X] a', '[ ] b'], [$row(0), $row(1)]);

        $radio = new Choices(0, 0, ['x', 'y'], false, ...Choices::UTF8_RADIO);
        $this->assertSame([0], $radio->checked()); // one is always on
        $radio->handle('down');
        $this->assertTrue($radio->handle('space'));
        $this->assertFalse($radio->handle('space')); // already on
        $this->assertSame([1], $radio->checked());
        $radio->set(1, false); // ignored: a radio group can't be emptied
        $this->assertSame([1], $radio->checked());
        $c = new Canvas(10, 2);
        $radio->draw($c);
        $cells = [$c->cell(0, 0)[0], $c->cell(1, 0)[0], $c->cell(2, 0)[0], $c->cell(0, 1)[0]];
        $this->assertSame(['○', ' ', 'x', '◉'], $cells); // no borders in the utf-8 format
        $this->assertEquals(Color::ansi(Color::LIGHT_GREEN), $c->cell(0, 1)[1]);
    }

    public function testMaskedFieldOfOneClassDropsEverythingElse(): void
    {
        $f = new MaskedField(0, 0, 'User:', 'aaaaaa');
        $f->type('ab-c !1_d');
        $this->assertSame('abc1d', $f->value());
        $this->assertSame(5, $f->cursor());
        $n = new MaskedField(0, 0, 'Amount:', '9999');
        $n->type('x1y2.3');
        $this->assertSame('123', $n->value());
        $this->assertSame(3, $n->cursor());
    }

    public function testMaskedFieldFormatsAPhoneNumber(): void
    {
        $f = new MaskedField(0, 0, 'Phone:', MaskedField::PHONE_INTL);
        $f->type('46-701234567');
        $this->assertSame('+46-701 234 567', $f->value()); // the dash ended the country code after two digits
        $this->assertSame('46701234567', $f->raw());
        $this->assertTrue($f->complete());
        $this->assertTrue($f->handle('enter'));

        $f->clear();
        $f->type('467x01234'); // three digits fill the country code; x fits nowhere and is refused
        $this->assertSame('+467-012 34', $f->value());
        $this->assertFalse($f->complete()); // the national part needs six digits
        $this->assertFalse($f->handle('enter'));
        $f->handle('backspace');
        $f->handle('backspace');
        $this->assertSame('+467-012', $f->value());
        $this->assertSame(9, $f->cursor()); // on the first digit after the space, not on the space
        $f->handle('backspace');
        $this->assertSame('+467-01', $f->value()); // backspace jumped over the space
    }

    public function testMaskedFieldRightSkipsOptionalSlots(): void
    {
        $f = new MaskedField(0, 0, 'Phone:', MaskedField::PHONE_INTL);
        $f->type('46');
        $f->handle('right');
        $this->assertSame(5, $f->cursor()); // past the empty third digit and the dash
        $f->type('701234');
        $this->assertSame('+46-701 234', $f->value());
        $this->assertTrue($f->complete());
        $f->handle('backspace');
        $f->handle('backspace');
        $f->handle('backspace');
        $this->assertSame('+46-701', $f->value());
        $f->handle('home');
        $f->handle('right');
        $f->handle('right');
        $f->type('7'); // fill the skipped third digit afterwards
        $this->assertSame('+467-701', $f->value());
        $f->handle('left');
        $f->handle('left');
        $f->handle('delete');
        $this->assertSame('+47-701', $f->value()); // an empty optional slot drops out of the value
        $f->handle('end');
        $this->assertSame(9, $f->cursor()); // after the last typed digit, jumping the space
    }

    public function testMaskedFieldCursorNeverStopsOnASeparator(): void
    {
        $t = new MaskedField(0, 0, 'Time:', MaskedField::TIME);
        $t->type('12');
        $this->assertSame(3, $t->cursor()); // jumped over the colon
        $t->handle('left');
        $this->assertSame(1, $t->cursor());
        $t->handle('right');
        $this->assertSame(3, $t->cursor());
        $t->handle('backspace');
        $this->assertSame(1, $t->cursor());
        $this->assertSame('1', $t->value());
        $t->type('3:45'); // typing the colon at a slot is refused, not a jump backwards
        $this->assertSame('13:45', $t->value());
        $t->handle('left');
        $t->handle('left');
        $t->handle('left');
        $this->assertSame(1, $t->cursor()); // 5 (the end), 4, 3, then over the colon to 1
        $t->handle('left');
        $t->handle('left');
        $this->assertSame(0, $t->cursor()); // nothing before the first slot
        $p = new MaskedField(0, 0, 'P', MaskedField::PHONE_INTL);
        $this->assertSame(1, $p->cursor()); // starts after the leading +
        $t->clear();
        for ($i = 0; $i < 10; $i++) {
            $t->handle('right'); // more presses than the field has slots
        }
        $this->assertSame(5, $t->cursor()); // stops just past the last slot (the block is drawn on the last one)
        $t->handle('left');
        $this->assertSame(4, $t->cursor());
        $t->handle('end');
        $t->handle('right');
        $t->handle('backspace');
        $this->assertSame(0, $t->cursor()); // empty field: end is the first slot; right, then backspace back to it
    }

    public function testMaskedFieldBackspacesOverATypedSeparatorAndDraws(): void
    {
        $f = new MaskedField(0, 0, 'IP', MaskedField::IPV4);
        $f->type('10.0.0.255');
        $this->assertSame('10.0.0.255', $f->value());
        $f->clear();
        $f->type('10.');
        $f->handle('backspace');
        $this->assertSame('10', $f->value()); // back over the dot to the empty third digit; the next digit goes on 10
        $f->handle('5');
        $this->assertSame('105', $f->value());
        $f->handle('esc');
        $this->assertSame('', $f->value());

        $d = new MaskedField(0, 0, 'D', '\\0LL-0');
        $d->type('0ab5');
        $this->assertSame('0ab-5', $d->value()); // \0 is a literal zero
        $c = new Canvas(12, 1);
        $t = new MaskedField(0, 0, 'T', MaskedField::TIME);
        $t->type('1');
        $t->active = false;
        $t->draw($c);
        $row = '';
        for ($x = 0; $x < 7; $x++) {
            $row .= $c->cell($x, 0)[0];
        }
        $this->assertSame('T 1_:__', $row);
    }

    public function testInvalidRecolorsAFieldUntilValidAndAreaSaysWhereItIs(): void
    {
        $red = Color::ansi(Color::RED);
        $blue = Color::ansi(Color::BLUE);
        $yellow = Color::ansi(Color::YELLOW);
        $p = new Prompt(2, 3, 'Name:', 5);
        $this->assertSame([8, 3, 5, 1], $p->area());
        $p->active = false;
        $p->handle('a');
        $p->invalid();
        $this->assertTrue($p->isInvalid());
        $c = new Canvas(20, 5);
        $p->draw($c);
        $this->assertEquals([$p->fg, $red], array_slice($c->cell(8, 3), 1, 2)); // red background, own text color
        $this->assertEquals($red, $c->cell(12, 3)[2]); // the whole field, not only the text
        $p->invalid($yellow);
        $p->draw($c);
        $this->assertEquals([$yellow, $blue], array_slice($c->cell(8, 3), 1, 2)); // only the text color
        $p->valid();
        $p->draw($c);
        $this->assertEquals([$p->fg, $blue], array_slice($c->cell(8, 3), 1, 2));
        $this->assertFalse($p->isInvalid());

        $m = new MaskedField(0, 0, 'T', MaskedField::TIME);
        $this->assertSame([2, 0, 5, 1], $m->area()); // exactly the mask's width
        $m->type('1');
        $m->active = false;
        $m->invalid(null, $yellow);
        $m->draw($c);
        $this->assertEquals([$m->fg, $yellow], array_slice($c->cell(2, 0), 1, 2));
        $this->assertEquals([$m->hintFg, $yellow], array_slice($c->cell(3, 0), 1, 2)); // placeholders keep their color

        $t = new TextArea(1, 1, 4, 2);
        $this->assertSame([1, 1, 4, 2], $t->area());
        $t->invalid();
        $t->active = false;
        $t->draw($c);
        $this->assertEquals($red, $c->cell(4, 2)[2]);
    }

    public function testFullFieldsShowAllTheirTextWithTheCursorOnTheLastCharacter(): void
    {
        $row = function (Canvas $c, int $from, int $n): string {
            $s = '';
            for ($x = $from; $x < $from + $n; $x++) {
                $s .= $c->cell($x, 0)[0] . ($c->cell($x, 0)[3] & Ansi::REVERSE ? '*' : '');
            }

            return $s;
        };
        $p = new Prompt(0, 0, 'N:', 5);
        foreach (['a', 'b', 'c', 'd', 'e'] as $k) {
            $p->handle($k);
        }
        $c = new Canvas(12, 1);
        $p->draw($c);
        $this->assertSame('abcde*  ', $row($c, 3, 7)); // nothing scrolled away, the field ends after e
        $this->assertSame([3, 0, 5, 1], $p->area());

        $m = new MaskedField(0, 0, 'T', MaskedField::TIME);
        $m->type('1234');
        $c = new Canvas(12, 1);
        $m->draw($c);
        $this->assertSame('12:34*  ', $row($c, 2, 7));
        $this->assertNull($c->cell(7, 0)[2]); // no blue cell after the field
        $m->handle('backspace');
        $this->assertSame('12:3', $m->value()); // backspace takes the character the cursor was on
    }
    public function testProgressBarFillsItsShareOfTheWidth(): void
    {
        $bar = new ProgressBar(1, 0, 10, 3, 4, null, Color::ansi(Color::BLUE), '-', null, null, '=');
        $c = new Canvas(12, 1);
        $bar->draw($c);
        $row = implode('', array_map(function (int $x) use ($c): string {
            return $c->cell($x, 0)[0];
        }, range(0, 11)));
        $this->assertSame(' =======--- ', $row); // 3/4 of 10, rounded down
        $this->assertEquals(Color::ansi(Color::BLUE), $c->cell(8, 0)[2]);
        foreach ([[-5, 0], [99, 10], [0, 0]] as [$value, $filled]) {
            $bar->value = $value;
            $this->assertSame($filled, $bar->filled());
        }
        $bar->max = 0;
        $this->assertSame(10, $bar->filled());
    }
    public function testHalfStepProgressBarEndsInAHalfCellOnTheTrackColor(): void
    {
        $bar = new HalfStepProgressBar(0, 0, 4, 5, 8); // 5/8 of 8 halves: 2 full cells and a half
        $this->assertSame(5, $bar->halves());
        $c = new Canvas(5, 1);
        $bar->draw($c);
        $this->assertSame(['█', '█', '▌', '█', ' '], array_map(function (int $x) use ($c): string {
            return $c->cell($x, 0)[0];
        }, range(0, 4)));
        $edge = [Color::ansi(Color::LIGHT_MAGENTA), Color::ansi(Color::MAGENTA)]; // fill on track
        $this->assertEquals($edge, array_slice($c->cell(2, 0), 1, 2));
        $this->assertEquals(Color::ansi(Color::MAGENTA), $c->cell(3, 0)[1]);
        $bar->value = 8;
        $this->assertSame(8, $bar->halves());
    }
    public function testSpinnerLoopsThroughItsFramesAtItsInterval(): void
    {
        $s = new Spinner(1, 0, Spinner::ASCII_SPIN, null, null, 100000);
        $seen = [];
        for ($i = 0; $i < 9; $i++) {
            $seen[] = $s->frame();
            $s->advance(0.1);
        }
        $this->assertSame(['-', '\\', '|', '/', '-', '\\', '|', '/', '-'], $seen);
        $s->advance(0.05); // half an interval: still the same frame
        $this->assertSame('\\', $s->frame());
        $this->assertSame(Spinner::BLOCK, Spinner::pingpong(['░', '▒', '▓', '█']));
        $this->assertSame(['x'], Spinner::pingpong(['x']));
        $b = new Spinner(0, 0, Spinner::BLOCK, Color::ansi(Color::YELLOW));
        $b->advance(0.35);
        $c = new Canvas(2, 1);
        $b->draw($c);
        $this->assertSame('█', $c->cell(0, 0)[0]);
        $this->assertEquals(Color::ansi(Color::YELLOW), $c->cell(0, 0)[1]);
    }
    private function treeRows(Tree $t, int $w, int $h): array
    {
        $c = new Canvas($w, $h);
        $t->draw($c);
        $rows = [];
        for ($y = 0; $y < $h; $y++) {
            $rows[] = rtrim(implode('', array_map(function (int $x) use ($c, $y): string {
                return $c->cell($x, $y)[0];
            }, range(0, $w - 1))));
        }

        return $rows;
    }

    public function testTreeDrawsOpenBranchesWithGuides(): void
    {
        $items = ['Files' => ['Uploads' => ['demo.zip', 'tune.mod'], 'readme.txt'], 'Messages', 'Doors' => []];
        $t = new Tree(0, 0, 20, 7, $items, true);
        $this->assertSame([
            '▾ Files',
            '├─ ▾ Uploads',
            '│  ├─ demo.zip',
            '│  └─ tune.mod',
            '└─ readme.txt',
            'Messages',
            '▾ Doors',
        ], $this->treeRows($t, 20, 7));
        $t->guides = Tree::ASCII;
        $this->assertSame('|  `- tune.mod', $this->treeRows($t, 20, 7)[3]);
    }

    public function testTreeKeysOpenCloseMoveAndPick(): void
    {
        $t = new Tree(0, 0, 20, 5, ['Files' => ['Uploads' => ['demo.zip'], 'readme.txt'], 'Messages']);
        $this->assertSame(['▸ Files', 'Messages'], array_slice($this->treeRows($t, 20, 5), 0, 2)); // closed
        $t->handle('right');                                        // opens Files
        $t->handle('right');                                        // steps into it
        $this->assertSame(['Files', 'Uploads'], $t->selected());
        $this->assertFalse($t->handle('enter'));                    // enter on a branch opens it
        $t->handle('down');
        $this->assertTrue($t->handle('enter'));                     // and on a leaf picks it
        $this->assertSame(['Files', 'Uploads', 'demo.zip'], $t->selected());
        $t->handle('left');                                         // a leaf: out to its parent
        $this->assertSame(['Files', 'Uploads'], $t->selected());
        $t->handle('down');
        $t->handle('up');
        $t->handle('up');                                           // on Files
        $t->handle('space');                                        // closes it
        $this->assertSame(['▸ Files', 'Messages'], array_slice($this->treeRows($t, 20, 5), 0, 2));
        $t->handle('end');
        $this->assertSame(['Messages'], $t->selected());
    }

    public function testTreeFocusInsideAClosedBranchMovesToItAndDuplicatesAreFine(): void
    {
        $t = new Tree(0, 0, 20, 5, ['A' => ['x', 'x'], 'B' => ['x']], true);
        $t->handle('down');
        $t->handle('down');                                         // the second x under A
        $this->assertSame(['A', 'x'], $t->selected());
        $t->handle('up');
        $t->handle('up');
        $t->handle('left');                                         // closes A
        $t->handle('down');
        $this->assertSame(['B'], $t->selected());
        $t->handle('down');
        $this->assertSame(['B', 'x'], $t->selected());
    }

    public function testTreeScrollsToTheFocus(): void
    {
        $t = new Tree(0, 0, 10, 2, ['a', 'b', 'c', 'd']);
        $t->handle('end');
        $this->assertSame(['c', 'd'], $this->treeRows($t, 10, 2));
        $t->handle('home');
        $this->assertSame(['a', 'b'], $this->treeRows($t, 10, 2));
    }
    public function testStaticTreeLinesAreFullyOpen(): void
    {
        $items = ['Files' => ['Uploads' => ['demo.zip']], 'Messages'];
        $this->assertSame(['▾ Files', '└─ ▾ Uploads', '   └─ demo.zip', 'Messages'], Tree::lines($items));
        $this->assertSame(['- Files', '`- - Uploads', '   `- demo.zip', 'Messages'], Tree::lines($items, Tree::ASCII));
        $this->assertSame([], Tree::lines([]));
    }
    public function testTreeIdIsTheKeysOfThePickedNodeInTheArray(): void
    {
        $items = ['Files' => ['Uploads' => ['same.zip', 'same.zip'], 'x' => 'leaf by key'], 7 => 'Messages'];
        $t = new Tree(0, 0, 20, 9, $items, true);
        $t->handle('down');
        $t->handle('down');
        $t->handle('down');                                             // the second same.zip
        $this->assertSame(['Files', 'Uploads', 'same.zip'], $t->selected());
        $id = $t->selectedId();
        $this->assertSame(['Files', 'Uploads', 1], $id);
        $this->assertSame('same.zip', $items[$id[0]][$id[1]][$id[2]]);
        $t->handle('down');
        $this->assertSame(['Files', 'x'], $t->selectedId());           // a string key's leaf: titled by its key
        $t->handle('down');
        $this->assertSame([7], $t->selectedId());                       // the array's own keys, not positions
    }
    public function testMenuSeparatorsSpanTheWidthAndAreSkipped(): void
    {
        $m = new Menu(0, 0, [Menu::separator(), 'Read', Menu::separator(), 'Post', Menu::separator(['-', '=']), 'Bye']);
        $this->assertSame(1, $m->selected());                   // never starts on a separator
        $m->handle('down');
        $this->assertSame(3, $m->selected());                   // over the one in between
        $m->handle('down');
        $this->assertSame(5, $m->selected());
        $m->handle('down');
        $this->assertSame(1, $m->selected());                   // wraps past the one at the top
        $m->handle('up');
        $this->assertSame(5, $m->selected());
        $m->handle('home');
        $this->assertSame(1, $m->selected());
        $m->select(4);
        $this->assertSame(5, $m->selected());                   // select() on a separator: the next item
        $this->assertSame(3, $m->handle('p'));                   // hotkeys still work, indexes count separators
        $this->assertTrue($m->isSeparator(2));
        $this->assertSame('', $m->label(2));
        $this->assertSame(6, $m->width());                      // 'Read' + a space each side
        $c = new Canvas(8, 6);
        $m->draw($c);
        $row = function (int $y) use ($c): string {
            return implode('', array_map(function (int $x) use ($c, $y): string {
                return $c->cell($x, $y)[0];
            }, range(0, 5)));
        };
        $this->assertSame(['──────', '-=-=-=', ' Bye  '], [$row(2), $row(4), $row(5)]);
    }
    public function testMenuHeadingsAreSkippedTextThatCountsForTheWidth(): void
    {
        $m = new Menu(0, 0, [Menu::heading('Message areas'), 'Read', 'Post', Menu::heading('Files'), 'Get']);
        $this->assertSame(1, $m->selected());
        $m->handle('down');
        $m->handle('down');
        $this->assertSame(4, $m->selected());                   // over the heading
        $m->handle('down');
        $this->assertSame(1, $m->selected());                   // wraps past the one at the top
        $this->assertSame(15, $m->width());                     // the longest heading sets it, plus the spaces
        $this->assertTrue($m->isHeading(3));
        $this->assertFalse($m->isSeparator(3));
        $this->assertSame('Files', $m->label(3));
        $this->assertNull($m->handle('f'));                     // a heading's first letter is no hotkey
        $c = new Canvas(15, 5);
        $m->draw($c);
        $chars = array_map(function (int $x) use ($c): string {
            return $c->cell($x, 3)[0];
        }, [0, 1, 2, 6]);
        $this->assertSame([' ', 'F', 'i', ' '], $chars);          // once, not repeated
        $this->assertEquals(Color::ansi(Color::YELLOW), $c->cell(1, 3)[1]);
    }
    public function testMenuScrollsHeadingsAboveAnItemBackIntoView(): void
    {
        $items = [Menu::heading('Messages'), 'Read', 'Post', Menu::separator(), Menu::heading('Files'), 'Get', 'Put',
            Menu::separator()];
        $m = new Menu(0, 0, $items, 3);
        $first = function () use ($m): string {
            $c = new Canvas(12, 3);
            $m->draw($c);

            return trim(implode('', array_map(function (int $x) use ($c): string {
                return $c->cell($x, 0)[0];
            }, range(0, 11))));
        };
        $this->assertSame('Messages', $first());
        $m->handle('end');                                     // Put: the separator after it shows too
        $this->assertSame('Get', $first());
        $m->handle('up');                                      // Get: its heading and separator come back
        $this->assertSame('──────────', $first());
        $m->handle('home');                                    // Read: the Messages heading comes back
        $this->assertSame('Messages', $first());
        $m->handle('end');
        $m->handle('down');                                    // wrapping round to the top
        $this->assertSame('Messages', $first());
        $small = new Menu(0, 0, [Menu::heading('A'), Menu::heading('B'), 'x'], 1);
        $c = new Canvas(3, 1);
        $small->draw($c);
        $this->assertSame('x', $c->cell(1, 0)[0]);              // too small for the headings: the item wins
    }
}
