<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('marketplace_order_lines')) {
            return;
        }
        if (! Schema::hasTable('marketplace_product_reviews')) {
            Schema::create('marketplace_product_reviews', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('order_line_id')->unique();
                $table->unsignedBigInteger('identity_id')->index();
                $table->unsignedBigInteger('maker_id');
                $table->unsignedBigInteger('listing_id');
                $table->unsignedTinyInteger('rating')->nullable();
                $table->text('body')->nullable();
                $table->string('status', 16)->default('pending');
                $table->string('reason', 24)->nullable();
                $table->timestamp('published_at')->nullable();
                $table->timestamps();
                $table->index(['status', 'id']);
                $table->index(['listing_id', 'maker_id', 'status', 'published_at'], 'mm_product_reviews_public');
            });
        }
        if (! Schema::hasTable('marketplace_product_review_reports')) {
            Schema::create('marketplace_product_review_reports', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('review_id');
                $table->unsignedBigInteger('identity_id');
                $table->string('reason', 24);
                $table->timestamp('created_at');
                $table->timestamp('resolved_at')->nullable();
                $table->unique(['review_id', 'identity_id'], 'mm_review_report_once');
            });
        }
    }

    public function down(): void
    {
        // Disable the feature on rollback. Keep submitted reviews and decisions.
    }
};
