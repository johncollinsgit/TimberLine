<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['email_change_watch', 'sms_change_watch'] as $column) {
            if (! Schema::hasColumn('marketplace_saved_events', $column)) {
                Schema::table('marketplace_saved_events', fn (Blueprint $t) => $t->string($column, 90)->nullable());
            }
        }
        if (! Schema::hasIndex('marketplace_alert_deliveries', 'mm_alert_queued')) {
            Schema::table('marketplace_alert_deliveries', fn (Blueprint $t) => $t->index(['state', 'id'], 'mm_alert_queued'));
        }
    }

    public function down(): void
    {
        // Retain event-specific consent and delivery history on a code rollback.
    }
};
