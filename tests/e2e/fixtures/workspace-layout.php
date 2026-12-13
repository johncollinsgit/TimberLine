<?php

use App\Models\Tenant;
use App\Models\TenantModuleEntitlement;
use App\Models\TenantModuleState;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../../vendor/autoload.php';
$app = require __DIR__.'/../../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->environment('testing') || DB::connection()->getDriverName() !== 'sqlite'
    || basename(DB::connection()->getDatabaseName()) !== 'workspace-layout-test.sqlite') {
    throw new RuntimeException('Requires the disposable workspace layout database.');
}

$tenant = Tenant::create(['name' => 'Maple Studio', 'slug' => 'maple-layout-fixture']);
TenantModuleEntitlement::create([
    'tenant_id' => $tenant->id, 'module_key' => 'workflow_automations',
    'availability_status' => 'available', 'enabled_status' => 'enabled',
    'billing_status' => 'add_on_comped', 'entitlement_source' => 'test',
]);

TenantModuleState::create(['tenant_id' => $tenant->id, 'module_key' => 'managed_website', 'enabled_override' => true]);

foreach (['owner' => false, 'wide' => true] as $login => $wideLayout) {
    $user = User::factory()->create(['name' => 'Maple Owner', 'email' => $login.'@layout.invalid',
        'approved_at' => now(), 'is_active' => true, 'role' => 'manager',
        'ui_preferences' => ['wide_layout' => $wideLayout]]);
    $user->tenants()->attach($tenant->id, ['role' => 'owner', 'membership_active' => true]);
}

User::factory()->platformAdmin()->create(['email' => 'operator@layout.invalid', 'approved_at' => now()]);
