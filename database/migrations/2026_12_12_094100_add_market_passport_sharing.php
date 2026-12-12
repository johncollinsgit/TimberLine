<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('marketplace_social_people', 'share_passport')) {
            Schema::table('marketplace_social_people', function (Blueprint $table): void {
                $table->boolean('share_passport')->default(false);
            });
        }
    }

    public function down(): void
    {
        // Preserve the owner's explicit privacy choice across application rollbacks.
    }
};
