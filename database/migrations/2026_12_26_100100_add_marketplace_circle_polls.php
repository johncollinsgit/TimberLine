<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('marketplace_circle_posts', 'poll_options')) {
            Schema::table('marketplace_circle_posts', function (Blueprint $table) {
                $table->json('poll_options')->nullable();
            });
        }

        if (! Schema::hasTable('marketplace_circle_votes')) {
            Schema::create('marketplace_circle_votes', function (Blueprint $table) {
                $table->unsignedBigInteger('entry_id');
                $table->unsignedBigInteger('identity_id');
                $table->unsignedTinyInteger('choice');
                $table->timestamps();
                $table->primary(['entry_id', 'identity_id']);
            });
        }
    }

    public function down(): void
    {
        // Older application versions ignore polls. Preserve choices and ballots on rollback.
    }
};
