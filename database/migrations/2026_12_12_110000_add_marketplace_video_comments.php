<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $table = 'marketplace_community_entries';
        if (! Schema::hasColumn($table, 'video_id')) {
            Schema::table($table, fn (Blueprint $t) => $t->unsignedBigInteger('video_id')->nullable());
        }
        if (! Schema::hasColumn($table, 'video_revision')) {
            Schema::table($table, fn (Blueprint $t) => $t->unsignedInteger('video_revision')->nullable());
        }
        if (! Schema::hasIndex($table, 'mm_video_comments')) {
            Schema::table($table, fn (Blueprint $t) => $t->index(['video_id', 'video_revision', 'status', 'published_at', 'id'], 'mm_video_comments'));
        }
    }

    public function down(): void
    {
        // Retain moderation history and the exact video edition each comment belongs to.
    }
};
