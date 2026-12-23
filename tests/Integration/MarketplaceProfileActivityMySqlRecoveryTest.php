<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(Tests\TestCase::class);

it('never infers timeline consent from a legacy default and preserves an explicit choice across retries', function () {
    (require database_path('migrations/2026_12_08_140000_create_marketplace_social_communities.php'))->up();
    (require database_path('migrations/2026_12_14_010000_add_share_activity_to_marketplace_social_people.php'))->up();
    $migration = require database_path('migrations/2026_12_22_010000_record_marketplace_profile_activity_choice.php');
    $table = 'marketplace_social_people';
    $key = ['identity_id' => 997328];
    $row = DB::table($table)->where($key);
    DB::table($table)->insert([...$key, 'public_name' => 'Taylor', 'share_activity' => true]);
    try {
        $migration->up();
        expect(Schema::hasColumn($table, 'activity_shared_at'))->toBeTrue()
            ->and((clone $row)->value('activity_shared_at'))->toBeNull()
            ->and((bool) (clone $row)->value('share_activity'))->toBeTrue();
        (clone $row)->update(['activity_shared_at' => '2026-12-22 12:00:00']);
        $before = (array) (clone $row)->first();
        $migration->up();
        $migration->down();
        expect((array) (clone $row)->first())->toBe($before);
    } finally {
        $row->delete();
    }
});
