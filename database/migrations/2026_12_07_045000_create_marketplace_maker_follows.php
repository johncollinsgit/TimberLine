<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('marketplace_maker_follows')) {
            Schema::create('marketplace_maker_follows', function (Blueprint $table): void {
                $table->unsignedBigInteger('identity_id');
                $table->unsignedBigInteger('maker_id');
                $table->primary(['identity_id', 'maker_id']);
            });
        }
    }

    public function down(): void
    {
        // Preserve shopper preferences across application rollbacks.
    }
};
