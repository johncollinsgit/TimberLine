<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('marketplace_market_organizers')) {
            Schema::create('marketplace_market_organizers', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('identity_id');
                $table->unsignedBigInteger('market_id')->nullable();
                $table->string('requested_name', 160);
                $table->text('context')->nullable();
                $table->string('status', 20)->default('requested');
                $table->unsignedBigInteger('reviewed_by')->nullable();
                $table->timestamps();
            });
        }
        if (! Schema::hasIndex('marketplace_market_organizers', 'mm_organizer_identity_market')) {
            Schema::table('marketplace_market_organizers', fn (Blueprint $table) => $table->unique(['identity_id', 'market_id'], 'mm_organizer_identity_market'));
        }
        if (! Schema::hasIndex('marketplace_market_organizers', 'mm_organizer_status')) {
            Schema::table('marketplace_market_organizers', fn (Blueprint $table) => $table->index(['status', 'id'], 'mm_organizer_status'));
        }
    }

    public function down(): void
    {
        // Preserve organizer requests and access decisions across application rollback.
    }
};
