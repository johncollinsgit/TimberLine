<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('marketplace_pickup_programs')) {
            Schema::create('marketplace_pickup_programs', function (Blueprint $t): void {
                $t->unsignedBigInteger('market_id')->primary();
                $t->unsignedBigInteger('organizer_assignment_id');
                $t->boolean('active')->default(false);
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('marketplace_pickup_offers')) {
            Schema::create('marketplace_pickup_offers', function (Blueprint $t): void {
                $t->id();
                $t->unsignedBigInteger('market_id');
                $t->unsignedBigInteger('listing_id');
                $t->unsignedBigInteger('maker_id');
                $t->unsignedBigInteger('accepted_by');
                $t->string('kind', 24);
                $t->text('terms')->nullable();
                $t->boolean('active');
                $t->timestamps();
            });
        }
        if (! Schema::hasIndex('marketplace_pickup_offers', 'mm_pickup_offer')) {
            Schema::table('marketplace_pickup_offers', fn (Blueprint $t) => $t->unique(['market_id', 'listing_id'], 'mm_pickup_offer'));
        }
        if (! Schema::hasTable('marketplace_pickup_asks')) {
            Schema::create('marketplace_pickup_asks', function (Blueprint $t): void {
                $t->id();
                $t->uuid('request_key');
                $t->unsignedBigInteger('offer_id');
                $t->unsignedBigInteger('identity_id');
                $t->unsignedInteger('quantity');
                $t->string('terms_hash', 64);
                $t->string('status', 24);
                $t->unsignedBigInteger('reviewed_by')->nullable();
                $t->unsignedBigInteger('checkout_id')->nullable();
                $t->timestamp('expires_at');
                $t->timestamps();
            });
        }
        if (! Schema::hasIndex('marketplace_pickup_asks', 'mm_pickup_ask_key')) {
            Schema::table('marketplace_pickup_asks', fn (Blueprint $t) => $t->unique(['identity_id', 'request_key'], 'mm_pickup_ask_key'));
        }
        if (! Schema::hasTable('marketplace_event_pickup_lines')) {
            Schema::create('marketplace_event_pickup_lines', function (Blueprint $t): void {
                $t->unsignedBigInteger('order_line_id')->primary();
                $t->unsignedBigInteger('market_id');
                $t->unsignedBigInteger('organizer_assignment_id');
                $t->unsignedBigInteger('organizer_identity_id');
                $t->string('status', 32);
                $t->json('terms');
                $t->text('private_details')->nullable();
                $t->timestamp('reminder_at');
                $t->timestamp('reminded_at')->nullable();
                $t->timestamp('resolve_at');
                $t->timestamp('collected_at')->nullable();
                $t->unsignedBigInteger('collected_by')->nullable();
                $t->uuid('refund_key')->nullable();
                $t->integer('organizer_accrued_cents')->default(0);
                $t->timestamps();
            });
        }
        if (! Schema::hasIndex('marketplace_event_pickup_lines', 'mm_pickup_due')) {
            Schema::table('marketplace_event_pickup_lines', fn (Blueprint $t) => $t->index(['status', 'resolve_at'], 'mm_pickup_due'));
        }
        if (! Schema::hasTable('marketplace_pickup_organizer_statements')) {
            Schema::create('marketplace_pickup_organizer_statements', function (Blueprint $t): void {
                $t->id();
                $t->unsignedBigInteger('identity_id');
                $t->date('week_ending');
                $t->integer('amount_cents');
                $t->string('status', 20);
                $t->unsignedBigInteger('reviewed_by');
                $t->unsignedBigInteger('paid_by')->nullable();
                $t->text('payment_reference')->nullable();
                $t->timestamp('paid_at')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasIndex('marketplace_pickup_organizer_statements', 'mm_organizer_week')) {
            Schema::table('marketplace_pickup_organizer_statements', fn (Blueprint $t) => $t->unique(['identity_id', 'week_ending'], 'mm_organizer_week'));
        }
        if (! Schema::hasTable('marketplace_pickup_organizer_entries')) {
            Schema::create('marketplace_pickup_organizer_entries', function (Blueprint $t): void {
                $t->id();
                $t->unsignedBigInteger('order_line_id');
                $t->unsignedBigInteger('identity_id');
                $t->unsignedInteger('retained_quantity');
                $t->integer('amount_cents');
                $t->unsignedBigInteger('statement_id')->nullable();
                $t->timestamp('created_at');
            });
        }
        if (! Schema::hasIndex('marketplace_pickup_organizer_entries', 'mm_organizer_line_qty')) {
            Schema::table('marketplace_pickup_organizer_entries', fn (Blueprint $t) => $t->unique(['order_line_id', 'retained_quantity'], 'mm_organizer_line_qty'));
        }
    }

    public function down(): void
    {
        // Keep the agreed pickup terms, original-provider decisions and payout history.
    }
};
