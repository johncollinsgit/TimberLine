<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('marketplace_maker_follows', 'share_name')) {
            Schema::table('marketplace_maker_follows', fn (Blueprint $table) => $table->boolean('share_name')->default(false));
        }

        $threads = 'marketplace_maker_conversations';
        if (! Schema::hasTable($threads)) {
            Schema::create($threads, function (Blueprint $table): void {
                $table->id();
                $table->foreignId('maker_id');
                $table->foreignId('identity_id');
                $table->timestamp('stopped_at')->nullable();
                $table->timestamps();
            });
        }
        $this->unique($threads, 'mm_chat_pair', ['maker_id', 'identity_id']);
        $this->parent($threads, 'maker_id', 'mm_chat_maker', 'marketplace_makers');
        $this->parent($threads, 'identity_id', 'mm_chat_shopper', 'marketplace_identities');

        $messages = 'marketplace_maker_messages';
        if (! Schema::hasTable($messages)) {
            Schema::create($messages, function (Blueprint $table): void {
                $table->id();
                $table->foreignId('conversation_id');
                $table->uuid('request_id');
                $table->boolean('from_maker');
                $table->text('body');
                $table->timestamp('created_at');
            });
        }
        $this->unique($messages, 'mm_chat_submission', ['conversation_id', 'from_maker', 'request_id']);
        $this->parent($messages, 'conversation_id', 'mm_chat_history', $threads);
    }

    private function unique(string $table, string $name, array $columns): void
    {
        if (! Schema::hasIndex($table, $name, 'unique')) {
            Schema::table($table, fn (Blueprint $t) => $t->unique($columns, $name));
        }
    }

    private function parent(string $table, string $column, string $name, string $parent): void
    {
        $key = collect(Schema::getForeignKeys($table))->firstWhere('columns', [$column]);
        if (! $key) {
            Schema::table($table, fn (Blueprint $t) => $t->foreign($column, $name)->references('id')->on($parent)->cascadeOnDelete());
        } elseif ($key['foreign_table'] !== $parent || $key['foreign_columns'] !== ['id'] || strtolower($key['on_delete']) !== 'cascade') {
            throw new RuntimeException('Unexpected relationship for '.$table.'.'.$column);
        }
    }

    public function down(): void
    {
        // Retain private messages, opt-outs and follower privacy choices during application rollback.
    }
};
