<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('marketplace_invite_visits')) {
            Schema::create('marketplace_invite_visits', function (Blueprint $table) {
                $table->uuid('visit')->primary();
                $table->unsignedBigInteger('market_id')->nullable()->index();
                $table->unsignedBigInteger('identity_id')->nullable()->index();
                $table->timestamp('opened_at')->index();
                $table->timestamp('joined_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        // Keep existing attribution on a rollback.
    }
};
