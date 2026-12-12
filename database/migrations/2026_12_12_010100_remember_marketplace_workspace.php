<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('marketplace_identities', 'preferred_workspace')) {
            Schema::table('marketplace_identities', fn (Blueprint $table) => $table->string('preferred_workspace', 16)->nullable());
        }
    }

    public function down(): void
    {
        // Preserve member workspace preferences on application rollback.
    }
};
