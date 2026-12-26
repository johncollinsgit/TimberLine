<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Keep existing maker-founded circles public, with their original membership decisions.
        $table = 'marketplace_circles';
        if (! Schema::hasColumn($table, 'founder_identity_id')) {
            Schema::table($table, fn (Blueprint $t) => $t->unsignedBigInteger('founder_identity_id')->nullable());
        }
        if (! Schema::hasColumn($table, 'visibility')) {
            Schema::table($table, fn (Blueprint $t) => $t->string('visibility', 12)->default('public'));
        }
        if (! collect(Schema::getColumns($table))->firstWhere('name', 'founder_maker_id')['nullable']) {
            Schema::table($table, fn (Blueprint $t) => $t->unsignedBigInteger('founder_maker_id')->nullable()->change());
        }
    }

    public function down(): void
    {
        // Older code only recognizes approved founding makers. Keep personal circles private on rollback.
    }
};
