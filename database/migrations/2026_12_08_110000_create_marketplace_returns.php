<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('marketplace_returns')) {
            Schema::create('marketplace_returns', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('order_line_id');
                $table->uuid('request_key');
                $table->unsignedInteger('quantity');
                $table->string('status', 24);
                $table->text('buyer_message');
                $table->text('maker_message')->nullable();
                $table->unsignedBigInteger('reviewed_by_identity_id')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasIndex('marketplace_returns', 'mm_return_request')) {
            Schema::table('marketplace_returns', fn (Blueprint $table) => $table->unique('request_key', 'mm_return_request'));
        }
        if (! Schema::hasIndex('marketplace_returns', 'mm_return_line')) {
            Schema::table('marketplace_returns', fn (Blueprint $table) => $table->index(['order_line_id', 'status'], 'mm_return_line'));
        }
    }

    public function down(): void
    {
        // Keep buyer correspondence and refund references across a rollback.
    }
};
