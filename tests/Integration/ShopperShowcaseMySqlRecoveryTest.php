<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(Tests\TestCase::class);

it('preserves profile opt-ins when retrying the showcase migration', function (): void {
    (require database_path('migrations/2026_12_08_140000_create_marketplace_social_communities.php'))->up();
    $migration = require database_path('migrations/2026_12_21_060000_add_marketplace_shopper_showcase.php');
    $table = 'marketplace_social_people';
    $row = DB::table($table)->where('identity_id', 93178);
    DB::table($table)->insert(['identity_id' => 93178, 'discoverable' => true]);
    try {
        $migration->up();
        expect(Schema::hasColumn($table, 'showcase'))->toBeTrue()->and((clone $row)->value('showcase'))->toBeNull();
        (clone $row)->update(['showcase' => json_encode(['posts' => [5, 9]])]);
        $migration->up();
        $migration->down();
        $saved = (clone $row)->first();
        expect(json_decode($saved->showcase, true))->toBe(['posts' => [5, 9]])
            ->and((bool) $saved->discoverable)->toBeTrue();
    } finally {
        $row->delete();
    }
});
