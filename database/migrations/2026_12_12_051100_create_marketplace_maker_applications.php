<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('marketplace_maker_applications')) {
            Schema::create('marketplace_maker_applications', function (Blueprint $table) {
                $table->string('id', 41)->primary();
                $table->unsignedBigInteger('market_id');
                $table->unsignedBigInteger('maker_id');
                $table->unsignedInteger('revision');
                $table->string('status', 24);
                $table->longText('submission');
                $table->longText('reviews')->nullable();
                $table->text('feedback')->nullable();
                $table->timestamp('submitted_at')->nullable();
                $table->timestamp('confirmed_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        // Retain submissions and jury history across a code rollback.
    }
};
