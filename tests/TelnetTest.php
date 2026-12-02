<?php

declare(strict_types=1);

namespace Nitzer\Tests;

use Nitzer\Color;
use Nitzer\Config;
use Nitzer\Input;
use Nitzer\Telnet;
use Nitzer\Terminal;
use PHPUnit\Framework\TestCase;

final class TelnetTest extends TestCase
{
    private const NAWS_100X30 = "\xff\xfa\x1f\x00\x64\x00\x1e\xff\xf0";

    /** @return array{0: Telnet, 1: resource} */
    private function telnet(): array
    {
        $out = fopen('php://memory', 'w+');
        $this->assertNotFalse($out);

        return [new Telnet($out), $out];
    }

    public function testCommandsAreTakenOutOfTheKeys(): void
    {
        [$t] = $this->telnet();
        $this->assertSame("ab\xffc", $t->filter("a\xff\xfd\x01b\xff\xff\xff\xf1c")); // DO ECHO, IAC IAC, NOP
        $this->assertSame("x\x03", $t->filter("x\xff\xf4"));                       // interrupt = ctrl-c
        $this->assertNull($t->size);
    }

    public function testWindowSizeFirstAndAfterAResize(): void
    {
        [$t] = $this->telnet();
        $this->assertSame('k', $t->filter('k' . self::NAWS_100X30));
        $this->assertSame([100, 30], $t->size);
        $this->assertSame('', $t->filter("\xff\xfa\x1f\x00\xff\xff\x00\x28\xff\xf0")); // 255 wide, escaped
        $this->assertSame([255, 40], $t->size);
        $t->filter("\xff\xfa\x1f\x00\x00\x00\x00\xff\xf0");                    // 0 x 0: doesn't know
        $this->assertSame([255, 40], $t->size);
    }

    public function testACommandCutInTwoWaitsForTheRest(): void
    {
        [$t] = $this->telnet();
        $this->assertSame('a', $t->filter("a\xff\xfa\x1f\x00\x50"));
        $this->assertSame('b', $t->filter("\x00\x19\xff\xf0b"));
        $this->assertSame([80, 25], $t->size);
        $this->assertSame('', $t->filter("\xff"));
        $this->assertSame('', $t->filter("\xfb"));
        $this->assertSame('c', $t->filter("\x18c"));                               // WILL TTYPE, in three reads
    }

    public function testEnterIsOneCr(): void
    {
        [$t] = $this->telnet();
        $this->assertSame("a\rb\r", $t->filter("a\r\nb\r"));
        $this->assertSame("c\r\n", $t->filter("\0c\r\n\n"));                     // CR NUL across reads; a lone LF stays
    }

    public function testOptionsWeDidNotAskForAreRefused(): void
    {
        [$t, $out] = $this->telnet();
        $t->filter("\xff\xfb\x27\xff\xfd\x05\xff\xfd\x01\xff\xfb\x1f\xff\xfc\x27"); // WILL NEW-ENVIRON, DO 5...
        rewind($out);
        $this->assertSame("\xff\xfe\x27\xff\xfc\x05", stream_get_contents($out));  // DONT NEW-ENVIRON, WONT 5 only
        $this->assertSame("\xff\xfb\x01", substr(Telnet::hello(), 0, 3));
        $this->assertSame("a\xff\xffb", Telnet::escape("a\xffb"));
    }

    public function testCrLfIsOneEnterKey(): void
    {
        $this->assertSame([['a', 'enter', 'enter'], ''], Input::parse("a\r\n\n"));
    }

    /** @return resource[] the program's end and the client's end of a connection */
    private function connection(): array
    {
        $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        $this->assertNotFalse($pair);

        return $pair;
    }

    public function testTelnetTerminalNegotiatesAndFollowsTheClientsSize(): void
    {
        [$server, $client] = $this->connection();
        fwrite($client, "\xff\xfd\x01" . self::NAWS_100X30);                       // the client's replies
        $term = new Terminal(new Config(['input' => 'telnet', 'terminal' => 'ansi']), $server, $server);
        $term->enter();
        $this->assertSame([100, 30], $term->liveSize());
        $sent = fread($client, 8192);
        $this->assertStringStartsWith(Telnet::hello(), (string) $sent);
        $this->assertStringNotContainsString("\e[6n", (string) $sent);             // NAWS answered: no probe
        fwrite($client, "q\xff\xfa\x1f\x00\x78\x00\x28\xff\xf0");                 // a key, then a resize
        $this->assertSame(['q'], $term->input()->poll(0.5));
        $this->assertSame([120, 40], $term->liveSize());
        $term->leave();
    }

