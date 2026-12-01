<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('dance_families', 'saved_cart')) {
            Schema::table('dance_families', fn (Blueprint $table) => $table->longText('saved_cart')->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('dance_families', 'saved_cart')) {
            Schema::table('dance_families', fn (Blueprint $table) => $table->dropColumn('saved_cart'));
        }
    }
};
