<?php

namespace Tests\Support;

use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Symfony\Component\Process\Process;

/** Test-only SMTP sink. No authentication, relay, provider connection or real recipient. */
final class WebsiteLoopbackMailbox
{
    public static function capture(callable $exercise, bool $dropAcknowledgment = false): array
    {
        if (! app()->environment('testing')) {
            throw new RuntimeException('This local mailbox is for tests only.');
        }
        $path = tempnam(sys_get_temp_dir(), 'ebmsg');
        if (! $path) {
            throw new RuntimeException('Unable to create a disposable mailbox.');
        }
        $server = new Process([PHP_BINARY, '-n', __DIR__.'/../Fixtures/ManagedWebsite/smtp-capture.php', $path,
            $dropAcknowledgment ? 'disconnect' : 'accept']);
        $server->setTimeout(30);
        $settings = ['mail.driver' => null, 'mail.to' => null, 'mail.reply_to' => null, 'mail.return_path' => null,
            'managed_website.order_notifications_mailer' => 'native_capture', 'mail.mailers.native_capture' => null];
        $original = collect($settings)->map(fn ($unused, $key) => config($key))->all();
        try {
            $server->start();
            $server->waitUntil(fn () => str_contains($server->getOutput(), "\n"));
            $port = trim($server->getOutput());
            if (! ctype_digit($port) || (int) $port < 1 || ! $server->isRunning()) {
                throw new RuntimeException('Local SMTP capture could not start.');
            }
            $settings['mail.mailers.native_capture'] = ['transport' => 'smtp', 'host' => '127.0.0.1',
                'scheme' => 'smtp', 'port' => (int) $port, 'timeout' => 4, 'local_domain' => 'store.example.test'];
            config($settings);
            $exercise();

            return array_map(fn ($line) => json_decode($line, true, flags: JSON_THROW_ON_ERROR), file($path, FILE_IGNORE_NEW_LINES));
        } finally {
            Mail::purge('native_capture');
            config($original);
            $server->stop(0);
            if (! unlink($path) || is_file($path) || $server->isRunning()) {
                throw new RuntimeException('Disposable mailbox cleanup failed.');
            }
        }
    }
}
