<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('marketplace_ad_reports')) {
            Schema::create('marketplace_ad_reports', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('request_id');
                $table->date('report_date');
                $table->unsignedInteger('impressions')->nullable();
                $table->unsignedInteger('clicks')->nullable();
                $table->unsignedInteger('spend_cents')->nullable();
                $table->unsignedBigInteger('attributed_sales_cents')->nullable();
                $table->string('evidence', 240);
                $table->unsignedBigInteger('reviewer_id');
                $table->timestamps();
            });
        }
        if (! Schema::hasIndex('marketplace_ad_reports', 'mm_ad_report_day')) {
            Schema::table('marketplace_ad_reports', fn (Blueprint $table) => $table->unique(['request_id', 'report_date'], 'mm_ad_report_day'));
        }
    }

    public function down(): void
    {
        // Preserve reconciled reports across application rollbacks.
    }
};
