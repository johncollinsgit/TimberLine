<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $name = 'marketplace_channel_variants';
        if (! Schema::hasTable($name)) {
            Schema::create($name, function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('maker_id');
                $table->unsignedBigInteger('shopify_store_id');
                $table->string('shop_domain', 100);
                $table->string('variant_id', 20);
                $table->string('product_id', 20);
                $table->string('inventory_item_id', 20);
                $table->boolean('visible')->default(false);
                $table->string('title')->nullable();
                $table->json('snapshot')->nullable();
                $table->timestamp('checked_at')->nullable();
                $table->timestamps();
            });
        }
        if (! Schema::hasIndex($name, 'mm_cv_store_variant_uq')) {
            Schema::table($name, fn (Blueprint $table) => $table->unique(['shopify_store_id', 'variant_id'], 'mm_cv_store_variant_uq'));
        }
        foreach (['mm_cv_store_product_ix' => ['shopify_store_id', 'product_id'], 'mm_cv_store_item_ix' => ['shopify_store_id', 'inventory_item_id'],
            'mm_cv_public_ix' => ['visible', 'checked_at'], 'mm_cv_maker_ix' => ['maker_id']] as $index => $columns) {
            if (! Schema::hasIndex($name, $index)) {
                Schema::table($name, fn (Blueprint $table) => $table->index($columns, $index));
            }
        }
    }

    public function down(): void
    {
        // Retain explicit seller sharing choices across application rollback.
    }
};
