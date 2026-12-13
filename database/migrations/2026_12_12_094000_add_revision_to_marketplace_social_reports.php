<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('marketplace_social_reports', 'target_revision')) {
            Schema::table('marketplace_social_reports', function (Blueprint $table): void {
                $table->unsignedInteger('target_revision')->nullable();
                $table->index(['reviewed_at', 'id'], 'mm_open_reports');
            });
        }
    }

    public function down(): void
    {
        // Retain the revision tied to each report when rolling back the application.
    }
};
