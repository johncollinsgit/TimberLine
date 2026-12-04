<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('marketplace_studio_live_shows')) {
            Schema::create('marketplace_studio_live_shows', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignId('maker_id')->constrained('marketplace_makers')->cascadeOnDelete();
                $table->json('maker_ids');
                $table->string('title', 160);
                $table->string('input_uid', 32)->nullable();
                $table->string('player_host')->nullable();
                $table->string('state', 20);
                $table->timestamp('last_seen_at');
                $table->timestamps();
            });
        }
        $name = 'marketplace_studio_live_shows';
        $foreign = collect(Schema::getForeignKeys($name))->firstWhere('columns', ['maker_id']);
        if (! $foreign) {
            Schema::table($name, fn (Blueprint $table) => $table->foreign('maker_id')->references('id')->on('marketplace_makers')->cascadeOnDelete());
        } elseif ($foreign['foreign_table'] !== 'marketplace_makers' || $foreign['foreign_columns'] !== ['id'] || strtolower($foreign['on_delete']) !== 'cascade') {
            throw new RuntimeException('Unexpected marketplace live show maker relationship.');
        }
        foreach (['state', 'last_seen_at'] as $column) {
            if (! Schema::hasIndex($name, [$column])) {
                Schema::table($name, fn (Blueprint $table) => $table->index($column));
            }
        }
    }

    public function down(): void
    {
        // Keep recorded show history across application rollbacks.
    }
};
