<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(Tests\TestCase::class);

it('resumes private attendance choices after a partial alter or a missing index', function (): void {
    (require database_path('migrations/2026_12_14_010100_create_marketplace_market_rsvps.php'))->up();
    $migration = require database_path('migrations/2026_12_21_040000_add_marketplace_rsvp_choices.php');
    $table = 'marketplace_market_rsvps';
    $key = ['identity_id' => 93841, 'market_id' => 93842];
    $row = DB::table($table)->where($key);
    if (! Schema::hasColumn($table, 'share_name')) {
        Schema::table($table, fn (Blueprint $t) => $t->boolean('share_name')->default(false));
    }
    DB::table($table)->insert([...$key, 'going_at' => now()]);
    try {
        $migration->up();
        expect((bool) $row->value('share_name'))->toBeFalse()
            ->and((bool) $row->value('email_reminder'))->toBeFalse()
            ->and($row->value('email_reminder_hash'))->toBeNull()
            ->and($row->value('text_reminder'))->toBeNull();
        $row->update(['share_name' => true, 'text_reminder' => false]);
        Schema::table($table, fn (Blueprint $t) => $t->dropIndex('mm_rsvp_market_reminder'));
        $migration->up();
        $migration->up();
        $migration->down();
        expect(Schema::hasIndex($table, 'mm_rsvp_market_reminder'))->toBeTrue()
            ->and((bool) $row->value('share_name'))->toBeTrue()
            ->and((int) $row->value('text_reminder'))->toBe(0)
            ->and($row->value('text_reminder'))->not->toBeNull();
    } finally {
        $row->delete();
    }
});
