<?php

use App\Models\IntegrationConnection;
use App\Models\Tenant;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

uses(Tests\TestCase::class);

it('resumes carrier ownership DDL and backfill without reassigning a key or altering an existing connection', function (): void {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Requires disposable MySQL.');
    }
    if (! app()->environment('testing') || ! preg_match('/(^|_)(ci|test|testing)(_|$)/i', DB::connection()->getDatabaseName())
        || ! in_array(config('database.connections.mysql.host'), ['127.0.0.1', 'localhost'], true)) {
        throw new RuntimeException('Requires a local disposable MySQL test schema.');
    }
    $migration = require database_path('migrations/2026_12_04_200000_create_workspace_carrier_key_owners.php');
    $suffix = (string) Str::uuid();
    $north = Tenant::query()->create(['name' => 'North test', 'slug' => 'north-'.$suffix]);
    $south = Tenant::query()->create(['name' => 'South test', 'slug' => 'south-'.$suffix]);
    $shared = 'EZTK_shared_'.$suffix;
    $private = 'EZTK_private_'.$suffix;
    $tombstone = hash('sha256', 'retired_'.$suffix);
    $connection = fn (Tenant $owner, string $key) => IntegrationConnection::query()->create([
        'tenant_id' => $owner->id, 'provider' => 'easypost', 'external_account_id' => (string) Str::uuid(),
        'access_token' => $key, 'external_account_secret' => 'fixture_webhook_'.$suffix,
        'status' => 'connected', 'metadata' => ['native_shipping' => ['mode' => 'test']],
    ]);
    $first = $connection($north, $shared);
    $second = $connection($south, $shared);
    $third = $connection($south, $private);
    $evidence = DB::table('integration_connections')->whereIn('id', [$first->id, $second->id, $third->id])->orderBy('id')->get();

    try {
        $migration->down();
        Schema::create('workspace_carrier_key_owners', function (Blueprint $table): void {
            $table->char('key_digest', 64);
            $table->unsignedBigInteger('tenant_id')->nullable();
        });
        DB::table('workspace_carrier_key_owners')->insert(['key_digest' => $tombstone, 'tenant_id' => null]);
        $migration->up();
        expect(Schema::hasIndex('workspace_carrier_key_owners', ['key_digest'], 'primary'))->toBeTrue()
            ->and(collect(Schema::getForeignKeys('workspace_carrier_key_owners'))->firstWhere('columns', ['tenant_id'])['on_delete'])->toBe('set null');

        $key = collect(Schema::getForeignKeys('workspace_carrier_key_reviews'))->firstWhere('columns', ['connection_id']);
        Schema::table('workspace_carrier_key_reviews', fn (Blueprint $table) => $table->dropForeign($key['name']));
        $migration->up();
        $migration->up();
        expect(collect(Schema::getForeignKeys('workspace_carrier_key_reviews'))->firstWhere('columns', ['connection_id'])['on_delete'])->toBe('cascade')
            ->and(DB::table('workspace_carrier_key_owners')->where('key_digest', hash('sha256', $shared))->first()->tenant_id)->toBeNull()
            ->and((int) DB::table('workspace_carrier_key_owners')->where('key_digest', hash('sha256', $private))->sole()->tenant_id)->toBe($south->id)
            ->and(DB::table('workspace_carrier_key_owners')->where('key_digest', $tombstone)->sole()->tenant_id)->toBeNull()
            ->and(DB::table('workspace_carrier_key_reviews')->whereIn('connection_id', [$first->id, $second->id])->pluck('reason')->all())->toBe(['shared_key', 'shared_key'])
            ->and(DB::table('workspace_carrier_key_reviews')->where('connection_id', $third->id)->exists())->toBeFalse()
            ->and(DB::table('integration_connections')->whereIn('id', [$first->id, $second->id, $third->id])->orderBy('id')->get())->toEqual($evidence);
    } finally {
        $north->delete();
        $south->delete();
        DB::table('workspace_carrier_key_owners')->whereIn('key_digest', [$tombstone, hash('sha256', $shared), hash('sha256', $private)])->delete();
    }
});
