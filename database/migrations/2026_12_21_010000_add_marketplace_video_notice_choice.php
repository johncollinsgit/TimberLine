<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('marketplace_identities') && ! Schema::hasColumn('marketplace_identities', 'video_notices_muted_at')) {
            Schema::table('marketplace_identities', fn (Blueprint $table) => $table->timestamp('video_notices_muted_at')->nullable());
        }
    }

    public function down(): void
    {
        // Preserve opt-outs when rolling back the app.
    }
};
