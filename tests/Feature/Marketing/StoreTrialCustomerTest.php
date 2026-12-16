<?php

use App\Models\FieldServiceJob;
use App\Models\MarketingProfile;
use App\Models\User;
use App\Services\Onboarding\SelfServiceTrialService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

test('Store trial customers stay on the contact screen without loading or linking to Field Service', function (bool $expired): void {
    $this->withoutVite();
    Notification::fake();
    Http::preventStrayRequests();
    config()->set(['self_service.registration_enabled' => true, 'self_service.trial_enabled' => true]);
    $owner = User::factory()->create(['is_active' => true, 'email_verified_at' => now(), 'role' => 'self_service_pending',
        'requested_via' => 'self_service_registration', 'onboarding_guide_answers' => ['store_start' => true]]);
    $this->actingAs($owner)->post(route('workspace.first-login.store'), ['us_business' => '1', 'workspace_name' => 'Fictional Store Customers'])->assertRedirect();
    $tenant = $owner->tenants()->firstOrFail();
    $this->actingAs($owner->refresh());
    expect($tenant->accessProfile->metadata['self_service_offer'])->toBe('store');
    $customer = MarketingProfile::query()->create(['tenant_id' => $tenant->id, 'first_name' => 'Fictional', 'last_name' => 'Shopper',
        'email' => 'shopper@example.test', 'address_line_1' => '123 Example Lane']);
    FieldServiceJob::query()->create(['tenant_id' => $tenant->id, 'marketing_profile_id' => $customer->id,
        'title' => 'Unrelated retained job', 'status' => 'new', 'description' => 'Hidden job']);
    if ($expired) {
        $this->travelTo(\Carbon\CarbonImmutable::parse(app(SelfServiceTrialService::class)->status($tenant)['ends_at']));
    }

    $params = [$customer, 'tenant' => $tenant->slug];
    $this->get(route('marketing.customers', ['tenant' => $tenant->slug]))->assertOk()
        ->assertSee('data-message-customer-url=""', false)->assertSee('data-bulk-action-url=""', false);
    $this->getJson(route('marketing.customers.data', ['tenant' => $tenant->slug]))->assertForbidden();
    DB::enableQueryLog();
    DB::flushQueryLog();
    $page = $this->get(route('marketing.customers.show', $params))->assertOk()
        ->assertSeeText('Fictional Shopper')->assertSeeText('Customer information')->assertSee('123 Example Lane')
        ->assertDontSeeText('Open work')->assertDontSeeText('Job history')->assertDontSeeText('Unrelated retained job')
        ->assertDontSeeText('Open Prefilled SMS Draft')->assertDontSeeText('Directory controls');
    $queries = DB::getQueryLog();
    DB::disableQueryLog();
    expect(collect($queries)->contains(fn ($query) => str_contains($query['query'], 'field_service_jobs')))->toBeFalse();
    $edit = ['first_name' => 'Updated', 'last_name' => 'Shopper', 'email' => 'shopper@example.test'];
    if ($expired) {
        $page->assertDontSeeText('Save customer');
        $this->patch(route('marketing.customers.update', $params), $edit)->assertStatus(423);
        expect($customer->fresh()->first_name)->toBe('Fictional');
    } else {
        $page->assertSeeText('Save customer');
        $this->patch(route('marketing.customers.update', $params), $edit)->assertRedirect();
        expect($customer->fresh()->first_name)->toBe('Updated');
    }
    Http::assertNothingSent();
})->with(['active' => false, 'expired' => true]);
