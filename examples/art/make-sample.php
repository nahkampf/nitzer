<?php

// Writes examples/art/sample.ans: a small piece of ANSI art in raw CP437 bytes with a SAUCE record,
// made to exercise the loader (shading, cursor forward, a full 80 column line, iCE colors, scrolling).
//   php examples/art/make-sample.php
declare(strict_types=1);

$esc = "\e[";
$nl = "\r\n";
$out = '';

// a gradient banner: each of the 16 colors as a block, then shading in bright colors
$out .= $esc . '0m' . $nl;
for ($row = 0; $row < 2; $row++) {
    $out .= '  ';
    for ($c = 0; $c < 16; $c++) {
        $out .= $esc . ($c < 8 ? '0;' . (30 + $c) : '1;' . (30 + $c - 8)) . 'm' . str_repeat("\xDB", 4);
    }
    $out .= $esc . '0m' . $nl;
}
$out .= $nl;

// the title in double-line box characters
$inner = 34;
$line = function (string $text, string $color) use ($esc, $inner): string {
    return "  \xBA" . $esc . $color . 'm' . str_pad($text, $inner, ' ', STR_PAD_BOTH) . $esc . '1;36m' . "\xBA\r\n";
};
$out .= $esc . '1;36m' . "  \xC9" . str_repeat("\xCD", $inner) . "\xBB" . $nl;
$out .= $line('N I T Z E R', '1;37') . $line('textmode art for PHP 7.1+', '0;35');
$out .= "  \xC8" . str_repeat("\xCD", $inner) . "\xBC" . $esc . '0m' . $nl . $nl;

// shading: light, medium, dark, full block
foreach ([31, 32, 34] as $color) {
    $out .= $esc . '1;' . $color . 'm  ' . str_repeat("\xB0", 12) . str_repeat("\xB1", 12)
        . str_repeat("\xB2", 12) . str_repeat("\xDB", 12) . $esc . '0m' . $nl;
}
$out .= $nl;

// cursor forward skips columns instead of writing spaces
$out .= $esc . '0;33m' . '  left' . $esc . '20C' . $esc . '1;33m' . 'right' . $esc . '0m' . $nl;

// iCE colors: blink + a dark background means a bright background when the iCE flag is set
$out .= '  ';
for ($c = 0; $c < 8; $c++) {
    $out .= $esc . '5;1;37;' . (40 + $c) . 'm  ' . $c . '  ';
}
$out .= $esc . '0m' . $nl . $nl;

// a line that is exactly 80 characters, then CR LF: it must stay one line
$out .= $esc . '0;32m' . str_repeat("\xC4", 80) . $esc . '0m' . $nl;

// enough rows to scroll
for ($i = 1; $i <= 30; $i++) {
    $out .= $esc . '0;3' . (1 + $i % 6) . 'm' . sprintf('  line %02d  ', $i)
        . $esc . '1;3' . (1 + $i % 6) . 'm' . str_repeat("\xDB\xB2\xB1\xB0", $i % 10 + 1) . $esc . '0m' . $nl;
}
$out .= $nl . $esc . '1;37m' . '  The end. Press esc to go back.' . $esc . '0m' . $nl;

$sauce = 'SAUCE00' . str_pad('Nitzer sample', 35) . str_pad('Nitzer', 20) . str_pad('', 20) . date('Ymd')
    . pack('V', strlen($out)) . chr(1) . chr(1) . pack('v4', 80, 0, 0, 0) . chr(0) . chr(1) . str_repeat("\0", 22);

file_put_contents(__DIR__ . '/sample.ans', $out . "\x1A" . $sauce);
echo "wrote examples/art/sample.ans\n";
