<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('marketplace_product_preferences')) {
            Schema::create('marketplace_product_preferences', function (Blueprint $table): void {
                $table->unsignedBigInteger('identity_id');
                $table->string('kind', 8);
                $table->unsignedBigInteger('listing_id');
                $table->timestamp('created_at');
                $table->primary(['identity_id', 'kind', 'listing_id'], 'mm_product_preference_pk');
            });
        }
    }

    public function down(): void
    {
        // Preserve customer preferences across application rollbacks.
    }
};
