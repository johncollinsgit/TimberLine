<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->create('maker_plus_trials', function (Blueprint $t) {
            $t->unsignedBigInteger('maker_id')->primary();
            $t->timestamp('started_at');
            $t->timestamp('ends_at');
        }, ['maker_id' => 'marketplace_makers']);
        $this->create('maker_plus_appearances', function (Blueprint $t) {
            $t->unsignedBigInteger('maker_id');
            $t->unsignedBigInteger('market_id');
            $t->primary(['maker_id', 'market_id']);
        }, ['maker_id' => 'marketplace_makers', 'market_id' => 'marketplace_markets']);
        $this->create('marketplace_alert_subscriptions', function (Blueprint $t) {
            $t->unsignedBigInteger('identity_id');
            $t->unsignedBigInteger('maker_id');
            $t->timestamp('subscribed_at');
            $t->primary(['identity_id', 'maker_id']);
        }, ['identity_id' => 'marketplace_identities', 'maker_id' => 'marketplace_makers']);
        $this->create('marketplace_saved_events', function (Blueprint $t) {
            $t->unsignedBigInteger('identity_id');
            $t->unsignedBigInteger('market_id');
            $t->boolean('text_reminder')->default(false);
            $t->timestamp('saved_at');
            $t->json('maker_ids');
            $t->primary(['identity_id', 'market_id']);
        }, ['identity_id' => 'marketplace_identities', 'market_id' => 'marketplace_markets']);
        $this->create('marketplace_alert_phones', function (Blueprint $t) {
            $t->unsignedBigInteger('identity_id')->primary();
            $t->text('phone')->nullable();
            $t->char('phone_hash', 64)->nullable();
            $t->char('challenge_hash', 64)->nullable();
            $t->timestamp('challenge_expires_at')->nullable();
            $t->timestamp('consented_at')->nullable();
        }, ['identity_id' => 'marketplace_identities'], ['mm_alert_phone_uq' => ['phone_hash'], 'mm_alert_code_uq' => ['challenge_hash']]);
        $this->create('marketplace_alert_deliveries', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('identity_id');
            $t->string('delivery_key', 120);
            $t->uuid('delivery_ref');
            $t->string('channel', 10);
            $t->string('state', 20);
            $t->json('maker_ids');
            $t->string('provider_id', 160)->nullable();
            $t->timestamps();
        }, ['identity_id' => 'marketplace_identities'], ['mm_alert_send_uq' => ['identity_id', 'delivery_key'], 'mm_alert_ref_uq' => ['delivery_ref']]);
    }

    private function create(string $name, Closure $columns, array $parents, array $unique = []): void
    {
        if (! Schema::hasTable($name)) {
            Schema::create($name, $columns);
        }
        foreach ($unique as $index => $keys) {
            if (! Schema::hasIndex($name, $index, 'unique')) {
                Schema::table($name, fn (Blueprint $t) => $t->unique($keys, $index));
            }
        }
        $foreign = collect(Schema::getForeignKeys($name));
        foreach ($parents as $key => $parent) {
            $existing = $foreign->firstWhere('columns', [$key]);
            if (! $existing) {
                Schema::table($name, fn (Blueprint $t) => $t->foreign($key, $name.'_'.$key.'_fk')->references('id')->on($parent)->cascadeOnDelete());
            } elseif ($existing['foreign_table'] !== $parent || $existing['foreign_columns'] !== ['id'] || strtolower($existing['on_delete']) !== 'cascade') {
                throw new RuntimeException('Unexpected relationship for '.$name.'.'.$key);
            }
        }
    }

    public function down(): void
    {
        // Preserve consent, unsubscribe state and send history across code rollbacks.
    }
};
