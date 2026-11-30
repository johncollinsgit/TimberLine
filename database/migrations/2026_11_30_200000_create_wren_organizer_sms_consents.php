<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('wren_organizer_sms_consents')) {
            Schema::create('wren_organizer_sms_consents', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->longText('evidence');
                $table->timestamp('created_at');
                $table->index(['tenant_id', 'id'], 'wren_organizer_sms_latest');
            });
        }
    }

    public function down(): void
    {
        // Preserve opt-in and withdrawal evidence across an application rollback.
    }
};
