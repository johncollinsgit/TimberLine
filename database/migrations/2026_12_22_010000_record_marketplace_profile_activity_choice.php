<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('marketplace_social_people') && ! Schema::hasColumn('marketplace_social_people', 'activity_shared_at')) {
            Schema::table('marketplace_social_people', fn (Blueprint $table) => $table->timestamp('activity_shared_at')->nullable());
        }
    }

    public function down(): void
    {
        // Preserve the shopper's explicit choice on rollback.
    }
};
