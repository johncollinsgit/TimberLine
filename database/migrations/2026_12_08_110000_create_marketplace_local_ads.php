<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('marketplace_local_ads')) {
            Schema::create('marketplace_local_ads', function (Blueprint $table): void {
                $table->unsignedBigInteger('request_id')->primary();
                $table->unsignedBigInteger('maker_id');
                $table->unsignedBigInteger('listing_id');
                $table->uuid('revision');
                $table->string('status', 16)->default('proposed');
                $table->string('headline', 100);
                $table->string('copy', 260);
                $table->text('photo_url')->nullable();
                $table->date('starts_on');
                $table->date('ends_on');
                $table->unsignedBigInteger('reviewer_id');
                $table->unsignedBigInteger('approved_by')->nullable();
                $table->timestamp('approved_at')->nullable();
                $table->timestamps();
            });
        }
        if (! Schema::hasIndex('marketplace_local_ads', 'mm_local_ad_dates')) {
            Schema::table('marketplace_local_ads', fn (Blueprint $table) => $table->index(['status', 'starts_on', 'ends_on'], 'mm_local_ad_dates'));
        }
        if (! Schema::hasTable('marketplace_local_ad_visits')) {
            Schema::create('marketplace_local_ad_visits', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('request_id');
                $table->date('day');
                $table->char('viewer_key', 64);
                $table->timestamp('clicked_at')->nullable();
            });
        }
        if (! Schema::hasIndex('marketplace_local_ad_visits', 'mm_local_ad_daily_viewer')) {
            Schema::table('marketplace_local_ad_visits', fn (Blueprint $table) => $table->unique(['request_id', 'day', 'viewer_key'], 'mm_local_ad_daily_viewer'));
        }
        if (! Schema::hasTable('marketplace_local_ad_days')) {
            Schema::create('marketplace_local_ad_days', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('request_id');
                $table->date('day');
                $table->unsignedInteger('views')->default(0);
                $table->unsignedInteger('clicks')->default(0);
            });
        }
        if (! Schema::hasIndex('marketplace_local_ad_days', 'mm_local_ad_daily_report')) {
            Schema::table('marketplace_local_ad_days', fn (Blueprint $table) => $table->unique(['request_id', 'day'], 'mm_local_ad_daily_report'));
        }
    }

    public function down(): void {}
};
