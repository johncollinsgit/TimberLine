<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $table = 'marketplace_customer_notifications';
        if (Schema::hasTable($table) && ! Schema::hasColumn($table, 'chat_message_id')) {
            Schema::table($table, fn (Blueprint $t) => $t->unsignedBigInteger('chat_message_id')->nullable());
        }
    }

    public function down(): void
    {
        // Keep the targets and read status when rolling back the application.
    }
};
