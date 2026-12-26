<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('marketplace_squarespace_stores')) {
            Schema::create('marketplace_squarespace_stores', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('maker_id');
                $table->string('website_id', 128);
                $table->string('name');
                $table->string('status', 24);
                $table->unsignedInteger('revision')->default(1);
                $table->text('access_token')->nullable();
                $table->dateTime('access_token_expires_at')->nullable();
                $table->text('refresh_token')->nullable();
                $table->dateTime('refresh_token_expires_at')->nullable();
                $table->timestamps();
            });
        }

        // MySQL can commit each of the two ownership constraints separately.
        $indexes = collect(Schema::getIndexes('marketplace_squarespace_stores'))->keyBy('name');
        foreach (['mm_sq_store_maker' => 'maker_id', 'mm_sq_store_site' => 'website_id'] as $name => $column) {
            if ($index = $indexes->get($name)) {
                if (! $index['unique'] || $index['columns'] !== [$column]) {
                    throw new RuntimeException('Unexpected Squarespace ownership index definition for '.$name);
                }
            } else {
                Schema::table('marketplace_squarespace_stores', function (Blueprint $table) use ($column, $name): void {
                    $table->unique($column, $name);
                });
            }
        }
    }

    public function down(): void
    {
        // Preserve the original maker/site binding for pending inventory recovery.
    }
};
