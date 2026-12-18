<?php

use App\Support\EverbranchTransport;

test('the shared Everbranch deployment uses local MySQL without changing other endpoints', function () {
    $url = 'https://app.theeverbranch.com';
    expect(EverbranchTransport::production('production', $url))->toBeTrue()
        ->and(EverbranchTransport::production('review', $url))->toBeFalse()
        ->and(EverbranchTransport::production('production', 'https://app.theeverbranch.com.example.test'))->toBeFalse()
        ->and(EverbranchTransport::mysqlSocket(true, '', '127.0.0.1', '3306', ''))->toBe('/var/run/mysqld/mysqld.sock')
        ->and(EverbranchTransport::mysqlSocket(true, '', 'localhost', '3306', ''))->toBe('/var/run/mysqld/mysqld.sock')
        ->and(EverbranchTransport::mysqlSocket(true, '/other.sock', 'localhost', '3306', ''))->toBe('/other.sock')
        ->and(EverbranchTransport::mysqlSocket(true, '', 'db.example.test', '3306', ''))->toBe('')
        ->and(EverbranchTransport::mysqlSocket(true, '', 'localhost', '3307', ''))->toBe('')
        ->and(EverbranchTransport::mysqlSocket(true, '', 'localhost', '3306', 'mysql://db.example.test'))->toBe('')
        ->and(EverbranchTransport::mysqlSocket(false, '', '127.0.0.1', '3306', ''))->toBe('');
});
