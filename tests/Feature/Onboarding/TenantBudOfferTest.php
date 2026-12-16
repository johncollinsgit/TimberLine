<?php

use App\Models\Tenant;
use App\Models\TenantAccessProfile;
use App\Models\User;
use App\Services\Bud\TenantBudService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    config(['bud.core_enabled' => true]);
    Http::preventStrayRequests();
    Mail::fake();
    Notification::fake();
    $this->tenant = Tenant::create(['name' => 'Fictional workshop', 'slug' => 'bud-test-workshop']);
    $this->user = User::factory()->tenantAdmin()->create(['is_active' => true, 'email_verified_at' => now()]);
    $this->user->tenants()->attach($this->tenant->id, ['role' => 'owner', 'membership_active' => true]);
    $this->profile = TenantAccessProfile::create(['tenant_id' => $this->tenant->id, 'plan_key' => 'base',
        'operating_mode' => 'direct', 'metadata' => ['self_service_registration' => true, 'self_service_offer' => 'store']]);
    $this->ask = fn (string $question) => app(TenantBudService::class)->respond($this->tenant, $this->user, $question);
});

test('Store account help distinguishes available support from developer work without granting access', function () {
    $answer = ($this->ask)('Are developer hours included in my plan?');
    expect($answer['reply'])->toContain('$24/month', 'no setup fee', 'Developer time is separate', 'Billing help and bug reporting')
        ->not->toContain('Everbranch Simple', 'two developer hours')
        ->and(($this->ask)('How do I add a product?')['reply'])->toContain('Add product', 'save a draft')
        ->and(($this->ask)('How do I connect my domain?')['reply'])->toContain('DNS records', 'separate estimate');
    $this->assertDatabaseCount('tenant_module_entitlements', 0);
    $this->assertDatabaseCount('tenant_support_tickets', 0);
    Http::assertNothingSent();
});

test('legacy Standard accounts retain their own agreement instead of adopting public Store pricing', function () {
    $this->profile->update(['metadata' => ['self_service_registration' => true]]);
    $answer = ($this->ask)('What is my pricing on Store?');
    expect($answer['reply'])->toContain('Everbranch Simple', 'original terms')->not->toContain('$24', 'Solo Trades');
    $this->assertDatabaseCount('tenant_module_entitlements', 0);
});

test('a billing issue can still reach support on Store', function () {
    $answer = ($this->ask)('I was charged twice.');
    expect($answer['ticket_id'])->toBeGreaterThan(0);
    $this->assertDatabaseHas('tenant_support_tickets', ['tenant_id' => $this->tenant->id, 'id' => $answer['ticket_id']]);
    Http::assertNothingSent();
});
