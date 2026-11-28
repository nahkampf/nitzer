<?php

declare(strict_types=1);

namespace Nitzer;

/**
 * The tty: output, size, and full-screen setup/teardown (stty raw mode, alt screen on xterm).
 * Line-oriented scripts only need write()/size(), never enter().
 */
final class Terminal
{
    private $config;
    private $ansi;
    private $out;
    private $in;
    private $entered = false;
    private $saved = '';
    private $readline = false;
    private $hooked = false;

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
        fwrite($this->out, $s);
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
        if (
            $this->isTty()
            && preg_match('/^(\d+) (\d+)$/', (string) $this->stty('size'), $m)
            && (int) $m[1] > 0 && (int) $m[2] > 0 // a fresh pty can report 0 0
        ) {
            return [(int) $m[2], (int) $m[1]]; // stty prints rows first
        }

        return [max(1, (int) getenv('COLUMNS') ?: 80), max(1, (int) getenv('LINES') ?: 25)];
    }

    /** Full-screen on: keypresses arrive instantly, no echo, cursor hidden, alt screen (xterm). */
    public function enter(): void
    {
        if ($this->entered) {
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
        $this->write($this->ansi->cursorHide());
    }

    /** Restore everything enter() changed. Safe to call twice. */
    public function leave(): void
    {
        if (!$this->entered) {
            return;
        }
        $this->entered = false;
        $a = $this->ansi;
        $s = $a->reset() . $a->cursorShow() . $a->altScreenOff();
        if ($this->config->terminal() !== 'xterm') {
            // no alt screen: leave the art, put the shell prompt below it
            [$w, $h] = $this->size();
            $s .= $a->moveTo($w, $h) . "\r\n";
        }
        $this->write($s);
        if ($this->readline) {
            readline_callback_handler_remove();
            $this->readline = false;
        } else {
            $this->stty(escapeshellarg($this->saved));
        }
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
