<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('marketplace_identity_factors', 'password_hash')) {
            Schema::table('marketplace_identity_factors', fn (Blueprint $table) => $table->string('password_hash')->nullable());
        }
    }

    public function down(): void
    {
        // Preserve member credentials on application rollback.
    }
};
