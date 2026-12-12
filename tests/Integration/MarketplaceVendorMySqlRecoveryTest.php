<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(Tests\TestCase::class);

it('repairs each interrupted vendor index and keeps paid accounts intact', function () {
    if (DB::connection()->getDriverName() !== 'mysql' || ! preg_match('/(^|_)(ci|test|testing)(_|$)/i', DB::connection()->getDatabaseName())) {
        $this->markTestSkipped('Requires a disposable MySQL test database.');
    }
    $migration = require database_path('migrations/2026_12_12_150000_create_marketplace_vendor_accounts.php');
    $migration->up();
    $name = 'marketplace_vendor_accounts';
    $id = DB::table($name)->insertGetId(['market_id' => 100, 'name' => 'Private guest', 'paid_cents' => 2500, 'details' => 'preserve encrypted form status']);
    try {
        $before = (array) DB::table($name)->find($id);
        Schema::table($name, function (Blueprint $table) {
            $table->dropUnique('mm_vendor_maker');
            $table->dropUnique('mm_vendor_contact');
            $table->dropIndex('mm_vendor_holds');
        });
        $migration->up();
        $migration->up();
        $migration->down();
        expect(Schema::hasIndex($name, ['market_id', 'maker_id'], 'unique'))->toBeTrue()
            ->and(Schema::hasIndex($name, ['market_id', 'contact_hash'], 'unique'))->toBeTrue()
            ->and(Schema::hasIndex($name, ['status', 'hold_until']))->toBeTrue()
            ->and((array) DB::table($name)->find($id))->toBe($before);
    } finally {
        DB::table($name)->where('id', $id)->delete();
    }
});
