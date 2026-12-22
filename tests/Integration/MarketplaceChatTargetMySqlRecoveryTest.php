<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(Tests\TestCase::class);

it('keeps old notifications and message targets across migration retries', function () {
    (require database_path('migrations/2026_12_07_210200_create_marketplace_customer_notifications.php'))->up();
    $migration = require database_path('migrations/2026_12_21_070000_add_marketplace_chat_message_target.php');
    $table = 'marketplace_customer_notifications';
    $key = ['identity_id' => 997321, 'event_key' => hash('sha256', 'fixture:chat-message-target')];
    $row = DB::table($table)->where($key);
    DB::table($table)->insert([...$key, 'kind' => 'shopper_chat', 'subject_id' => 35, 'message' => 'Message', 'created_at' => now(), 'read_at' => now()]);
    try {
        $migration->up();
        expect(Schema::hasColumn($table, 'chat_message_id'))->toBeTrue()
            ->and((clone $row)->value('chat_message_id'))->toBeNull();
        (clone $row)->update(['chat_message_id' => 124]);
        $before = (array) (clone $row)->first();
        $migration->up();
        $migration->down();
        expect((array) (clone $row)->first())->toBe($before);
    } finally {
        $row->delete();
    }
});
