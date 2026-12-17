<?php

use App\Models\MarketingCampaign;
use App\Models\MarketingCampaignRecipient;
use App\Models\MarketingEmailDelivery;
use App\Models\MarketingProfile;
use App\Models\Tenant;
use App\Models\TenantAccessProfile;
use App\Models\TenantModuleEntitlement;
use App\Models\TenantModuleState;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->withoutVite();
    Http::preventStrayRequests();
    Mail::fake();
    Notification::fake();
    $this->tenant = Tenant::create(['name' => 'Fictional Cedar', 'slug' => 'fictional-cedar']);
    $this->foreign = Tenant::create(['name' => 'Fictional Pine', 'slug' => 'fictional-pine']);
    foreach ([$this->tenant, $this->foreign] as $tenant) {
        TenantAccessProfile::create(['tenant_id' => $tenant->id, 'plan_key' => 'pro', 'operating_mode' => 'direct', 'source' => 'test']);
    }
    $this->owner = User::factory()->tenantAdmin()->create(['is_active' => true, 'email_verified_at' => now(), 'approved_at' => now()]);
    $this->owner->tenants()->attach($this->tenant->id, ['role' => 'owner', 'membership_active' => true]);
    $this->actingAs($this->owner);
    $this->base = 'https://app.theeverbranch.com/marketing';
    $this->page = $this->base.'/diagnostics?tenant='.$this->tenant->slug;
    $this->download = $this->base.'/diagnostics/deliveries.csv?tenant='.$this->tenant->slug;
    $this->recipient = MarketingProfile::create(['tenant_id' => $this->tenant->id, 'email' => 'reader@example.test']);
    $this->outsider = MarketingProfile::create(['tenant_id' => $this->foreign->id, 'email' => 'reader@example.test']);
    $this->delivery = fn (array $changes = []) => MarketingEmailDelivery::create($changes + [
        'tenant_id' => $this->tenant->id, 'marketing_profile_id' => $this->recipient->id,
        'provider' => 'sendgrid', 'email' => 'reader@example.test', 'message_subject' => 'Confidential purchase',
        'status' => 'failed', 'provider_message_id' => 'hidden-provider-reference', 'failed_at' => now(),
        'metadata' => ['provider_readiness_status' => 'incomplete', 'error_message' => '=private-message'],
        'raw_payload' => ['private' => 'sensitive-payload'],
    ]);
});

afterEach(function () {
    Http::assertNothingSent();
    Mail::assertNothingSent();
    Notification::assertNothingSent();
});

test('the diagnostics card opens a tenant report with the same redacted delivery failures in the CSV', function () {
    $this->travelTo(now()->startOfDay()->addHours(10));
    $failed = ($this->delivery)();
    $bounce = ($this->delivery)(['status' => 'sent', 'failed_at' => null, 'raw_payload' => ['last_event' => ['event' => 'bounce']]]);
    $success = ($this->delivery)(['status' => 'delivered', 'failed_at' => null]);
    $foreign = ($this->delivery)(['tenant_id' => $this->foreign->id, 'marketing_profile_id' => $this->outsider->id]);
    $mismatch = ($this->delivery)(['marketing_profile_id' => $this->outsider->id]);
    $before = MarketingEmailDelivery::count();
    $this->get($this->base.'/modules?tenant='.$this->tenant->slug)->assertOk()
        ->assertSeeText('Review diagnostics')->assertSee($this->page, false);
    $this->get($this->base.'/customers/'.$this->recipient->id.'?tenant='.$this->tenant->slug)
        ->assertOk()->assertSeeText('Review delivery issues')->assertSee($this->page.'&customer='.$this->recipient->id);
    $this->get($this->page)->assertOk()->assertSeeText('DEL-'.$failed->id)->assertSeeText('Bounced')
        ->assertSeeText('Check the sender setup and domain verification.')->assertDontSeeText('DEL-'.$success->id)
        ->assertDontSee('reader@example.test')->assertDontSee('sensitive-payload')->assertDontSee('hidden-provider-reference');
    $response = $this->get($this->download)->assertOk()->assertDownload()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    $csv = $response->streamedContent();
    expect($csv)->toContain('DEL-'.$failed->id.',', 'DEL-'.$bounce->id.',', 'Bounced', 'Incomplete setup')
        ->not->toContain('DEL-'.$foreign->id.',', 'DEL-'.$mismatch->id.',', 'DEL-'.$success->id.',', 'reader@example.test',
            'Confidential purchase', '=private-message', 'sensitive-payload', 'hidden-provider-reference')
        ->and(substr_count($csv, "\n"))->toBe(3)
        ->and(MarketingEmailDelivery::count())->toBe($before);
});

