<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $name = 'marketplace_social_logins';
        if (! Schema::hasTable($name)) {
            Schema::create($name, function (Blueprint $table): void {
                $table->id();
                $table->foreignId('identity_id');
                $table->string('provider', 16);
                $table->string('subject', 191);
                $table->timestamps();
                $table->unique(['provider', 'subject'], 'mm_social_login_subject');
                $table->foreign('identity_id', 'mm_social_login_identity')->references('id')->on('marketplace_identities')->cascadeOnDelete();
            });
        }
        if (! Schema::hasIndex($name, 'mm_social_login_subject', 'unique')) {
            Schema::table($name, fn (Blueprint $table) => $table->unique(['provider', 'subject'], 'mm_social_login_subject'));
        }
        $foreign = collect(Schema::getForeignKeys($name))->firstWhere('columns', ['identity_id']);
        if (! $foreign) {
            Schema::table($name, fn (Blueprint $table) => $table->foreign('identity_id', 'mm_social_login_identity')->references('id')->on('marketplace_identities')->cascadeOnDelete());
        } elseif ($foreign['foreign_table'] !== 'marketplace_identities' || $foreign['foreign_columns'] !== ['id'] || strtolower($foreign['on_delete']) !== 'cascade') {
            throw new RuntimeException('Unexpected marketplace social login identity relationship.');
        }
    }

    public function down(): void
    {
        // Keep confirmed provider associations across code rollbacks.
    }
};
