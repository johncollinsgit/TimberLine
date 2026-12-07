<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('marketplace_customer_notifications')) {
            Schema::create('marketplace_customer_notifications', function (Blueprint $table): void {
                $table->unsignedBigInteger('identity_id');
                $table->char('event_key', 64);
                $table->string('kind', 32);
                $table->unsignedBigInteger('subject_id');
                $table->unsignedBigInteger('maker_id')->nullable();
                $table->string('message');
                $table->timestamp('created_at');
                $table->timestamp('read_at')->nullable();
                $table->primary(['identity_id', 'event_key'], 'mm_notice_pk');
            });
        }
        if (! Schema::hasIndex('marketplace_customer_notifications', 'mm_notice_unread')) {
            Schema::table('marketplace_customer_notifications', function (Blueprint $table): void {
                $table->index(['identity_id', 'read_at', 'created_at'], 'mm_notice_unread');
            });
        }
    }

    public function down(): void
    {
        // Preserve shopper inboxes and read status across application rollbacks.
    }
};
