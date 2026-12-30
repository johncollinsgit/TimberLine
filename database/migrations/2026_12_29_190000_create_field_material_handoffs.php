<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('field_material_handoffs')) {
            Schema::create('field_material_handoffs', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                // Keep retry keys even if the office subsequently deletes a request.
                $table->unsignedBigInteger('field_service_material_id');
                $table->unsignedBigInteger('actor_id');
                $table->string('stage', 16);
                $table->string('event_key', 80);
                $table->decimal('quantity_received', 12, 2)->nullable();
                $table->timestamp('created_at');
                $table->unique(['tenant_id', 'event_key'], 'fmh_event_uq');
                $table->index(['field_service_material_id', 'tenant_id', 'stage'], 'fmh_history_idx');
            });
        }
    }

    public function down(): void
    {
        // Recorded receipts and retry protection must survive an application rollback.
    }
};
