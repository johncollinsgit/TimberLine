<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $name = 'marketplace_market_rsvps';
        foreach (['share_name', 'email_reminder', 'text_reminder', 'email_reminder_hash'] as $column) {
            if (Schema::hasColumn($name, $column)) {
                continue;
            }
            Schema::table($name, function (Blueprint $table) use ($column): void {
                // Null preserves the existing verified Events topic for earlier attendance records.
                match ($column) {
                    'email_reminder_hash' => $table->char($column, 64)->nullable(),
                    'text_reminder' => $table->boolean($column)->nullable(),
                    default => $table->boolean($column)->default(false),
                };
            });
        }
        if (! Schema::hasIndex($name, 'mm_rsvp_market_reminder')) {
            Schema::table($name, fn (Blueprint $table) => $table->index(['market_id', 'email_reminder', 'identity_id'], 'mm_rsvp_market_reminder'));
        }
    }

    public function down(): void
    {
        // Keep private defaults, explicit opt-outs and historical attendance through a code rollback.
    }
};
