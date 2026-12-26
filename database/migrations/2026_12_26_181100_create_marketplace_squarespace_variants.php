<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('marketplace_squarespace_variants')) {
            Schema::create('marketplace_squarespace_variants', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('store_id');
                $table->unsignedBigInteger('listing_id');
                $table->string('product_id', 160);
                $table->string('variant_id', 160);
                $table->string('sku', 160)->nullable();
                $table->timestamp('confirmed_at')->nullable();
                $table->timestamps();
            });
        }

        // A partial MySQL migration must restore both sides of the one-to-one mapping.
        $indexes = collect(Schema::getIndexes('marketplace_squarespace_variants'))->keyBy('name');
        foreach (['mm_sqv_listing' => ['listing_id'], 'mm_sqv_store_variant' => ['store_id', 'variant_id']] as $name => $columns) {
            if ($index = $indexes->get($name)) {
                if ($index['columns'] !== $columns || ! $index['unique']) {
                    throw new RuntimeException('Unexpected Squarespace mapping index '.$name);
                }
            } else {
                Schema::table('marketplace_squarespace_variants', fn (Blueprint $table) => $table->unique($columns, $name));
            }
        }
    }

    public function down(): void
    {
        // Preserve the source of stock and historical listing associations through rollback.
    }
};
