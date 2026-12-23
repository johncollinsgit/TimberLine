<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

uses(Tests\TestCase::class);

it('keeps original comments and reply targets across interrupted upgrades', function () {
    (require database_path('migrations/2026_12_08_080000_create_marketplace_community.php'))->up();
    $migration = require database_path('migrations/2026_12_22_010000_add_marketplace_comment_answers.php');
    $table = 'marketplace_community_entries';
    $key = ['identity_id' => 997321, 'request_key' => (string) Str::uuid()];
    $row = DB::table($table)->where($key);
    DB::table($table)->insert([...$key, 'actor_kind' => 'customer', 'public_name' => 'Robin', 'parent_id' => 41, 'body' => 'A question', 'status' => 'published']);
    try {
        $migration->up();
        expect(Schema::hasColumn($table, 'reply_to_id'))->toBeTrue()
            ->and((clone $row)->value('reply_to_id'))->toBeNull()
            ->and((clone $row)->value('body'))->toBe('A question');
        (clone $row)->update(['reply_to_id' => 42]);
        $before = (array) (clone $row)->first();
        $migration->up();
        $migration->down();
        expect((array) (clone $row)->first())->toBe($before);
    } finally {
        $row->delete();
    }
});
