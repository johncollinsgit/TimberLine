<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('marketplace_market_rsvps')) {
            Schema::create('marketplace_market_rsvps', function (Blueprint $table): void {
                $table->unsignedBigInteger('identity_id');
                $table->unsignedBigInteger('market_id');
                $table->timestamp('going_at');
                $table->primary(['identity_id', 'market_id'], 'mm_market_rsvp_pk');
            });
        }
    }

    public function down(): void
    {
        // Retain a Shopper's market plans across code rollbacks.
    }
};
