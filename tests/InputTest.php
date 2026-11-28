<?php

declare(strict_types=1);

namespace Nitzer\Tests;

use Nitzer\Input;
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
        $this->assertSame([['a', 'b'], ''], Input::parse("a\e[<0;10;5Mb\e[99~\xFF"));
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
