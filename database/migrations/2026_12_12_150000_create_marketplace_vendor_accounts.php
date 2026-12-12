<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $table = 'marketplace_vendor_accounts';
        if (! Schema::hasTable($table)) {
            Schema::create($table, function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('market_id');
                $t->unsignedBigInteger('maker_id')->nullable();
                $t->string('name', 180);
                $t->text('contact_email')->nullable();
                $t->text('contact_name')->nullable();
                $t->char('contact_hash', 64)->nullable();
                $t->text('invite_token')->nullable();
                $t->string('status', 20)->default('invited');
                $t->string('booth', 100)->nullable();
                $t->unsignedBigInteger('fee_cents')->nullable();
                $t->unsignedBigInteger('paid_cents')->default(0);
                $t->date('due_on')->nullable();
                $t->dateTime('accepted_at')->nullable();
                $t->dateTime('hold_until')->nullable();
                $t->dateTime('last_notice_at')->nullable();
                $t->longText('details')->nullable();
                $t->longText('ledger')->nullable();
                $t->unsignedInteger('revision')->default(1);
                $t->timestamps();
            });
        }

        foreach (['mm_vendor_maker' => 'maker_id', 'mm_vendor_contact' => 'contact_hash'] as $name => $column) {
            if (! Schema::hasIndex($table, $name)) {
                Schema::table($table, fn (Blueprint $t) => $t->unique(['market_id', $column], $name));
            }
        }
        if (! Schema::hasIndex($table, 'mm_vendor_holds')) {
            Schema::table($table, fn (Blueprint $t) => $t->index(['status', 'hold_until'], 'mm_vendor_holds'));
        }
    }

    public function down(): void
    {
        // Financial history and private agreements must survive a code rollback.
    }
};
