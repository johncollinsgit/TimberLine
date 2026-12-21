<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('marketplace_application_alerts')) {
            Schema::create('marketplace_application_alerts', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('identity_id');
                $table->unsignedBigInteger('market_id');
                $table->unsignedBigInteger('maker_id');
                $table->timestamp('email_at')->nullable();
                $table->char('email_hash', 64)->nullable();
                $table->timestamp('text_at')->nullable();
                $table->char('text_hash', 64)->nullable();
                $table->unsignedBigInteger('audit_id')->nullable();
                $table->timestamp('changed_at')->nullable();
                $table->timestamps();
                $table->unique(['identity_id', 'market_id', 'maker_id'], 'mm_application_alert_owner');
                $table->index(['market_id', 'maker_id'], 'mm_application_alert_shop');
                $table->index('changed_at', 'mm_application_alert_sweep');
            });
        }
    }

    public function down(): void
    {
        // Keep opt-outs and consent records through a code rollback.
    }
};
