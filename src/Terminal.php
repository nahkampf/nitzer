<?php

declare(strict_types=1);

namespace Nitzer;

/**
 * The terminal: output, size, and full-screen setup/teardown (stty raw mode, alt screen on xterm).
 * Line-oriented scripts only need write()/size(), never enter().
 *
 * Where it runs (Config input):
 *   a tty or pty (local, ssh, a telnetd or BBS that gives the program a pty): 'auto', 'stty' or 'readline'
 *   a telnet connection on the streams (inetd, a BBS door with the socket): 'telnet'
 *   a connection without telnet on the streams (a BBS that does the protocol itself): 'raw'
 * On a connection there is no stty and no signals: enter() negotiates (telnet), the size comes from the client
 * (telnet NAWS, else a cursor position report, else 80x25), Ctrl-C is the 'ctrl-c' key, and Input must be
 * $terminal->input(). On telnet the client also names its terminal (TTYPE), and the Config options left on
 * 'auto' (terminal, colors, charset) are decided again from that, so config() and ansi() can change in enter()
 * (Screen and Console ask for them every time). With charset cp437, write() sends CP437 bytes and input() reads
 * them. A socket a BBS passes as a number opens with fopen('php://fd/N', 'r+').
 */
final class Terminal
{
    private const HANDSHAKE = 0.5; // seconds to wait for the client's window size

    private $config;
    private $ansi;
    private $out;
    private $in;
    private $entered = false;
    private $saved = '';
    private $readline = false;
    private $hooked = false;
    /** @var bool|null true: SIGWINCH says when to look; false: look once a second; null: not asked yet */
    private $winch;
    /** @var float when the size was last looked up; 0 = look now */
    private $checked = 0.0;
    /** @var int[] */
    private $known = [80, 25];
    /** @var Telnet|null */
    private $telnet;
    /** @var int[]|null the size a cursor position report gave (on a connection) */
    private $reported;
    /** @var bool mouse reports wanted (Config mouse, then mouse()) */
    private $mouse;
    /** @var bool the old title is saved on the terminal's title stack, to put back */
    private $titled = false;
    /** @var float when the bytes written so far are done sending at the Config baud rate */
    private $due = 0.0;

    /**
     * @param resource|null $out defaults to STDOUT
     * @param resource|null $in  defaults to STDIN
     */
    public function __construct(Config $config, $out = null, $in = null)
    {
        $this->config = $config;
        $this->ansi = new Ansi($config);
        $this->out = $out ?? STDOUT;
        $this->in = $in ?? STDIN;
        if ($config->input() === 'telnet') {
            $this->telnet = new Telnet($this->out);
        }
        $this->mouse = $config->mouse();
    }

    /**
     * Turn mouse reports on or off while running (Config mouse sets how it starts), or just ask: while it is on
     * the terminal sends clicks to the program instead of selecting text, so offer a key that turns it off for
     * copying. (Most terminals select anyway with Shift held; iTerm2 with Option.)
     *
     * @return bool whether it is on (now)
     */
    public function mouse(?bool $on = null): bool
    {
        if ($on !== null && $on !== $this->mouse) {
            $this->mouse = $on;
            if ($this->entered) {
                $this->write($on ? $this->ansi->mouseOn() : $this->ansi->mouseOff());
            }
        }

        return $this->mouse;
    }

    /**
     * Keyboard input from this terminal's stream (through the telnet filter on a telnet connection), with the
     * Config idle timeout.
     */
    public function input(): Input
    {
        return new Input($this->in, $this->telnet, $this->config->idle(), function (): bool {
            return $this->config->charset() === 'cp437';
        });
    }

    /**
     * Set the window title (xterm profile; nothing on the ansi one). The first call saves the old title, and
     * title(null) or leave() puts it back. Where the terminal has no title stack the old title can't come back
     * (Terminal.app, Windows Terminal): there the title stays until something sets another.
     */
    public function title(?string $title): void
    {
        if ($title === null) {
            if ($this->titled) {
                $this->titled = false;
                $this->write($this->ansi->titlePop());
            }

            return;
        }
        $push = $this->titled ? '' : $this->ansi->titlePush();
        $this->titled = $this->titled || $push !== '';
        $this->write($push . $this->ansi->title($title));
    }

