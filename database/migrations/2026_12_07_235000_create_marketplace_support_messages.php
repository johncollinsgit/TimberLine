<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('marketplace_support_messages')) {
            Schema::create('marketplace_support_messages', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('tenant_id');
                $table->string('kind', 12);
                $table->string('provider_id', 34);
                $table->text('sender');
                $table->longText('body');
                $table->text('media');
                $table->timestamp('read_at')->nullable();
                $table->unsignedBigInteger('read_by')->nullable();
                $table->timestamps();
                $table->foreign('tenant_id', 'mm_support_tenant_fk')->references('id')->on('tenants')->cascadeOnDelete();
            });
        }
        $tableName = 'marketplace_support_messages';
        $foreign = collect(Schema::getForeignKeys($tableName))->firstWhere('columns', ['tenant_id']);
        if (! $foreign) {
            Schema::table($tableName, fn (Blueprint $table) => $table->foreign('tenant_id', 'mm_support_tenant_fk')->references('id')->on('tenants')->cascadeOnDelete());
        } elseif ($foreign['foreign_table'] !== 'tenants' || $foreign['foreign_columns'] !== ['id'] || strtolower($foreign['on_delete']) !== 'cascade') {
            throw new RuntimeException('Unexpected support inbox tenant relationship.');
        }
        if (! Schema::hasIndex($tableName, 'mm_support_provider')) {
            Schema::table($tableName, fn (Blueprint $table) => $table->unique(['tenant_id', 'kind', 'provider_id'], 'mm_support_provider'));
        }
        if (! Schema::hasIndex($tableName, 'mm_support_received')) {
            Schema::table($tableName, fn (Blueprint $table) => $table->index(['tenant_id', 'id'], 'mm_support_received'));
        }
    }

    public function down(): void
    {
        // Keep private support messages and read receipts through application rollback.
    }
};
