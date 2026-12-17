<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $columns = ['events_at', 'pickups_at', 'deliveries_at', 'cancellations_at'];
        $pending = array_diff($columns, Schema::getColumnListing('marketplace_alert_phones'));
        if ($pending) {
            Schema::table('marketplace_alert_phones', function (Blueprint $table) use ($pending) {
                foreach ($pending as $column) {
                    $table->timestamp($column)->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        // A code rollback must not erase a member’s consent history.
    }
};
