<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketplace_social_logins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('identity_id')->constrained('marketplace_identities')->cascadeOnDelete();
            $table->string('provider', 16);
            $table->string('subject', 191);
            $table->unique(['provider', 'subject']);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_social_logins');
    }
};