    /** On a network connection ('telnet' or 'raw') rather than a tty. */
    public function remote(): bool
    {
        return in_array($this->config->input(), ['telnet', 'raw'], true);
    }

    public function config(): Config
    {
        return $this->config;
    }

    public function ansi(): Ansi
    {
        return $this->ansi;
    }

    public function write(string $s): void
    {
        if ($this->config->charset() === 'cp437') {
            $s = Cp437::encode($s);
        }
        $s = $this->telnet ? Telnet::escape($s) : $s;
        $baud = $this->config->baud();
        if ($baud === null) {
            @fwrite($this->out, $s); // @: a hung-up connection is not an error

            return;
        }
        // like a modem: 10 bits a byte (8N1), in pieces of about 10 ms so it trickles rather than jumps
        $rate = $baud / 10;
        foreach (str_split($s, max(1, (int) ($rate / 100))) as $part) {
            $this->due = max($this->due, microtime(true));
            $wait = $this->due - microtime(true);
            if ($wait > 0) {
                usleep((int) ($wait * 1e6));
            }
            @fwrite($this->out, $part);
            $this->due += strlen($part) / $rate;
        }
    }

    public function isTty(): bool
    {
        return function_exists('posix_isatty') && @posix_isatty($this->in) && @posix_isatty($this->out);
    }

    /** @return int[] [cols, rows] */
    public function size(): array
    {
        $fixed = $this->config->size();
        if ($fixed !== null) {
            return $fixed;
        }
        if ($this->remote()) {
            return ($this->telnet ? $this->telnet->size : null) ?? $this->reported ?? [80, 25];
        }
        if (
            $this->isTty()
            && preg_match('/^(\d+) (\d+)$/', (string) $this->stty('size'), $m)
            && (int) $m[1] > 0 && (int) $m[2] > 0 // a fresh pty can report 0 0
        ) {
            return [(int) $m[2], (int) $m[1]]; // stty prints rows first
        }

        return [max(1, (int) getenv('COLUMNS') ?: 80), max(1, (int) getenv('LINES') ?: 25)];
    }

    /**
     * The size now, cheap enough to ask every frame: size() runs stty, so this keeps the answer until the terminal
     * says it changed (SIGWINCH, with ext-pcntl) or, without pcntl, for a second. A fixed size never changes.
     *
     * @return int[] [cols, rows]
     */
    public function liveSize(): array
    {
        if ($this->config->size() !== null || $this->remote()) {
            return $this->size(); // fixed, or on a connection: what the client said, no lookup needed
        }
        if ($this->winch === null) {
            $this->winch = function_exists('pcntl_signal') && defined('SIGWINCH');
            if ($this->winch) {
                pcntl_async_signals(true);
                pcntl_signal(SIGWINCH, function (): void {
                    $this->checked = 0.0;
                });
            }
        }
        $now = microtime(true);
        if ($this->checked === 0.0 || (!$this->winch && $now - $this->checked >= 1.0)) {
            $this->checked = $now;
            $this->known = $this->size();
        }

        return $this->known;
    }

    /** Full-screen on: keypresses arrive instantly, no echo, cursor hidden, alt screen (xterm). */
    public function enter(): void
    {
        if ($this->entered) {
            return;
        }
        if ($this->remote()) {
            $this->entered = true;
            $this->hook();
            $this->handshake();
            $this->write($this->ansi->altScreenOn() . $this->ansi->cursorHide() . $this->modesOn());

            return;
        }
        if (!$this->isTty()) {
            throw new \RuntimeException('Nitzer full-screen mode needs an interactive terminal.');
        }
        $want = $this->config->input();
        $this->saved = $want === 'readline' ? '' : (string) $this->stty('-g');
        if ($this->saved !== '') {
            $this->stty('-icanon -echo min 1 time 0');
        } elseif ($want !== 'stty' && function_exists('readline_callback_handler_install')) {
            // readline puts the tty in char-at-a-time, no-echo mode itself; we read STDIN directly
            $this->readline = readline_callback_handler_install('', function (): void {
            });
        }
        if ($this->saved === '' && !$this->readline) {
            throw new \RuntimeException('Nitzer needs the stty command or ext-readline for keypress input.');
        }
        $this->entered = true;
        $this->hook();
        $this->write($this->ansi->altScreenOn());
        // Alacritty ignores a hide-cursor that arrives together with (or right after) the screen switch, so it
        // would draw the cursor after the last character written; give the switch a moment first.
        usleep(100000);
        $this->write($this->ansi->cursorHide() . $this->modesOn());
    }

