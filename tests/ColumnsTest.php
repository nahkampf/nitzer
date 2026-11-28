<?php

declare(strict_types=1);

namespace Nitzer\Tests;

use Nitzer\Columns;
use PHPUnit\Framework\TestCase;

final class ColumnsTest extends TestCase
{
    public function testFitsAsManyColumnsAsPossible(): void
    {
        $this->assertSame(['a  b  c  d  e'], Columns::lines(['a', 'b', 'c', 'd', 'e'], 20));
        $this->assertSame(['aa  dd', 'bb  ee', 'cc'], Columns::lines(['aa', 'bb', 'cc', 'dd', 'ee'], 8));
    }

    public function testFillsDownThenAcrossWithAnExplicitCount(): void
    {
        $this->assertSame(['a  c  e', 'b  d'], Columns::lines(['a', 'b', 'c', 'd', 'e'], 80, 3));
        $this->assertSame(['a  c  e', 'b  d'], Columns::lines(['a', 'b', 'c', 'd', 'e'], 80, 4)); // 4 would leave a gap
        $this->assertSame(['a', 'b'], Columns::lines(['a', 'b'], 80, 1));
        $this->assertSame(['ab  c'], Columns::lines(['ab', 'c'], 80, 9)); // never more columns than items
    }

    public function testColumnsAreAsWideAsTheirWidestItemAndGapIsConfigurable(): void
    {
        $this->assertSame(['one    three', 'two    four'], Columns::lines(['one', 'two', 'three', 'four'], 80, 2, 4));
        $this->assertSame(['ac', 'bd'], Columns::lines(['a', 'b', 'c', 'd'], 2, 2, 0)); // down first, no gap
    }

    public function testEdgeCases(): void
    {
        $this->assertSame([], Columns::lines([], 80));
        $this->assertSame(['abcdefghij', 'x'], Columns::lines(['abcdefghij', 'x'], 5)); // too wide: one column, uncut
        foreach (Columns::lines(['a', 'bb', 'ccc', 'dddd', 'e', 'f', 'g'], 12) as $line) {
            $this->assertSame(rtrim($line), $line);
            $this->assertLessThanOrEqual(12, strlen($line));
        }
        $this->assertSame(['1  2'], Columns::lines([1, 2], 10)); // not just strings
    }
    public function testRowsKeepTheirLinesAndLineUpTheirCells(): void
    {
        $rows = [['Gary', 'Mary', 'Larry'], [1.2, 4.3, 0.1], [9.1, 3.0, 'x']];
        $this->assertSame(['Gary  Mary  Larry', '1.2   4.3   0.1', '9.1   3     x'], Columns::lines($rows, 80));
        $this->assertSame(['a b', 'cc'], Columns::lines([['a', 'b'], ['cc']], 80, null, 0)); // ragged, no gap
    }
}
