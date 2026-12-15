<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('marketplace_customer_profiles') && ! Schema::hasColumn('marketplace_customer_profiles', 'interests')) {
            Schema::table('marketplace_customer_profiles', fn (Blueprint $table) => $table->json('interests')->nullable());
        }
    }

    public function down(): void
    {
        // Preserve each Shopper's choice when the code rolls back.
    }
};
