<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('market_drafts')) {
            Schema::create('market_drafts', function (Blueprint $table): void {
                $table->unsignedBigInteger('maker_id');
                $table->unsignedBigInteger('identity_id');
                $table->uuid('id');
                $table->unsignedInteger('version')->default(1);
                $table->longText('details');
                $table->timestamp('submitted_at')->nullable();
                $table->timestamps();
                $table->primary(['maker_id', 'identity_id', 'id']);
            });
        }
    }

    public function down(): void
    {
        // Private records and their file pointers must survive a rollback.
    }
};
