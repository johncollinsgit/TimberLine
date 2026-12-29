<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('marketplace_listings', 'variant_family_id')) {
            Schema::table('marketplace_listings', function (Blueprint $table): void {
                // The first listing's ID remains the family key even when that option is retired.
                $table->unsignedBigInteger('variant_family_id')->nullable();
            });
        }
    }

    public function down(): void
    {
        // A code rollback must preserve the relationship between existing SKUs.
    }
};