test('diagnostics applies dates and status to the full download even when results span pages', function () {
    $this->travelTo(now()->startOfDay()->addHours(10));
    $today = now()->toDateString();
    $old = ($this->delivery)();
    $old->forceFill(['created_at' => now()->subDay()])->save();
    $current = collect(range(1, 28))->map(fn () => ($this->delivery)());
    ($this->delivery)(['provider' => 'custom']);
    ($this->delivery)(['status' => 'unknown', 'failed_at' => null]);
    ($this->delivery)(['marketing_profile_id' => null]);
    $filters = '&from='.$today.'&to='.$today.'&status=failed&customer='.$this->recipient->id;
    $this->get($this->page.$filters.'&page=2')->assertOk()->assertSeeText('28 deliveries')
        ->assertSeeText('DEL-'.$current->first()->id)->assertDontSeeText('DEL-'.$current->last()->id);
    $csv = $this->get($this->download.$filters.'&page=2')->assertOk()->streamedContent();
    expect(substr_count($csv, "\n"))->toBe(29)
        ->and($csv)->toContain('DEL-'.$current->first()->id.',', 'DEL-'.$current->last()->id.',')
        ->not->toContain('DEL-'.$old->id.',', 'Unsupported', 'Unconfirmed');
    $this->get($this->page.'&status=unknown')->assertOk()->assertSeeText('Confirm delivery with support before retrying.');
    $this->getJson($this->download.'&from=2025-01-01&to=2025-02-01')->assertUnprocessable();
    $this->getJson($this->page.'&status[]=all')->assertUnprocessable();
});

test('only real attempts with a campaign and recipient in the active workspace appear in the report', function () {
    $attempt = function (Tenant $tenant, MarketingProfile $profile) {
        $campaign = MarketingCampaign::create(['tenant_id' => $tenant->id, 'name' => 'Weekly', 'status' => 'draft', 'channel' => 'email']);
        $recipient = MarketingCampaignRecipient::create(['campaign_id' => $campaign->id, 'marketing_profile_id' => $profile->id,
            'channel' => 'email', 'status' => 'approved']);

        return ($this->delivery)(['marketing_campaign_recipient_id' => $recipient->id]);
    };
    $expected = $attempt($this->tenant, $this->recipient);
    $attempt($this->foreign, $this->recipient);
    $attempt($this->tenant, $this->outsider);
    ($this->delivery)(['raw_payload' => ['dry_run' => true]]);
    ($this->delivery)(['raw_payload' => ['provider_result' => ['dry_run' => true]]]);
    $this->get($this->page.'&status=all')->assertOk()->assertSeeText('1 delivery')->assertSeeText('DEL-'.$expected->id);
    $csv = $this->get($this->download.'&status=all')->assertOk()->streamedContent();
    expect(substr_count($csv, "\n"))->toBe(2)->and($csv)->toContain('DEL-'.$expected->id.',');
});

test('empty diagnostics offers useful wider filters without circular links or an empty export', function () {
    $this->get($this->page)->assertOk()->assertSeeText('All attempts in this period')->assertDontSeeText('Download CSV');
    $this->get($this->page.'&status=all&customer='.$this->recipient->id)->assertOk()->assertSeeText('View all customers');
    $this->get($this->page.'&status=all')->assertOk()->assertSeeText('Try a different date range')
        ->assertDontSeeText('All attempts in this period')->assertDontSeeText('Download CSV');
});

test('a foreign workspace or customer cannot be selected for either diagnostics endpoint', function () {
    foreach ([$this->page, $this->download] as $path) {
        $this->get($path.'&customer='.$this->outsider->id)->assertNotFound();
        $this->get(str_replace($this->tenant->slug, $this->foreign->slug, $path))->assertForbidden();
    }
});

