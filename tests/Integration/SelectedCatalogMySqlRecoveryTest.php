<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(Tests\TestCase::class);

it('recovers unique and source lookup indexes with selected maker variants retained', function (): void {
    if (DB::connection()->getDriverName() !== 'mysql' || ! preg_match('/(^|_)(ci|test|testing)(_|$)/i', DB::connection()->getDatabaseName())) {
        $this->markTestSkipped('Requires disposable MySQL.');
    }
    $migration = require database_path('migrations/2026_12_07_234000_create_marketplace_channel_variants_table.php');
    $migration->up();
    $table = 'marketplace_channel_variants';
    $id = DB::table($table)->insertGetId(['maker_id' => 887, 'shopify_store_id' => 1276, 'variant_id' => '97641', 'shop_domain' => 'test.myshopify.com',
        'product_id' => '124', 'inventory_item_id' => '173', 'snapshot' => '{"stock":9}']);
    Schema::table($table, fn ($t) => $t->dropUnique('mm_cv_store_variant_uq'));
    foreach (['mm_cv_store_product_ix', 'mm_cv_store_item_ix', 'mm_cv_public_ix', 'mm_cv_maker_ix'] as $index) {
        Schema::table($table, fn ($t) => $t->dropIndex($index));
    }
    $migration->up();
    $migration->up();
    $migration->down();
    foreach (['mm_cv_store_variant_uq', 'mm_cv_store_product_ix', 'mm_cv_store_item_ix', 'mm_cv_public_ix', 'mm_cv_maker_ix'] as $index) {
        expect(Schema::hasIndex($table, $index))->toBeTrue();
    }
    expect(json_decode(DB::table($table)->where('id', $id)->value('snapshot'), true)['stock'])->toBe(9);
    DB::table($table)->where('id', $id)->delete();
});
