<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('maker_plus_subscriptions')) {
            Schema::create('maker_plus_subscriptions', function (Blueprint $table): void {
                $table->id();
                $table->uuid('uuid');
                $table->unsignedBigInteger('maker_id');
                $table->unsignedBigInteger('identity_id');
                $table->string('account_id', 120);
                $table->boolean('livemode');
                $table->char('platform_fingerprint', 64);
                $table->string('api_version', 40);
                $table->string('price_id', 120);
                $table->string('product_id', 120);
                $table->json('checkout_request');
                $table->string('session_id')->nullable();
                $table->string('subscription_id', 120)->nullable();
                $table->string('customer_id', 120)->nullable();
                $table->string('invoice_id', 120)->nullable();
                $table->string('charge_id', 120)->nullable();
                $table->string('status', 24)->default('checkout');
                $table->boolean('cancel_at_period_end')->default(false);
                $table->dateTime('paid_through')->nullable();
                $table->unsignedInteger('revision')->default(0);
                $table->timestamps();
            });
        }

        // Each secondary index can commit separately on MySQL.
        $indexes = collect(Schema::getIndexes('maker_plus_subscriptions'))->keyBy('name');
        foreach ([
            'mp_shop' => ['maker_id', 'id'],
            'mp_attempt' => ['uuid'],
            'mp_checkout' => ['session_id'],
            'mp_subscription' => ['subscription_id'],
            'mp_customer' => ['customer_id'],
            'mp_charge' => ['charge_id'],
        ] as $name => $columns) {
            $unique = $name !== 'mp_shop';
            if ($index = $indexes->get($name)) {
                if ($index['columns'] !== $columns || $index['unique'] !== $unique) {
                    throw new RuntimeException('Unexpected Maker Plus index definition for '.$name);
                }
            } else {
                Schema::table('maker_plus_subscriptions', function (Blueprint $table) use ($name, $columns, $unique): void {
                    $unique ? $table->unique($columns, $name) : $table->index($columns, $name);
                });
            }
        }
    }

    public function down(): void
    {
        // Retain consent, original payment context and receipts through a rollback.
    }
};
