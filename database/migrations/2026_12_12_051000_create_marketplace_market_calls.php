<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('marketplace_market_calls')) {
            Schema::create('marketplace_market_calls', function (Blueprint $table) {
                $table->unsignedBigInteger('market_id')->primary();
                $table->unsignedBigInteger('owner_id');
                $table->unsignedInteger('revision');
                $table->string('mode', 20);
                $table->timestamp('closes_at')->nullable();
                $table->unsignedInteger('capacity')->nullable();
                $table->json('details');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        // Retain application terms across a code rollback.
    }
};
