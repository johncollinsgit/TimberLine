<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('marketplace_order_lines', 'maker_total_cents')) {
            Schema::table('marketplace_order_lines', fn (Blueprint $table) => $table->unsignedBigInteger('maker_total_cents')->nullable());
        }
    }

    public function down(): void
    {
        // Retain exact paid supplier amounts across a code rollback.
    }
};