    /** Restore everything enter() changed. Safe to call twice. */
    public function leave(): void
    {
        if (!$this->entered) {
            return;
        }
        $this->entered = false;
        $this->title(null);
        $a = $this->ansi;
        $s = ($this->mouse ? $a->mouseOff() : '') . ($this->config->paste() ? $a->pasteOff() : '') . $a->reset()
            . $a->cursorShow() . $a->altScreenOff();
        if ($this->config->terminal() !== 'xterm') {
            // no alt screen: leave the art, put the shell prompt below it
            [$w, $h] = $this->size();
            $s .= $a->moveTo($w, $h) . "\r\n";
        }
        $this->write($s);
        if ($this->remote()) {
            return;
        }
        if ($this->readline) {
            readline_callback_handler_remove();
            $this->readline = false;
        } else {
            $this->stty(escapeshellarg($this->saved));
        }
    }

    /**
     * Telnet: say what we want, then wait a moment for the window size and the terminal type. Without a size (or
     * on 'raw'), ask the terminal where the cursor ends up in the far corner. Keys typed meanwhile are dropped.
     */
    private function handshake(): void
    {
        $fixed = $this->config->size() !== null;
        if ($this->telnet) {
            fwrite($this->out, Telnet::hello());
            $deadline = microtime(true) + self::HANDSHAKE;
            while (
                (($this->telnet->size === null && !$fixed) || $this->telnet->type === null)
                && $this->read($deadline) !== null
            ) {
            }
            if ((string) $this->telnet->type !== '') {
                $this->config = $this->config->withTerminalType((string) $this->telnet->type);
                $this->ansi = new Ansi($this->config);
            }
        }
        if ($fixed || ($this->telnet && $this->telnet->size !== null)) {
            return;
        }
        $this->write($this->ansi->moveTo(999, 999) . "\e[6n");
        $got = '';
        $deadline = microtime(true) + self::HANDSHAKE;
        while (($d = $this->read($deadline)) !== null) {
            $got .= $d;
            if (preg_match('/\e\[(\d+);(\d+)R/', $got, $m) === 1 && (int) $m[1] > 0 && (int) $m[2] > 0) {
                $this->reported = [(int) $m[2], (int) $m[1]]; // the report is row;column
                break;
            }
        }
        $this->write($this->ansi->moveTo(1, 1));
    }

    /** Bytes from the connection before $deadline (through the telnet filter), null when time is up. */
    private function read(float $deadline): ?string
    {
        $wait = $deadline - microtime(true);
        $r = [$this->in];
        $w = $e = null;
        if ($wait <= 0 || @stream_select($r, $w, $e, 0, (int) ($wait * 1e6)) < 1) {
            return null;
        }
        $d = fread($this->in, 8192);
        if ($d === false || $d === '') {
            throw new \RuntimeException('Input closed');
        }

        return $this->telnet ? $this->telnet->filter($d) : $d;
    }

    /** Mouse reports and bracketed paste, as wanted. */
    private function modesOn(): string
    {
        return ($this->mouse ? $this->ansi->mouseOn() : '') . ($this->config->paste() ? $this->ansi->pasteOn() : '');
    }

    private function hook(): void
    {
        if ($this->hooked) {
            return;
        }
        $this->hooked = true;
        register_shutdown_function([$this, 'leave']);
        if (function_exists('pcntl_async_signals') && function_exists('pcntl_signal')) {
            pcntl_async_signals(true);
            foreach ([SIGINT, SIGTERM] as $sig) {
                pcntl_signal($sig, function (): void {
                    $this->leave();
                    exit(130);
                });
            }
        }
    }

    private function stty(string $args): ?string
    {
        $out = @shell_exec('stty ' . $args . ' 2>/dev/null');

        return is_string($out) ? trim($out) : null;
    }
}
