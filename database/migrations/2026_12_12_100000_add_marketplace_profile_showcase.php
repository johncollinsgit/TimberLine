<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $table = 'marketplace_social_people';
        foreach ([
            'public_intro' => fn (Blueprint $t) => $t->string('public_intro', 280)->nullable(),
            'public_portrait' => fn (Blueprint $t) => $t->mediumText('public_portrait')->nullable(),
            'cover_subject' => fn (Blueprint $t) => $t->string('cover_subject', 20)->nullable(),
            'spotlight_id' => fn (Blueprint $t) => $t->unsignedBigInteger('spotlight_id')->nullable(),
            'profile_revision' => fn (Blueprint $t) => $t->unsignedInteger('profile_revision')->default(1),
        ] as $column => $definition) {
            if (! Schema::hasColumn($table, $column)) {
                Schema::table($table, $definition);
            }
        }
    }

    public function down(): void
    {
        // Older application versions ignore these fields. Keep the member's profile and report history.
    }
};
