<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(Tests\TestCase::class);

it('recovers market program keys and retains prior preferences on replay', function () {
    if (DB::connection()->getDriverName() !== 'mysql' || ! preg_match('/(^|_)(ci|test|testing)(_|$)/i', DB::connection()->getDatabaseName())) {
        $this->markTestSkipped('Requires a disposable MySQL test database.');
    }
    $migration = require database_path('migrations/2026_12_12_153000_create_marketplace_market_programs.php');
    $migration->up();
    $table = 'marketplace_market_preferences';
    $id = DB::table($table)->insertGetId(['identity_id' => 8974321, 'area' => 'sc', 'passport_at' => now()]);
    try {
        Schema::table($table, fn (Blueprint $t) => $t->dropUnique('mm_local_member'));
        Schema::table('marketplace_booth_invoices', fn (Blueprint $t) => $t->dropUnique('mm_booth_open'));
        $migration->up();
        $migration->up();
        expect(Schema::hasIndex($table, 'mm_local_member'))->toBeTrue()
            ->and(Schema::hasIndex('marketplace_booth_invoices', 'mm_booth_open'))->toBeTrue()
            ->and(DB::table($table)->where('id', $id)->value('passport_at'))->not->toBeNull();
    } finally {
        DB::table($table)->where('id', $id)->delete();
    }
});
