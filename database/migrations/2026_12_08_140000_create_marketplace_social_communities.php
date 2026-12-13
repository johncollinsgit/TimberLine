<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('marketplace_social_people')) {
            Schema::create('marketplace_social_people', function (Blueprint $t): void {
                $t->unsignedBigInteger('identity_id')->primary();
                $t->string('public_name', 100)->nullable();
                $t->boolean('discoverable')->default(false);
                $t->boolean('recognition')->default(false);
                $t->boolean('notify_friend')->default(true);
                $t->boolean('notify_circle')->default(true);
                $t->boolean('notify_recommendation')->default(true);
            });
        }
        if (! Schema::hasTable('marketplace_friendships')) {
            Schema::create('marketplace_friendships', function (Blueprint $t): void {
                $t->string('actor_kind', 12);
                $t->unsignedBigInteger('low_id');
                $t->unsignedBigInteger('high_id');
                $t->unsignedBigInteger('requested_by')->nullable();
                $t->boolean('accepted')->default(false);
                $t->boolean('low_shared')->default(false);
                $t->boolean('high_shared')->default(false);
                $t->boolean('low_blocked')->default(false);
                $t->boolean('high_blocked')->default(false);
                $t->primary(['actor_kind', 'low_id', 'high_id'], 'mm_friend_pair');
            });
        }
        if (! Schema::hasIndex('marketplace_friendships', 'mm_friend_high')) {
            Schema::table('marketplace_friendships', fn (Blueprint $t) => $t->index(['actor_kind', 'high_id'], 'mm_friend_high'));
        }
        if (! Schema::hasTable('marketplace_circles')) {
            Schema::create('marketplace_circles', function (Blueprint $t): void {
                $t->id();
                $t->unsignedBigInteger('founder_maker_id');
                $t->string('name', 100);
                $t->string('introduction', 500);
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('marketplace_circle_members')) {
            Schema::create('marketplace_circle_members', function (Blueprint $t): void {
                $t->unsignedBigInteger('circle_id');
                $t->string('actor_kind', 12);
                $t->unsignedBigInteger('actor_id');
                $t->string('status', 16);
                $t->boolean('moderator')->default(false);
                $t->primary(['circle_id', 'actor_kind', 'actor_id'], 'mm_circle_actor');
            });
        }
        if (! Schema::hasIndex('marketplace_circle_members', 'mm_circle_affiliation')) {
            Schema::table('marketplace_circle_members', fn (Blueprint $t) => $t->index(['actor_kind', 'actor_id', 'status'], 'mm_circle_affiliation'));
        }
        if (! Schema::hasTable('marketplace_circle_posts')) {
            Schema::create('marketplace_circle_posts', function (Blueprint $t): void {
                $t->unsignedBigInteger('entry_id')->primary();
                $t->unsignedBigInteger('circle_id');
                $t->unsignedBigInteger('recommended_maker_id')->nullable();
            });
        }
        if (! Schema::hasIndex('marketplace_circle_posts', 'mm_circle_posts')) {
            Schema::table('marketplace_circle_posts', fn (Blueprint $t) => $t->index(['circle_id', 'entry_id'], 'mm_circle_posts'));
        }
        if (! Schema::hasTable('marketplace_social_reports')) {
            Schema::create('marketplace_social_reports', function (Blueprint $t): void {
                $t->id();
                $t->unsignedBigInteger('reporter_id');
                $t->string('target_kind', 12);
                $t->unsignedBigInteger('target_id');
                $t->string('reason', 320);
                $t->timestamp('created_at');
                $t->timestamp('reviewed_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        // Keep opt-outs, membership decisions, and blocks when rolling back the application.
    }
};
