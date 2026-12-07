<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $name = 'marketplace_identity_factors';
        if (! Schema::hasTable($name)) {
            Schema::create($name, function (Blueprint $table): void {
                $table->foreignId('identity_id')->primary();
                $table->unsignedBigInteger('version');
                $table->text('secret')->nullable();
                $table->unsignedBigInteger('last_counter')->default(0);
                $table->json('recovery_hashes')->nullable();
                $table->timestamps();
                $table->foreign('identity_id', 'mm_factor_identity_fk')->references('id')->on('marketplace_identities')->cascadeOnDelete();
            });
        }
        $foreign = collect(Schema::getForeignKeys($name))->firstWhere('columns', ['identity_id']);
        if (! $foreign) {
            Schema::table($name, fn (Blueprint $table) => $table->foreign('identity_id', 'mm_factor_identity_fk')->references('id')->on('marketplace_identities')->cascadeOnDelete());
        } elseif ($foreign['foreign_table'] !== 'marketplace_identities' || $foreign['foreign_columns'] !== ['id'] || strtolower($foreign['on_delete']) !== 'cascade') {
            throw new RuntimeException('Unexpected marketplace authenticator identity relationship.');
        }
    }

    public function down(): void
    {
        // Retain authenticators, consumed codes and revoked session versions during rollback.
    }
};
