<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketplace_studio_live_shows', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('maker_id')->constrained('marketplace_makers')->cascadeOnDelete();
            $table->json('maker_ids');
            $table->string('title', 160);
            $table->string('input_uid', 32)->nullable();
            $table->string('player_host')->nullable();
            $table->string('state', 20)->index();
            $table->timestamp('last_seen_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_studio_live_shows');
    }
};
