<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('marketplace_customer_top_eights')) {
            Schema::create('marketplace_customer_top_eights', function (Blueprint $table): void {
                $table->unsignedBigInteger('identity_id')->primary();
                $table->json('maker_ids');
                $table->uuid('share_key')->nullable();
            });
        }
        if (! Schema::hasIndex('marketplace_customer_top_eights', 'mm_top_eight_share')) {
            Schema::table('marketplace_customer_top_eights', function (Blueprint $table): void {
                $table->unique('share_key', 'mm_top_eight_share');
            });
        }
    }

    public function down(): void
    {
        // Preserve curated maker lists across application rollbacks.
    }
};
