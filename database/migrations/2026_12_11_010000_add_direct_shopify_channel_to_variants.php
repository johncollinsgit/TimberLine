<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $name = 'marketplace_channel_variants';
        $columns = collect(Schema::getColumns($name))->keyBy('name');
        if (! $columns->get('shopify_store_id')['nullable']) {
            Schema::table($name, fn (Blueprint $table) => $table->unsignedBigInteger('shopify_store_id')->nullable()->change());
        }
        if (! $columns->get('inventory_item_id')['nullable']) {
            Schema::table($name, fn (Blueprint $table) => $table->string('inventory_item_id', 20)->nullable()->change());
        }
        if (! $columns->has('channel_installation_id')) {
            Schema::table($name, fn (Blueprint $table) => $table->unsignedBigInteger('channel_installation_id')->nullable());
        }
        if (! Schema::hasIndex($name, 'mm_cv_install_variant_uq')) {
            Schema::table($name, fn (Blueprint $table) => $table->unique(['channel_installation_id', 'variant_id'], 'mm_cv_install_variant_uq'));
        }
    }

    public function down(): void
    {
        // Preserve standalone channel selections if application code rolls back.
    }
};
