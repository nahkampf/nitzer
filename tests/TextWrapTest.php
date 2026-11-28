<?php

declare(strict_types=1);

namespace Nitzer\Tests;

use Nitzer\Text;
use PHPUnit\Framework\TestCase;

final class TextWrapTest extends TestCase
{
    public function testPlainWrapIsUnchanged(): void
    {
        $this->assertSame(['the quick', 'brown fox'], Text::wrap('the quick brown fox', 10));
        $this->assertSame(['abcd', 'efgh', 'ij'], Text::wrap('abcdefghij', 4));
        $this->assertSame(['one', '', 'two'], Text::wrap("one\n\ntwo", 10));
    }

    public function testHyphenatedHardSplitStillFits(): void
    {
        $this->assertSame(['abc-', 'def-', 'ghij'], Text::wrap('abcdefghij', 4, true));
        $this->assertSame(['a', 'b', 'c'], Text::wrap('abc', 1, true)); // no room for a hyphen at width 1
    }

    public function testBreaksAtExistingHyphensWithoutAddingOne(): void
    {
        $this->assertSame(['state-of-', 'the-art'], Text::wrap('state-of-the-art', 10, true));
    }

    public function testBreaksAtSyllablesAndKeepsAllLettersInWidth(): void
    {
        $lines = Text::wrap('normal extraordinary håndværker', 10, true);
        foreach ($lines as $line) {
            $this->assertLessThanOrEqual(10, Text::width($line));
        }
        $this->assertSame('normalextraordinaryhåndværker', str_replace(['-', ' '], '', implode('', $lines)));
        $this->assertContains('extraordi-', $lines);
        $this->assertSame(['x123456-', '789'], Text::wrap('x123456789', 8, true)); // digits: only the hard cut
    }

    public function testJustifyMakesExactWidthExceptTheLastLine(): void
    {
        $this->assertSame(
            ['the   quick', 'brown   fox', 'jumps'],
            Text::wrap('the quick brown fox jumps', 11, false, 'justify')
        );
        // a line with one word is left alone, and so are blank lines between paragraphs
        $this->assertSame(['Hello', 'wonderful', 'world'], Text::wrap('Hello wonderful world', 10, false, 'justify'));
        $this->assertSame(['aa   bb', 'cc dd', '', 'ee ff'], Text::wrap("aa bb cc dd\n\nee ff", 7, false, 'justify'));
        // the extra spaces go to the first gaps
        $this->assertSame(['a  b  cc', 'dd'], Text::wrap('a b cc dd', 8, false, 'justify'));
    }

    public function testRightAndCenter(): void
    {
        $this->assertSame(['    hi there'], Text::wrap('hi there', 12, false, 'right'));
        $this->assertSame(['  hi there'], Text::wrap('hi there', 12, false, 'center'));
    }

    public function testBadAlignmentThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Text::wrap('x', 5, false, 'diagonal');
    }

    public function testNothingIsLostOrWideForAnyOption(): void
    {
        $words = ['internationalization', 'extraordinary', 'a', 'to', 'state-of-the-art', 'Mädchenschule', 'på'];
        mt_srand(3);
        for ($i = 0; $i < 300; $i++) {
            $text = '';
            for ($k = mt_rand(1, 15); $k--;) {
                $text .= $words[mt_rand(0, count($words) - 1)] . ' ';
            }
            $text = rtrim($text);
            $width = mt_rand(2, 25);
            foreach ([[false, 'left'], [true, 'left'], [true, 'justify'], [true, 'right']] as [$hyphenate, $align]) {
                $lines = Text::wrap($text, $width, $hyphenate, $align);
                foreach ($lines as $n => $line) {
                    $this->assertLessThanOrEqual($width, Text::width($line));
                    if ($align === 'justify' && $n < count($lines) - 1 && strpos(trim($line), ' ') !== false) {
                        $this->assertSame($width, Text::width($line));
                    }
                }
                $this->assertSame(
                    str_replace([' ', '-'], '', $text),
                    str_replace([' ', '-'], '', implode('', $lines))
                );
            }
        }
    }
}
