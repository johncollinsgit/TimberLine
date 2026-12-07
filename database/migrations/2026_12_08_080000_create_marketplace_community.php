<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('marketplace_community_entries')) {
            Schema::create('marketplace_community_entries', function (Blueprint $t): void {
                $t->id();
                $t->uuid('request_key');
                $t->unsignedBigInteger('identity_id');
                $t->unsignedBigInteger('parent_id')->nullable();
                $t->string('actor_kind', 16);
                $t->unsignedBigInteger('maker_id')->nullable();
                $t->unsignedBigInteger('market_id')->nullable();
                $t->string('public_name', 160);
                $t->text('body')->nullable();
                $t->string('status', 20);
                $t->unsignedBigInteger('reviewed_by')->nullable();
                $t->timestamp('published_at')->nullable();
                $t->timestamp('reported_at')->nullable();
                $t->string('report_reason', 320)->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasIndex('marketplace_community_entries', 'mm_community_request')) {
            Schema::table('marketplace_community_entries', fn (Blueprint $t) => $t->unique(['identity_id', 'request_key'], 'mm_community_request'));
        }
        if (! Schema::hasIndex('marketplace_community_entries', 'mm_community_feed')) {
            Schema::table('marketplace_community_entries', fn (Blueprint $t) => $t->index(['status', 'parent_id', 'published_at'], 'mm_community_feed'));
        }
        if (! Schema::hasTable('marketplace_community_photos')) {
            Schema::create('marketplace_community_photos', function (Blueprint $t): void {
                $t->unsignedBigInteger('entry_id')->primary();
                $t->mediumText('jpeg');
                $t->string('alt', 200);
                $t->timestamp('feature_consented_at')->nullable();
                $t->timestamp('featured_at')->nullable();
            });
        }
        if (! Schema::hasTable('marketplace_community_likes')) {
            Schema::create('marketplace_community_likes', function (Blueprint $t): void {
                $t->unsignedBigInteger('entry_id');
                $t->unsignedBigInteger('identity_id');
                $t->primary(['entry_id', 'identity_id'], 'mm_community_like_pk');
            });
        }
    }

    public function down(): void
    {
        // Preserve contributions, moderation state and consent on application rollback.
    }
};
