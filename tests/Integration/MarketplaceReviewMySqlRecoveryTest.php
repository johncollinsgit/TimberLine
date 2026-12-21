<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(Tests\TestCase::class);

it('resumes product review creation before report DDL without losing a submitted review', function (): void {
    $db = DB::connection();
    if (! app()->environment('testing') || ! ($db->getDatabaseName() === ':memory:'
        || (in_array($db->getConfig('host'), ['127.0.0.1', 'localhost'], true)
            && preg_match('/(^|_)(ci|test|testing)(_|$)/i', $db->getDatabaseName())))) {
        $this->markTestSkipped('Requires a local test database.');
    }
    $original = $db->getTablePrefix();
    $prefix = 'r'.bin2hex(random_bytes(4)).'_';
    $reviews = 'marketplace_product_reviews';
    $reports = 'marketplace_product_review_reports';
    $lines = 'marketplace_order_lines';
    $migration = require database_path('migrations/2026_12_21_030000_create_marketplace_product_reviews.php');
    $db->setTablePrefix($prefix);
    try {
        Schema::create($lines, fn (Blueprint $table) => $table->id());
        $migration->up();
        $id = DB::table($reviews)->insertGetId(['order_line_id' => 21, 'identity_id' => 9, 'maker_id' => 1,
            'listing_id' => 31, 'rating' => 2, 'body' => 'The handle was chipped.']);
        // Reproduce the durable state immediately after the first table was created.
        Schema::drop($reports);
        $migration->up();
        expect(DB::table($reviews)->where('id', $id)->value('body'))->toBe('The handle was chipped.')
            ->and(Schema::hasIndex($reviews, 'mm_product_reviews_public'))->toBeTrue()
            ->and(Schema::hasIndex($reports, 'mm_review_report_once', 'unique'))->toBeTrue();
        DB::table($reports)->insert(['review_id' => $id, 'identity_id' => 10, 'reason' => 'other', 'created_at' => now()]);
        $migration->up();
        expect(DB::table($reports)->where('review_id', $id)->count())->toBe(1)
            ->and(DB::table($reviews)->where('id', $id)->value('rating'))->toBe(2);
    } finally {
        try {
            foreach ([$reports, $reviews, $lines] as $table) {
                Schema::dropIfExists($table);
            }
        } finally {
            $db->setTablePrefix($original);
        }
    }
});
