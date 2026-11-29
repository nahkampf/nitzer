<?php

// A tiny telnet server: every connection gets its own copy of the showcase (or another script), with the
// connection as its STDIN/STDOUT, the way inetd would run it. Then connect with any telnet client:
//
//   php examples/serve.php [port=2323] [host=127.0.0.1] [script=examples/showcase.php] [baud=2400 ...]
//   telnet localhost 2323            # xterm-256color: UTF-8, 256 colors, the mouse
//   syncterm telnet://localhost:2323 # a BBS client: ansi, 16 colors, CP437
//
// The client names its terminal type, and the script picks its profile and charset from that. Any other
// options (baud=2400, idle=300, mouse=0, ...) go on to the script. host=0.0.0.0 lets other machines connect.
// ponytail: one PHP process per caller and no limit on callers; put a real inetd/xinetd in front for more.
declare(strict_types=1);

parse_str(implode('&', array_slice($argv, 1)), $opts);
$port = (int) ($opts['port'] ?? 2323);
$host = (string) ($opts['host'] ?? '127.0.0.1');
$script = (string) ($opts['script'] ?? __DIR__ . '/showcase.php');
unset($opts['port'], $opts['host'], $opts['script']);
$opts['input'] = 'telnet';

$command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script);
foreach ($opts as $key => $value) {
    $command .= ' ' . escapeshellarg($key . '=' . $value);
}

$server = @stream_socket_server("tcp://$host:$port", $errno, $error);
if ($server === false) {
    fwrite(STDERR, "Can't listen on $host:$port: $error\n");
    exit(1);
}
echo "Listening on $host:$port (telnet $host $port); ctrl-c stops.\n";

$callers = [];
while (true) {
    $read = [$server];
    $write = $except = null;
    if (@stream_select($read, $write, $except, 1) > 0 && ($conn = @stream_socket_accept($server, 0, $peer))) {
        $proc = proc_open($command, [0 => $conn, 1 => $conn, 2 => STDERR], $pipes);
        fclose($conn); // the script has its own copy
        if (is_resource($proc)) {
            $callers[] = $proc;
            echo "Connected: $peer\n";
        }
    }
    foreach ($callers as $i => $proc) {
        if (!proc_get_status($proc)['running']) {
            proc_close($proc);
            unset($callers[$i]);
            echo "A caller left.\n";
        }
    }
}
