<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('marketplace_ad_requests')) {
            Schema::create('marketplace_ad_requests', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('maker_id');
                $table->string('placement', 24);
                $table->string('title', 120);
                $table->string('status', 24)->default('requested');
                $table->text('brief');
                $table->unsignedInteger('budget_cents');
                $table->date('desired_start');
                $table->text('response')->nullable();
                $table->unsignedBigInteger('reviewer_id')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        // Keep advertising requests across application rollbacks.
    }
};
