<?php

// Isolated test SMTP receiver. Never listens on a public interface or forwards mail.
$path = $argv[1] ?? '';
if ($path === '' || ! is_file($path)) {
    exit(2);
}
$server = stream_socket_server('tcp://127.0.0.1:0', $code, $message);
if (! $server) {
    exit(3);
}
$address = stream_socket_get_name($server, false);
echo json_encode(['host' => '127.0.0.1', 'port' => (int) substr(strrchr($address, ':'), 1)])."\n";
flush();
$records = ['messages' => [], 'rejected' => []];
$until = microtime(true) + 20;
while (microtime(true) < $until && ($client = @stream_socket_accept($server, 2))) {
    stream_set_timeout($client, 4);
    fwrite($client, "220 loopback.test ESMTP\r\n");
    $from = '';
    $to = [];
    while (($line = fgets($client)) !== false) {
        $command = strtoupper(strtok(trim($line), ' '));
        if ($command === 'EHLO' || $command === 'HELO') {
            fwrite($client, "250-loopback.test\r\n250 SIZE 16777216\r\n");
        } elseif ($command === 'MAIL' && preg_match('/FROM:\s*<([^>]+)>/i', $line, $m)) {
            $from = $m[1];
            $to = [];
            fwrite($client, str_ends_with($from, '.test') ? "250 Sender accepted\r\n" : "550 Fictional addresses only\r\n");
        } elseif ($command === 'RCPT' && preg_match('/TO:\s*<([^>]+)>/i', $line, $m)) {
            if ($m[1] === 'suppressed@example.test' || ! str_ends_with($m[1], '.test')) {
                $records['rejected'][] = $m[1];
                file_put_contents($path, json_encode($records, JSON_THROW_ON_ERROR), LOCK_EX);
                fwrite($client, "550 5.1.1 Recipient unavailable\r\n");
            } else {
                $to[] = $m[1];
                fwrite($client, "250 Recipient accepted\r\n");
            }
        } elseif ($command === 'DATA' && $to !== []) {
            fwrite($client, "354 Send message\r\n");
            $raw = '';
            while (($body = fgets($client)) !== false && $body !== ".\r\n" && $body !== ".\n") {
                $raw .= str_starts_with($body, '..') ? substr($body, 1) : $body;
                if (strlen($raw) > 16777216) {
                    break 2;
                }
            }
            $records['messages'][] = ['from' => $from, 'to' => $to, 'raw' => $raw];
            file_put_contents($path, json_encode($records, JSON_THROW_ON_ERROR), LOCK_EX);
            if (in_array('lost-ack@example.test', $to, true)) {
                stream_socket_shutdown($client, STREAM_SHUT_WR);
                while (fgets($client) !== false) {
                    // Drain the failed client's cleanup without acknowledging DATA.
                }
                fclose($client);

                continue 2;
            }
            fwrite($client, "250 2.0.0 Accepted locally\r\n");
        } elseif ($command === 'RSET') {
            $from = '';
            $to = [];
            fwrite($client, "250 Reset\r\n");
        } elseif ($command === 'QUIT') {
            fwrite($client, "221 Bye\r\n");
            break;
        } else {
            fwrite($client, "250 OK\r\n");
        }
    }
    fclose($client);
}
fclose($server);
