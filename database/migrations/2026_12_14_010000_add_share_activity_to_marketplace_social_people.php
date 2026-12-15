<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('marketplace_social_people') && ! Schema::hasColumn('marketplace_social_people', 'share_activity')) {
            Schema::table('marketplace_social_people', fn (Blueprint $table) => $table->boolean('share_activity')->default(true));
        }
    }

    public function down(): void
    {
        // Preserve each Shopper's choice when the code rolls back.
    }
};
