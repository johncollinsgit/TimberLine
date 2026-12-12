<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->create('marketplace_booth_invoices', function (Blueprint $t) {
            $t->uuid('intent');
            $t->unsignedBigInteger('vendor_id');
            $t->unsignedBigInteger('open_vendor')->nullable();
            $t->unsignedBigInteger('market_id');
            $t->unsignedBigInteger('tenant_id');
            $t->string('state', 24);
            $t->unsignedBigInteger('amount_cents');
            $t->unsignedBigInteger('received_cents')->default(0);
            $t->unsignedBigInteger('refunded_cents')->default(0);
            $t->string('provider_invoice', 120)->nullable();
            $t->longText('details');
            $t->dateTime('checked_at')->nullable();
        }, ['mm_booth_intent' => ['intent'], 'mm_booth_open' => ['open_vendor'], 'mm_booth_source' => ['provider_invoice']], ['mm_booth_vendor' => ['vendor_id'], 'mm_booth_poll' => ['state', 'checked_at']]);

        $this->create('marketplace_market_preferences', function (Blueprint $t) {
            $t->unsignedBigInteger('identity_id');
            $t->string('area', 12);
            $t->dateTime('mondays_at')->nullable();
            $t->dateTime('sponsors_at')->nullable();
            $t->dateTime('passport_at')->nullable();
        }, ['mm_local_member' => ['identity_id']]);

        $this->create('marketplace_passport_stamps', function (Blueprint $t) {
            $t->unsignedBigInteger('identity_id');
            $t->unsignedBigInteger('market_id');
            $t->unsignedBigInteger('maker_id');
            $t->string('source_kind', 20);
            $t->char('source_hash', 64);
            $t->text('source');
            $t->timestamp('voided_at')->nullable();
        }, ['mm_stamp_source' => ['source_hash']], ['mm_stamp_member' => ['identity_id', 'market_id']]);

        $this->create('marketplace_local_campaigns', function (Blueprint $t) {
            $t->string('kind', 16);
            $t->unsignedBigInteger('market_id');
            $t->unsignedBigInteger('actor_id');
            $t->string('title', 120);
            $t->string('sponsor', 100)->nullable();
            $t->string('description', 500);
            $t->unsignedBigInteger('funded_cents')->default(0);
            $t->unsignedInteger('cost_cents')->default(0);
            $t->unsignedInteger('threshold')->default(1);
            $t->unsignedInteger('placement_cents')->default(0);
            $t->text('funding_reference')->nullable();
            $t->char('reference_hash', 64)->nullable();
            $t->dateTime('starts_at');
            $t->dateTime('ends_at');
            $t->dateTime('paused_at')->nullable();
        }, ['mm_campaign_ref' => ['reference_hash']], ['mm_campaign_dates' => ['kind', 'ends_at']]);

        $this->create('marketplace_perk_claims', function (Blueprint $t) {
            $t->unsignedBigInteger('campaign_id');
            $t->unsignedBigInteger('identity_id');
            $t->unsignedInteger('cost_cents');
            $t->string('code', 32);
            $t->dateTime('redeemed_at')->nullable();
            $t->unsignedBigInteger('redeemed_by')->nullable();
        }, ['mm_perk_member' => ['campaign_id', 'identity_id'], 'mm_perk_code' => ['code']]);
    }

    private function create(string $name, Closure $columns, array $unique, array $keys = []): void
    {
        if (! Schema::hasTable($name)) {
            Schema::create($name, function (Blueprint $t) use ($columns) {
                $t->id();
                $columns($t);
                $t->timestamps();
            });
        }
        foreach ($unique + $keys as $index => $fields) {
            if (! Schema::hasIndex($name, $index)) {
                Schema::table($name, fn (Blueprint $t) => isset($unique[$index]) ? $t->unique($fields, $index) : $t->index($fields, $index));
            }
        }
    }

    public function down(): void
    {
        // Keep financial evidence, preferences and redeemed benefits on a code rollback.
    }
};
