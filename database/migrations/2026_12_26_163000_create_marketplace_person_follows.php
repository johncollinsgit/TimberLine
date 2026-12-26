<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('marketplace_person_follows')) {
            Schema::create('marketplace_person_follows', function (Blueprint $table): void {
                $table->unsignedBigInteger('follower_id');
                $table->unsignedBigInteger('person_id');
                $table->primary(['follower_id', 'person_id']);
            });
        }
    }

    public function down(): void
    {
        // Preserve members' choices across application rollbacks.
    }
};
