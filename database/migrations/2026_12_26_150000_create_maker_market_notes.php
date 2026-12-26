<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('maker_market_notes')) {
            Schema::create('maker_market_notes', function (Blueprint $table) {
                $table->unsignedBigInteger('market_id');
                $table->unsignedBigInteger('maker_id');
                $table->unsignedBigInteger('identity_id');
                $table->char('edition', 64);
                $table->json('choices');
                $table->timestamps();
                // Compiled inline with CREATE TABLE on MySQL. One response per shop/date.
                $table->primary(['maker_id', 'market_id'], 'mm_shop_date');
            });
        }
    }

    public function down(): void
    {
        // Preserve makers' decisions through a code rollback.
    }
};
