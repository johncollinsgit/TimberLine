<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('website_product_reviews')) {
            Schema::create('website_product_reviews', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->unsignedBigInteger('tenant_site_id');
                $table->unsignedBigInteger('website_product_id');
                $table->unsignedBigInteger('website_customer_id');
                $table->unsignedBigInteger('website_order_id');
                $table->unsignedTinyInteger('rating');
                $table->text('body');
                $table->string('status', 16)->default('pending');
                $table->unsignedBigInteger('moderated_by')->nullable();
                $table->timestamp('moderated_at')->nullable();
                $table->timestamps();
            });
        }
        // Index DDL can be interrupted independently of the table creation on MySQL.
        $scope = ['tenant_id', 'tenant_site_id'];
        foreach ([
            ['wpr_customer_product_uq', [...$scope, 'website_customer_id', 'website_product_id'], true],
            ['wpr_public_idx', [...$scope, 'website_product_id', 'status', 'id'], false],
            ['wpr_moderation_idx', [...$scope, 'status', 'id'], false],
        ] as [$name, $columns, $unique]) {
            $index = collect(Schema::getIndexes('website_product_reviews'))->firstWhere('name', $name);
            if ($index) {
                if ($index['columns'] !== $columns || $index['unique'] !== $unique) {
                    throw new RuntimeException('Unexpected Store review index definition for '.$name);
                }
            } else {
                Schema::table('website_product_reviews', function (Blueprint $table) use ($name, $columns, $unique): void {
                    $unique ? $table->unique($columns, $name) : $table->index($columns, $name);
                });
            }
        }
    }

    public function down(): void
    {
        // Preserve customer submissions and moderation history on code rollback.
    }
};
