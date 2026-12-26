<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(Tests\TestCase::class);

it('resumes personal circle setup without changing legacy membership or private choices', function (): void {
    (require database_path('migrations/2026_12_08_140000_create_marketplace_social_communities.php'))->up();
    $migration = require database_path('migrations/2026_12_26_100000_add_marketplace_personal_circles.php');
    $table = 'marketplace_circles';
    $legacy = DB::table($table)->insertGetId(['founder_maker_id' => 98651, 'name' => 'Pottery club', 'introduction' => 'Pottery']);
    $members = DB::table('marketplace_circle_members');
    $members->insert(['circle_id' => $legacy, 'actor_kind' => 'person', 'actor_id' => 98652, 'status' => 'removed']);
    $private = null;
    try {
        if (! Schema::hasColumn($table, 'founder_identity_id')) {
            Schema::table($table, fn (Blueprint $t) => $t->unsignedBigInteger('founder_identity_id')->nullable());
        }
        $migration->up();
        $private = DB::table($table)->insertGetId(['founder_identity_id' => 98653, 'visibility' => 'private',
            'name' => 'Bookbinding group', 'introduction' => 'Bindings']);
        $migration->up();
        $migration->down();
        $migration->up();
        expect(DB::table($table)->find($legacy)->visibility)->toBe('public')
            ->and(DB::table($table)->find($legacy)->founder_identity_id)->toBeNull()
            ->and((int) DB::table($table)->find($legacy)->founder_maker_id)->toBe(98651)
            ->and(DB::table($table)->find($private)->visibility)->toBe('private')
            ->and(DB::table($table)->find($private)->founder_maker_id)->toBeNull()
            ->and($members->where('circle_id', $legacy)->value('status'))->toBe('removed');
    } finally {
        DB::table('marketplace_circle_members')->where('circle_id', $legacy)->delete();
        DB::table($table)->whereIn('id', [$legacy, $private])->delete();
    }
});
