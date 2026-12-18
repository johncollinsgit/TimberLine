<?php

// Child CLI for WebsiteLoopbackMailbox. Accept only fictional recipients on a random loopback port.
if (PHP_SAPI !== 'cli' || ! isset($argv[2]) || ! is_file($argv[1])
    || realpath(dirname($argv[1])) !== realpath(sys_get_temp_dir()) || ! str_starts_with(basename($argv[1]), 'ebm')) {
    exit(1);
}
$server = stream_socket_server('tcp://127.0.0.1:0');
if (! $server) {
    exit(2);
}
echo substr(strrchr(stream_socket_get_name($server, false), ':'), 1)."\n";
flush();
while ($client = @stream_socket_accept($server, 20)) {
    stream_set_timeout($client, 10);
    fwrite($client, "220 store.example.test\r\n");
    $from = null;
    $to = [];
    while (($line = fgets($client)) !== false) {
        $line = rtrim($line, "\r\n");
        if (preg_match('/^(EHLO|HELO|NOOP|RSET)\b/', $line)) {
            fwrite($client, "250 store.example.test\r\n");
        } elseif (preg_match('/^MAIL FROM:<([^>]+)>/', $line, $match)) {
            $from = $match[1];
            $to = [];
            fwrite($client, "250 sender\r\n");
        } elseif (preg_match('/^RCPT TO:<([a-z0-9.+_-]+@example\.test)>$/i', $line, $match)) {
            $to[] = $match[1];
            fwrite($client, "250 recipient\r\n");
        } elseif ($line === 'DATA' && $from && $to) {
            fwrite($client, "354 send\r\n");
            $raw = '';
            while (($part = fgets($client)) !== false && $part !== ".\r\n") {
                $raw .= str_starts_with($part, '..') ? substr($part, 1) : $part;
            }
            if ($part === false) {
                break;
            }
            file_put_contents($argv[1], json_encode(compact('from', 'to', 'raw'), JSON_THROW_ON_ERROR)."\n", FILE_APPEND);
            if ($argv[2] === 'disconnect') {
                break;
            }
            fwrite($client, "250 captured\r\n");
        } elseif ($line === 'QUIT') {
            fwrite($client, "221 closing\r\n");
            break;
        } else {
            fwrite($client, "550 rejected\r\n");
        }
    }
    fclose($client);
}