test('an unavailable diagnostics or reporting Branch denies the report and download', function ($module) {
    TenantModuleEntitlement::create(['tenant_id' => $this->tenant->id, 'module_key' => $module,
        'availability_status' => 'available', 'enabled_status' => 'disabled', 'entitlement_source' => 'test']);
    $this->get($this->page)->assertForbidden();
    $this->get($this->download)->assertForbidden();
    $this->get($this->base.'/modules?tenant='.$this->tenant->slug)->assertOk()->assertDontSee($this->page, false);
})->with(['diagnostics_advanced', 'reporting']);

test('a disabled customer Branch removes customer filters and blocks customer-specific downloads', function () {
    TenantModuleEntitlement::create(['tenant_id' => $this->tenant->id, 'module_key' => 'customers',
        'availability_status' => 'available', 'enabled_status' => 'disabled', 'entitlement_source' => 'test']);
    $this->get($this->page)->assertOk()->assertDontSeeText('Customer number');
    $this->get($this->page.'&customer='.$this->recipient->id)->assertForbidden();
    $this->get($this->download.'&customer='.$this->recipient->id)->assertForbidden();
});

test('a blocked setup cannot expose diagnostics through a saved link', function () {
    TenantModuleState::create(['tenant_id' => $this->tenant->id, 'module_key' => 'diagnostics_advanced', 'setup_status' => 'blocked']);
    $this->get($this->page)->assertForbidden();
    $this->get($this->download)->assertForbidden();
});

test('a new Store trial cannot open the report or download', function () {
    config()->set('self_service.trial_enabled', true);
    $trial = User::factory()->create(['is_active' => true, 'email_verified_at' => now(), 'role' => 'self_service_pending',
        'requested_via' => 'self_service_registration', 'onboarding_guide_answers' => ['business_template' => 'apparel']]);
    $this->actingAs($trial)->post(route('workspace.first-login.store'), ['us_business' => '1', 'workspace_name' => 'Fictional wool store',
        'template_key' => 'apparel', 'start_path' => 'self'])->assertRedirect();
    $shop = $trial->tenants()->sole();
    $this->actingAs($trial->fresh())->withSession(['tenant_id' => $shop->id]);
    foreach ([$this->page, $this->download] as $path) {
        $this->get(str_replace($this->tenant->slug, $shop->slug, $path))->assertStatus(423);
    }
});

test('workspace membership restricts diagnostic links even for an otherwise eligible user', function () {
    $this->owner->tenants()->updateExistingPivot($this->tenant->id, ['role' => 'member']);
    $this->get($this->page)->assertForbidden();
    $this->get($this->download)->assertForbidden();
    $this->get($this->base.'/modules?tenant='.$this->tenant->slug)->assertOk()->assertDontSee($this->page, false);
});

test('a large redacted delivery export spans batches in the same order as an interior page without cross-workspace rows', function () {
    $this->travelTo(now()->startOfDay()->addHours(10));
    $first = ($this->delivery)();
    $base = $first->getAttributes();
    unset($base['id']);
    for ($i = 0; $i < 50; $i++) {
        $batch = array_fill(0, 100, $base);
        $batch[] = ['tenant_id' => $this->foreign->id, 'marketing_profile_id' => $this->outsider->id] + $base;
        $batch[] = ['raw_payload' => '{"dry_run":true}'] + $base;
        $batch[] = ['marketing_profile_id' => $this->outsider->id] + $base;
        MarketingEmailDelivery::query()->insert($batch);
    }
    $expected = MarketingEmailDelivery::query()->forTenantId($this->tenant->id)
        ->where('marketing_profile_id', $this->recipient->id)->where('raw_payload->private', 'sensitive-payload')
        ->orderByDesc('id')->pluck('id')->map(fn ($id) => 'DEL-'.$id)->all();
    expect($expected)->toHaveCount(5001);
    $page = $this->get($this->page.'&page=137')->assertOk();
    $page->assertSeeTextInOrder(array_slice($expected, 3400, 25));
    $csv = $this->get($this->download.'&page=137')->assertOk()->streamedContent();
    preg_match_all('/^DEL-\d+(?=,)/m', $csv, $references);
    expect($references[0])->toBe($expected)
        ->and($csv)->not->toContain('reader@example.test', 'Confidential purchase', 'sensitive-payload', 'hidden-provider-reference');
});