    public function testRawTerminalAsksWhereTheCursorEndsUp(): void
    {
        [$server, $client] = $this->connection();
        fwrite($client, "\e[30;100R");                                            // the answer, already waiting
        $term = new Terminal(new Config(['input' => 'raw', 'terminal' => 'ansi']), $server, $server);
        $term->enter();
        $this->assertSame([100, 30], $term->size());
        $this->assertStringContainsString("\e[999;999H\e[6n", (string) fread($client, 8192));
        $term->leave();
    }

    public function testMouseIsAskedForOnEnterAndTurnedOffOnLeave(): void
    {
        [$server, $client] = $this->connection();
        $term = new Terminal(Config::bbs(['input' => 'raw', 'mouse' => true]), $server, $server);
        $term->enter();
        $this->assertStringEndsWith("\e[?1000h\e[?1002h\e[?1006h", (string) fread($client, 8192));
        fwrite($client, "\e[<0;3;2M");
        $this->assertSame(['mouse-left:2,1'], $term->input()->poll(0.5));
        $this->assertFalse($term->mouse(false));                                   // off while running, to copy
        $this->assertSame("\e[?1006l\e[?1002l\e[?1000l", (string) fread($client, 8192));
        $this->assertFalse($term->mouse());
        $this->assertTrue($term->mouse(true));                                     // and on again
        $this->assertSame("\e[?1000h\e[?1002h\e[?1006h", (string) fread($client, 8192));
        $term->leave();
        $this->assertStringStartsWith("\e[?1006l\e[?1002l\e[?1000l", (string) fread($client, 8192));
    }

    public function testTheClientNamesItsTerminal(): void
    {
        [$t, $out] = $this->telnet();
        $t->filter("\xff\xfb\x18");                                             // WILL TTYPE
        rewind($out);
        $this->assertSame("\xff\xfa\x18\x01\xff\xf0", stream_get_contents($out)); // then SEND it
        $this->assertNull($t->type);
        $t->filter("\xff\xfa\x18\x00syncterm\xff\xf0");                         // IS syncterm
        $this->assertSame('syncterm', $t->type);
        [$t] = $this->telnet();
        $t->filter("\xff\xfc\x18");                                             // WONT TTYPE
        $this->assertSame('', $t->type);
    }

    public function testTheTerminalTypeDecidesTheAutoOptions(): void
    {
        [$server, $client] = $this->connection();
        fwrite($client, self::NAWS_100X30 . "\xff\xfa\x18\x00xterm-256color\xff\xf0");
        $term = new Terminal(new Config(['input' => 'telnet']), $server, $server);
        $this->assertSame(['ansi', 'cp437'], [$term->config()->terminal(), $term->config()->charset()]); // unknown yet
        $input = $term->input(); // made while still cp437: it follows the change
        $term->enter();
        $this->assertSame(['xterm', 'utf-8'], [$term->config()->terminal(), $term->config()->charset()]);
        $this->assertSame(Color::DEPTH_256, $term->config()->colors());
        fwrite($client, 'é');
        $this->assertSame(['é'], $input->poll(0.5));
        $term->leave();

        [$server, $client] = $this->connection();
        fwrite($client, self::NAWS_100X30 . "\xff\xfa\x18\x00ANSI\xff\xf0");
        $term = new Terminal(new Config(['input' => 'telnet', 'colors' => 16]), $server, $server);
        $term->enter();
        fread($client, 8192);
        $this->assertSame(['ansi', 'cp437'], [$term->config()->terminal(), $term->config()->charset()]);
        $term->write("─█é▼\u{00A0}e\u{0301}ą");     // nbsp is 0xFF: doubled on telnet; accents joined or dropped
        $accents = class_exists(\Normalizer::class) ? "\x82a" : 'e?';
        $this->assertSame("\xc4\xdb\x82v\xff\xff" . $accents, fread($client, 8192));
        fwrite($client, "\x86\x84\x94");
        $this->assertSame(['å', 'ä', 'ö'], $term->input()->poll(0.5));
        $term->leave();
    }

    public function testAFixedSizeAsksNothing(): void
    {
        [$server, $client] = $this->connection();
        $term = new Terminal(Config::bbs(['input' => 'raw']), $server, $server);
        $term->enter();
        $this->assertSame([80, 25], $term->size());
        $this->assertStringNotContainsString("\e[6n", (string) fread($client, 8192));
        $term->leave();
    }
}
