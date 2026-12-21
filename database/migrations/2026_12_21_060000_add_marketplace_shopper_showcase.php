<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('marketplace_social_people', 'showcase')) {
            Schema::table('marketplace_social_people', fn (Blueprint $table) => $table->json('showcase')->nullable());
        }
    }

    public function down(): void
    {
        // Preserve the member's explicit choices on a code rollback.
    }
};
