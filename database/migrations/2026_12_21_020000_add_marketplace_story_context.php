<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('marketplace_community_entries') && ! Schema::hasColumn('marketplace_community_entries', 'story_context')) {
            Schema::table('marketplace_community_entries', fn (Blueprint $table) => $table->json('story_context')->nullable());
        }
    }

    public function down(): void
    {
        // Older releases can ignore this field. Keep titles and links during a rollback.
    }
};
