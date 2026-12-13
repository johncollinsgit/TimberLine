<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('marketplace_markets', 'cover_photo')) {
            Schema::table('marketplace_markets', fn (Blueprint $table) => $table->json('cover_photo')->nullable());
        }
        if (! Schema::hasColumn('marketplace_markets', 'superseded_by_market_id')) {
            Schema::table('marketplace_markets', fn (Blueprint $table) => $table->unsignedBigInteger('superseded_by_market_id')->nullable());
        }
    }

    public function down(): void
    {
        // Keep consent records, photos and historical event links across application rollbacks.
    }
};
