<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('website_wishlist_items')) {
            Schema::create('website_wishlist_items', function (Blueprint $table): void {
                $table->unsignedBigInteger('tenant_id');
                $table->unsignedBigInteger('tenant_site_id');
                $table->unsignedBigInteger('website_customer_id');
                $table->unsignedBigInteger('website_product_id');
                $table->timestamp('created_at');
                $table->primary(['website_customer_id', 'tenant_site_id', 'website_product_id'], 'website_wishlist_pk');
            });
        }

        // MySQL may have committed the table before creating any indexes or foreign keys.
        if (! Schema::hasIndex('website_wishlist_items', 'website_wishlist_product_idx')) {
            Schema::table('website_wishlist_items', fn (Blueprint $table) => $table->index(
                ['website_product_id', 'tenant_site_id', 'tenant_id'], 'website_wishlist_product_idx'
            ));
        }

        $keys = collect(Schema::getForeignKeys('website_wishlist_items'))->pluck('columns');
        foreach (['tenant_id' => 'tenants', 'tenant_site_id' => 'tenant_sites', 'website_customer_id' => 'website_customers', 'website_product_id' => 'website_products'] as $column => $parent) {
            if (! $keys->containsStrict([$column])) {
                Schema::table('website_wishlist_items', fn (Blueprint $table) => $table->foreign($column, 'wishlist_'.$column.'_fk')->references('id')->on($parent)->cascadeOnDelete());
            }
        }
    }

    public function down(): void
    {
        // Preserve shoppers' saved items on application rollback.
    }
};
