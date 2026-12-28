<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('marketplace_shop_views')) {
            Schema::create('marketplace_shop_views', function (Blueprint $table): void {
                $table->unsignedBigInteger('maker_id');
                $table->date('day');
                $table->string('source', 24);
                $table->unsignedBigInteger('views')->default(0);
                $table->primary(['maker_id', 'day', 'source']);
            });
        }
    }

    public function down(): void
    {
        // Keep aggregate history across application rollbacks.
    }
};
