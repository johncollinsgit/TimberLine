<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('marketplace_customer_profiles')) {
            Schema::create('marketplace_customer_profiles', function (Blueprint $table): void {
                $table->unsignedBigInteger('identity_id')->primary();
                $table->string('town', 100)->nullable();
                $table->string('bio', 320)->nullable();
                $table->mediumText('photo')->nullable();
            });
        }
    }

    public function down(): void
    {
        // Preserve customer profiles across application rollbacks.
    }
};
