<?php

use App\Models\Tenant;
use App\Models\TenantModuleEntitlement;
use App\Models\TenantSite;
use App\Models\User;

beforeEach(function () {
    $this->withoutVite();
    $this->owner = User::factory()->create(['role' => 'admin', 'is_active' => true, 'email_verified_at' => now(), 'approved_at' => now()]);
    foreach (['dahlia', 'elm'] as $slug) {
        $store = Tenant::create(['name' => ucfirst($slug), 'slug' => $slug]);
        $this->{$slug} = $store;
        TenantModuleEntitlement::create(['tenant_id' => $store->id, 'module_key' => 'managed_website', 'availability_status' => 'available', 'enabled_status' => 'enabled', 'billing_status' => 'trial', 'entitlement_source' => 'test']);
        $this->owner->tenants()->attach($store, ['role' => 'owner', 'membership_active' => true]);
    }
    config(['managed_website.editor_enabled' => true, 'managed_website.editor_tenant_ids' => [$this->dahlia->id, $this->elm->id]]);
    $this->actingAs($this->owner);
    $this->draft = ['theme_key' => 'outdoor-elements', 'contact_name' => 'Dahlia Gallery'];
});

test('returning to a website tab after switching saves only to its original business', function () {
    $this->get('https://dahlia.theeverbranch.com/website?tenant=dahlia')->assertOk();
    $this->get('https://elm.theeverbranch.com/website?tenant=elm')->assertOk();
    $this->post('https://dahlia.theeverbranch.com/website/setup', $this->draft)->assertRedirect();
    expect(TenantSite::withoutGlobalScopes()->pluck('tenant_id')->all())->toBe([$this->dahlia->id])
        ->and($this->dahlia->fresh()->managedSiteSetup?->contact_name)->toBe('Dahlia Gallery');
});

test('the shared console scopes the form and return link independently of the last visit', function () {
    $base = 'https://app.theeverbranch.com/website';
    $this->get($base.'?tenant=dahlia')->assertOk()
        ->assertSee('action="'.$base.'/setup?tenant_id='.$this->dahlia->id.'"', false);
    $this->get($base.'?tenant=elm')->assertOk();
    $this->post($base.'/setup?tenant_id='.$this->dahlia->id, $this->draft)
        ->assertRedirect($base.'?tenant_id='.$this->dahlia->id);
    expect(TenantSite::withoutGlobalScopes()->pluck('tenant_id')->all())->toBe([$this->dahlia->id]);
});

test('an ambiguous website bookmark asks for a choice and never shows the last business', function () {
    $this->withSession(['tenant_id' => $this->elm->id])
        ->get('https://app.theeverbranch.com/website')
        ->assertOk()->assertSeeText('Choose a website')->assertSeeText('Dahlia')->assertSeeText('Elm')
        ->assertDontSee('data-wizard', false);
});

test('a JSON setup save confirms the original business and never repeats a stale save', function () {
    $url = 'https://app.theeverbranch.com/website/setup?tenant_id='.$this->dahlia->id;
    $this->withSession(['tenant_id' => $this->elm->id])->postJson($url, $this->draft + ['new_site' => '1'])
        ->assertOk()->assertJsonPath('location', 'https://app.theeverbranch.com/website?tenant_id='.$this->dahlia->id);
    $this->postJson($url, ['new_site' => '1', 'contact_name' => 'Stale tab', 'theme_key' => 'outdoor-elements'])->assertConflict();
    expect($this->dahlia->fresh()->managedSiteSetup?->contact_name)->toBe('Dahlia Gallery');
});

test('the console scopes generated workspace links and leaves public links alone', function () {
    $this->get('https://app.theeverbranch.com/website?tenant=elm')->assertOk();
    expect(route('managed-website.index', [], false))->toBe('/website?tenant_id='.$this->elm->id)
        ->and(route('managed-website.index', ['tenant' => 'dahlia'], false))->toBe('/website?tenant=dahlia')
        ->and(route('managed-website.store.index', [], false))->toBe('/shop');
    $this->postJson('https://app.theeverbranch.com/website/setup?tenant=elm', $this->draft, ['X-Tenant-Id' => (string) $this->dahlia->id])->assertForbidden();
    $this->get('https://app.theeverbranch.com/website?tenant_id=elm')->assertForbidden();
    expect(TenantSite::withoutGlobalScopes()->count())->toBe(0);
});

test('a missing, conflicting or revoked workspace never falls through to another membership', function () {
    $this->withSession(['tenant_id' => $this->elm->id]);
    $this->post('https://app.theeverbranch.com/website/setup', $this->draft)->assertConflict();
    $this->post('https://dahlia.theeverbranch.com/website/setup?tenant=elm', $this->draft)->assertForbidden();
    $this->post('https://app.theeverbranch.com/website/setup?tenant=dahlia', $this->draft + ['tenant_id' => $this->elm->id])->assertForbidden();
    $this->owner->tenants()->updateExistingPivot($this->dahlia->id, ['membership_active' => false]);
    $this->post('https://dahlia.theeverbranch.com/website/setup', $this->draft)->assertForbidden();
    $this->post('https://app.theeverbranch.com/website/setup?tenant=dahlia', $this->draft)->assertForbidden();
    expect(TenantSite::withoutGlobalScopes()->count())->toBe(0);
});

test('a stale first setup cannot overwrite a draft created by a concurrent tab', function () {
    $url = 'https://dahlia.theeverbranch.com/website/setup';
    $this->post($url, $this->draft + ['new_site' => '1'])->assertRedirect();
    $this->post($url, ['new_site' => '1', 'contact_name' => 'Stale tab', 'theme_key' => 'outdoor-elements'])->assertConflict();
    expect($this->dahlia->fresh()->managedSiteSetup?->contact_name)->toBe('Dahlia Gallery');
});
