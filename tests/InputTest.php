<?php

declare(strict_types=1);

namespace Nitzer\Tests;

use Nitzer\IdleTimeout;
use Nitzer\Config;
use Nitzer\Input;
use Nitzer\Terminal;
use PHPUnit\Framework\TestCase;

final class InputTest extends TestCase
{
    public function testPlainKeys(): void
    {
        $this->assertSame(
            [['a', 'Z', 'space', 'enter', 'tab', 'backspace', 'ctrl-c', 'é', '€'], ''],
            Input::parse("aZ \r\t\x7f\x03é€")
        );
    }

    public function testMouseClicksInBothFormsAndTheWheelAsArrows(): void
    {
        $this->assertSame([[
            'mouse-left:12,5',          // SGR press at column 13, row 6 (1-based)
            'ctrl-mouse-right:0,0',
            'up', 'down', 'shift-down', // the wheel
            'mouse-left:11,4',          // the old form: three bytes, + 32
            'up',
        ], ''], Input::parse("\e[<0;13;6M\e[<0;13;6m\e[<18;1;1M\e[<64;5;5M\e[<65;5;5M\e[<69;1;1M"
            . "\e[M ,%\e[M#,%\e[M`!!"));          // the SGR release and the old-form release (3) are dropped
        // a drag (SGR, then the old form); a move without a button is dropped
        $this->assertSame(
            [['mouse-drag-left:2,2', 'mouse-drag-left:3,2'], ''],
            Input::parse("\e[<32;3;3M\e[<35;3;3M\e[M@$#")
        );
        $this->assertSame([[], "\e[M ,"], Input::parse("\e[M ,"));          // waits for its third byte
        $this->assertSame(['ctrl-left', 0, 0, 'press'], Input::mouse('ctrl-mouse-left:0,0'));
        $this->assertSame(['middle', 79, 24, 'press'], Input::mouse('mouse-middle:79,24'));
        $this->assertSame(['left', 3, 2, 'drag'], Input::mouse('mouse-drag-left:3,2'));
        $this->assertNull(Input::mouse('left'));
        $this->assertNull(Input::char('mouse-left:1,2'));
    }

    public function testIdleTimeoutThrowsAfterThatLongWithoutAKey(): void
    {
        [$in, $user] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP) ?: [null, null];
        $this->assertNotNull($in);
        $input = new Input($in, null, 0.3);
        $this->assertSame([], $input->poll(0.15));
        fwrite($user, 'a');
        $this->assertSame(['a'], $input->poll(0.15));           // a key: the clock starts again
        $this->assertSame([], $input->poll(0.15));
        $this->assertGreaterThan(0.0, (float) $input->left());  // 0.3 since the key has not passed yet
        $this->assertNull((new Input($in))->left());            // no timeout: never
        $this->expectException(IdleTimeout::class);
        $input->poll(0.3);
    }

    public function testAPasteIsOneKey(): void
    {
        $this->assertSame([['a', "paste:one\ntwo\nthree", 'b'], ''], Input::parse("a\e[200~one\r\ntwo\rthree\e[201~b"));
        $this->assertSame([[], "\e[200~half"], Input::parse("\e[200~half", true)); // waits for the end marker
        $this->assertSame("x\ny", Input::paste("paste:x\ny"));
        $this->assertNull(Input::paste('p'));
        $this->assertSame(['a', ' ', 'b', ' ', 'c'], Input::typed("a\nb\tc\x07"));
        $this->assertSame(['a', 'enter', 'b'], Input::typed("a\nb", true));
    }

    public function testCursorAndFunctionKeys(): void
    {
        $this->assertSame(
            [['up', 'f1', 'f5', 'f12', 'delete', 'pageup', 'home', 'shift-tab'], ''],
            Input::parse("\e[A\eOP\e[15~\e[24~\e[3~\e[5~\e[H\e[Z")
        );
    }

    public function testAnsiBbsPageKeys(): void
    {
        $this->assertSame([['pageup', 'pagedown', 'end', 'pagedown'], ''], Input::parse("\e[V\e[U\e[K\e[6~"));
    }

    public function testModifiers(): void
    {
        $this->assertSame(
            [['ctrl-right', 'alt-left', 'ctrl-shift-up', 'ctrl-f1', 'alt-x', 'alt-enter'], ''],
            Input::parse("\e[1;5C\e[1;3D\e[1;6A\e[1;5P\ex\e\r")
        );
    }

    public function testPartialInputWaits(): void
    {
        $this->assertSame([[], "\e"], Input::parse("\e"));
        $this->assertSame([[], "\e[1;"], Input::parse("\e[1;"));
        $this->assertSame([['a'], "\xC3"], Input::parse("a\xC3"));
        $this->assertSame([['é'], ''], Input::parse("\xC3\xA9"));
    }

    public function testFinalMakesLoneEscAKey(): void
    {
        $this->assertSame([['esc'], ''], Input::parse("\e", true));
        $this->assertSame([['esc', '['], ''], Input::parse("\e[", true));
    }

    public function testUnknownSequencesAreDropped(): void
    {
        $this->assertSame([['a', 'b'], ''], Input::parse("a\e[?1;2cb\e[99~\xFF"));
    }

    public function testCp437BytesAreCharacters(): void
    {
        $this->assertSame([['å', 'ä', 'ö'], ''], Input::parse("\x86\x84\x94", false, true));
        $this->assertSame([['─', 'a', 'alt-ä'], ''], Input::parse("\xC4a\e\x84", false, true));
        $this->assertSame([['paste:å' . "\n"], ''], Input::parse("\e[200~\x86\r\e[201~", false, true));
        // an old-form mouse report past column 94 has high bytes that are not characters
        $this->assertSame([['mouse-left:100,0'], ''], Input::parse("\e[M \x85!", false, true));
    }

    public function testTerminalInputFollowsTheCharset(): void
    {
        foreach (['cp437' => "\x86", 'utf-8' => 'å'] as $charset => $bytes) {
            $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
            $this->assertNotFalse($pair);
            $term = new Terminal(new Config(['input' => 'raw', 'charset' => $charset]), $pair[0], $pair[0]);
            fwrite($pair[1], $bytes);
            $this->assertSame(['å'], $term->input()->poll(0.5));
        }
    }

    public function testPollReadsAStream(): void
    {
        $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        $this->assertNotFalse($pair);
        $input = new Input($pair[0]);
        $this->assertSame([], $input->poll(0.0));
        fwrite($pair[1], "q\e[B");
        $this->assertSame(['q', 'down'], $input->poll(0.5));
        fwrite($pair[1], "\e"); // lone ESC resolves after the short wait
        $this->assertSame(['esc'], $input->poll(0.5));
    }
}
