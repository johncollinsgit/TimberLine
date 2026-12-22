<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $table = 'marketplace_community_entries';
        if (Schema::hasTable($table) && ! Schema::hasColumn($table, 'reply_to_id')) {
            Schema::table($table, fn (Blueprint $t) => $t->unsignedBigInteger('reply_to_id')->nullable());
        }
    }

    public function down(): void
    {
        // Preserve comment targets across an application rollback.
    }
};
