<?php

namespace App\Support;

final class EverbranchTransport
{
    public static function production(string $environment, string $appUrl): bool
    {
        return $environment === 'production' && parse_url($appUrl, PHP_URL_HOST) === 'app.theeverbranch.com';
    }

    public static function mysqlSocket(bool $production, string $explicit, string $host, string $port, string $url): string
    {
        if (! $production || $explicit !== '' || $url !== '' || $port !== '3306' || ! in_array($host, ['localhost', '127.0.0.1'], true)) {
            return $explicit;
        }

        // Fail closed on the verified production host if MySQL's local socket disappears.
        return '/var/run/mysqld/mysqld.sock';
    }
}
