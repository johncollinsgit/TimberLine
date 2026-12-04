<?php

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('workspace_carrier_key_owners')) {
            Schema::create('workspace_carrier_key_owners', function (Blueprint $table): void {
                $table->char('key_digest', 64)->primary();
                $table->foreignId('tenant_id')->nullable()->constrained()->nullOnDelete();
            });
        }
        if (! Schema::hasTable('workspace_carrier_key_reviews')) {
            Schema::create('workspace_carrier_key_reviews', function (Blueprint $table): void {
                $table->foreignId('connection_id')->primary()->constrained('integration_connections')->cascadeOnDelete();
                $table->string('reason', 24);
            });
        }
        $this->completeConstraints('workspace_carrier_key_owners', 'key_digest', 'tenant_id', 'tenants', 'set null');
        $this->completeConstraints('workspace_carrier_key_reviews', 'connection_id', 'connection_id', 'integration_connections', 'cascade');

        DB::transaction(function (): void {
            // Keep only digests and row IDs. Existing connections, their status
            // and historical shipment bindings are never rewritten by this backfill.
            $owners = [];
            $reviews = [];
            DB::table('integration_connections')->where('provider', 'easypost')
                ->select(['id', 'tenant_id', 'access_token', 'external_account_secret'])->chunkById(200, function ($rows) use (&$owners, &$reviews): void {
                    foreach ($rows as $row) {
                        try {
                            if (filled($row->access_token)) {
                                $key = Crypt::decryptString($row->access_token);
                                if ($key !== '') {
                                    $owners[hash('sha256', $key)][$row->tenant_id][] = $row->id;
                                }
                            }
                            if (filled($row->external_account_secret)) {
                                Crypt::decryptString($row->external_account_secret);
                            }
                        } catch (DecryptException) {
                            $reviews[$row->id] = 'unreadable_key';
                        }
                    }
                });
            foreach ($owners as $digest => $tenants) {
                $owner = count($tenants) === 1 ? array_key_first($tenants) : null;
                $registry = DB::table('workspace_carrier_key_owners')->where('key_digest', $digest);
                $previous = $registry->lockForUpdate()->first(['tenant_id']);
                $shared = $owner === null || ($previous && ($previous->tenant_id === null || (int) $previous->tenant_id !== (int) $owner));
                if (! $previous) {
                    DB::table('workspace_carrier_key_owners')->insert(['key_digest' => $digest, 'tenant_id' => $shared ? null : $owner]);
                } elseif ($shared && $previous->tenant_id !== null) {
                    $registry->update(['tenant_id' => null]);
                }
                if ($shared) {
                    foreach ($tenants as $ids) {
                        foreach ($ids as $id) {
                            $reviews[$id] = 'shared_key';
                        }
                    }
                }
            }
            foreach ($reviews as $id => $reason) {
                DB::table('workspace_carrier_key_reviews')->updateOrInsert(['connection_id' => $id], ['reason' => $reason]);
            }
        });
    }

    /** MySQL can durably create a table before its ALTER TABLE constraints. */
    private function completeConstraints(string $table, string $primary, string $column, string $parent, string $onDelete): void
    {
        if (! Schema::hasIndex($table, [$primary], 'primary')) {
            Schema::table($table, fn (Blueprint $definition) => $definition->primary($primary));
        }
        $constraint = collect(Schema::getForeignKeys($table))->firstWhere('columns', [$column]);
        if ($constraint === null) {
            Schema::table($table, fn (Blueprint $definition) => $definition->foreign($column)->references('id')->on($parent)->onDelete($onDelete));
        } elseif ($constraint['foreign_table'] !== $parent || $constraint['foreign_columns'] !== ['id'] || strtolower($constraint['on_delete']) !== $onDelete) {
            throw new RuntimeException("Unexpected foreign key on {$table}.{$column}. Review it before continuing.");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_carrier_key_reviews');
        Schema::dropIfExists('workspace_carrier_key_owners');
    }
};
