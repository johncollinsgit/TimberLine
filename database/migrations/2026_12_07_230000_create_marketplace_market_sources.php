<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('marketplace_market_sources')) {
            Schema::create('marketplace_market_sources', function (Blueprint $table): void {
                $table->unsignedBigInteger('market_id')->primary();
                $table->string('source_key', 160);
                $table->string('source_url', 1000);
                $table->date('verified_on');
                $table->string('venue_slug', 160)->nullable();
                $table->decimal('latitude', 9, 6)->nullable();
                $table->decimal('longitude', 9, 6)->nullable();
                $table->char('content_hash', 64);
            });
        }
        if (! Schema::hasIndex('marketplace_market_sources', 'mm_market_source_key')) {
            Schema::table('marketplace_market_sources', fn (Blueprint $table) => $table->unique('source_key', 'mm_market_source_key'));
        }
    }

    public function down(): void
    {
        // Retain verified occurrence mappings when rolling back the application.
    }
};
