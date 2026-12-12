<?php

use App\Models\Agreement;
use App\Models\AgreementAcceptance;
use App\Models\SubscriptionAuthorization;
use App\Models\Tenant;
use App\Models\TenantBillingOrder;
use App\Models\TenantBillingReceipt;
use App\Models\User;
use App\Services\Agreements\AgreementManagementService;
use App\Services\Agreements\AgreementTerminationService;
use App\Services\Billing\AgreementBillingActivationGuard;
use App\Services\Billing\TenantBillingReceiptLedger;
use App\Services\Marketing\TwilioSmsService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->withoutVite();
    Storage::fake('local');
    config()->set('app.url', 'https://app.theeverbranch.com');
    config()->set('evergrove.canonical_host', 'evergrove.test');
    config()->set('evergrove.hosts', ['evergrove.test', 'www.evergrove.test']);
    config()->set('tenancy.domains.canonical.scheme', 'https');
    config()->set('tenancy.domains.canonical.base_domain', 'theeverbranch.com');
    config()->set('tenancy.domains.canonical.public_host', 'theeverbranch.com');
    config()->set('tenancy.domains.canonical.landlord_host', 'app.theeverbranch.com');
    config()->set('tenancy.landlord.primary_host', 'app.theeverbranch.com');
    config()->set('tenancy.landlord.hosts', ['app.theeverbranch.com', 'localhost']);
    config()->set('tenancy.landlord.operator_roles', ['admin']);
    config()->set('tenancy.landlord.operator_emails', []);
});

function agreementTenant(string $slug = 'front-yard-foods'): Tenant
{
    return Tenant::query()->create(['name' => str($slug)->headline(), 'slug' => $slug]);
}

/** @return array{agreement:Agreement,token:string,password:string,url:string} */
function sentAgreement(Tenant $tenant, string $password = 'ProposalPass123'): array
{
    $management = app(AgreementManagementService::class);
    $agreement = $management->prepareFrontYardFoods($tenant, null, 120000, 60000, 60000);
    $access = $management->send($agreement, null, $password);
    $token = basename(parse_url($access['url'], PHP_URL_PATH));

    return ['agreement' => $agreement->fresh(['currentVersion']), 'token' => $token, 'password' => $password, 'url' => $access['url']];
}

function acceptancePayload(array $overrides = []): array
{
    return array_merge([
        'signer_legal_name' => 'Laura K. Lee',
        'signer_title' => 'Owner',
        'signer_email' => 'laura@example.test',
        'electronic_signature_value' => 'Laura K. Lee',
        'authorized_to_bind' => '1',
        'accepted_scope' => '1',
        'accepted_pricing' => '1',
        'accepted_subscription' => '1',
        'accepted_hourly_rate' => '1',
        'accepted_termination' => '1',
        'electronic_consent' => '1',
    ], $overrides);
}

test('front yard agreement pricing stays separate configurable and idempotent', function (): void {
    $tenant = agreementTenant();
    $service = app(AgreementManagementService::class);
    $first = $service->prepareFrontYardFoods($tenant, null, 125000, 62500, 62500);
    $second = $service->prepareFrontYardFoods($tenant, null, 125000, 62500, 62500);

    $cards = collect($first->currentVersion->pricing_payload['cards'])->keyBy('key');
    expect($second->id)->toBe($first->id)
        ->and($first->versions()->count())->toBe(1)
        ->and($cards['shopify_basic_monthly']['amount_cents'])->toBe(3900)
        ->and($cards['everbranch_onboarding']['amount_cents'])->toBe(29900)
        ->and($cards['everbranch_launch_partner']['amount_cents'])->toBe(5900)
        ->and($cards['everbranch_standard']['amount_cents'])->toBe(14900)
        ->and($cards['shopify_implementation']['amount_cents'])->toBe(125000)
        ->and($cards['included_messaging']['amount_cents'])->toBe(0)
        ->and($cards['sms_overage']['amount_micros'])->toBe(50000)
        ->and($cards['email_overage']['amount_micros'])->toBe(5000)
        ->and($cards['out_of_scope']['amount_cents'])->toBe(5000)
        ->and($first->currentVersion->subscription_payload['pricing_model'])->toBe('agreement_specific')
        ->and($first->currentVersion->subscription_payload['billing_lane'])->toBe('stripe_direct')
        ->and($first->currentVersion->subscription_payload['provider'])->toBe('stripe')
        ->and($first->currentVersion->rendered_content)->toContain('Shopify and Everbranch are never combined')
        ->and($first->currentVersion->rendered_content)->toContain('Shopify store expenses')
        ->and($first->currentVersion->rendered_content)->toContain('Third-party apps and services')
        ->and($first->currentVersion->rendered_content)->toContain('Everbranch setup and monthly service')
        ->and($first->currentVersion->rendered_content)->toContain('Evergrove implementation services')
        ->and($first->currentVersion->rendered_content)->toContain('Square, catalog, and inventory workflow')
        ->and($first->currentVersion->rendered_content)->toContain('Classes, consultations, and booking setup')
        ->and($first->currentVersion->rendered_content)->toContain('Evergrove will not sell Front Yard Foods data')
        ->and($first->currentVersion->rendered_content)->toContain('internal business management only')
        ->and($first->currentVersion->rendered_content)->toContain('does not include a separate Front Yard Foods App Store listing');

    $changed = $service->prepareFrontYardFoods($tenant, null, 125000, 62500, 62500, 'Import up to 75 currently active products.');
    expect($changed->versions()->count())->toBe(2)
        ->and($changed->currentVersion->scope_payload['additional_scope'])->toBe('Import up to 75 currently active products.')
        ->and($changed->currentVersion->rendered_content)->toContain('Import up to 75 currently active products.');
});

test('managed website agreement is tenant specific bounded and wired for recurring founder pricing', function (): void {
    $tenant = agreementTenant('carolina-barrel-co');
    $service = app(AgreementManagementService::class);
    $agreement = $service->prepareManagedWebsite($tenant, null, 29900, 8900, 14900);
    $sameAgreement = $service->prepareManagedWebsite($tenant, null, 29900, 8900, 14900);
    $cards = collect($agreement->currentVersion->pricing_payload['cards'])->keyBy('key');
    $subscription = $agreement->currentVersion->subscription_payload;

    expect($sameAgreement->id)->toBe($agreement->id)
        ->and($agreement->template_key)->toBe(Agreement::TEMPLATE_MANAGED_WEBSITE_CLIENT_SERVICES)
        ->and($agreement->title)->toBe('Carolina Barrel Co — Everbranch Managed Website Launch Partner Agreement')
        ->and($cards['everbranch_onboarding']['amount_cents'])->toBe(29900)
        ->and($cards['everbranch_launch_partner']['amount_cents'])->toBe(8900)
        ->and($cards['everbranch_standard']['amount_cents'])->toBe(14900)
        ->and($subscription['purchase_key'])->toBe('everbranch.managed_website_launch_partner')
        ->and($subscription['promotional_cycles'])->toBe(6)
        ->and($subscription['authorized_line_items'])->toContain([
            'key' => 'everbranch_standard',
            'amount_cents' => 14900,
            'frequency' => 'month',
            'starts_cycle' => 7,
        ])
        ->and($agreement->currentVersion->rendered_content)->toContain('up to ten client-supplied photograph or catalog-content additions or replacements')
        ->and($agreement->currentVersion->rendered_content)->toContain('up to two consolidated content-update requests')
        ->and($agreement->currentVersion->rendered_content)->toContain('access for up to three named client users')
        ->and($agreement->currentVersion->rendered_content)->toContain('managed, bespoke website service')
        ->and($agreement->currentVersion->rendered_content)->toContain('eligible enhancements released generally to the same service plan')
        ->and($agreement->currentVersion->rendered_content)->toContain('does not promise a particular future feature')
        ->and($agreement->currentVersion->rendered_content)->toContain('does not by itself create a binding order')
        ->and($agreement->currentVersion->rendered_content)->not->toContain('Collins Electric')
        ->and($agreement->currentVersion->rendered_content)->not->toContain('Front Yard Foods');
});

test('landlord can prepare a managed website agreement from the agreement form', function (): void {
    $tenant = agreementTenant('managed-website-form');
    $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
    $host = app('router')->getRoutes()->getByName('landlord.agreements.store')?->getDomain() ?: 'app.theeverbranch.com';
    config()->set('tenancy.landlord.primary_host', $host);
    config()->set('tenancy.landlord.hosts', [$host]);

    $response = $this->actingAs($admin)->post('http://'.$host.'/landlord/agreements', [
        'tenant_id' => $tenant->id,
        'template_key' => Agreement::TEMPLATE_MANAGED_WEBSITE_CLIENT_SERVICES,
        'onboarding_amount' => '299.00',
        'launch_partner_amount' => '89.00',
        'standard_amount' => '149.00',
    ]);

    $agreement = Agreement::query()->forTenant($tenant)->where('template_key', Agreement::TEMPLATE_MANAGED_WEBSITE_CLIENT_SERVICES)->firstOrFail();
    $response->assertRedirect(route('landlord.agreements.show', $agreement));
    expect($agreement->currentVersion->subscription_payload['promotional_amount_cents'])->toBe(8900);
});

test('managed website acceptance authorizes the exact initial and recurring Stripe schedule', function (): void {
    $tenant = agreementTenant('managed-website-billing');
    $management = app(AgreementManagementService::class);
    $agreement = $management->prepareManagedWebsite($tenant, null, 29900, 8900, 14900);
    $access = $management->send($agreement, null, 'ProposalPass123');
    $token = basename(parse_url($access['url'], PHP_URL_PATH));
    $url = 'http://evergrove.test/proposals/'.$token;

    $this->post($url.'/unlock', ['password' => 'ProposalPass123'])->assertRedirect();
    $this->post($url.'/accept', acceptancePayload(['signer_email' => 'owner@carolina.test']))->assertRedirect();

    $authorization = SubscriptionAuthorization::query()->where('agreement_id', $agreement->id)->firstOrFail();
    $order = TenantBillingOrder::query()->where('agreement_id', $agreement->id)->firstOrFail();
    $lines = collect($order->line_items)->keyBy('key');

    expect($authorization->purchase_key)->toBe('everbranch.managed_website_launch_partner')
        ->and($authorization->promotional_amount_cents)->toBe(8900)
        ->and($authorization->promotional_cycles)->toBe(6)
        ->and($authorization->standard_amount_cents)->toBe(14900)
        ->and($order->authorized_subtotal_cents)->toBe(38800)
        ->and($lines['everbranch_onboarding']['payment_timing'])->toBe('due_on_acceptance')
        ->and($lines['everbranch_launch_partner']['payment_timing'])->toBe('recurring_current')
        ->and($lines['everbranch_launch_partner']['cycles'])->toBe(6)
        ->and($lines['everbranch_standard']['payment_timing'])->toBe('recurring_future')
        ->and($lines['everbranch_standard']['starts_cycle'])->toBe(7);
});

test('disposable sandbox agreements never replace or version the client agreement', function (): void {
    $tenant = agreementTenant();
    $service = app(AgreementManagementService::class);
    $client = $service->prepareFrontYardFoods($tenant, null);
    $clientHash = $client->currentVersion->content_hash;

    $firstSandbox = $service->createFrontYardFoodsSandboxValidation($tenant, null);
    $secondSandbox = $service->createFrontYardFoodsSandboxValidation($tenant, null);
    $clientAgain = $service->prepareFrontYardFoods($tenant, null);

    expect($firstSandbox->id)->not->toBe($secondSandbox->id)
        ->and($firstSandbox->agreement_type)->toBe(Agreement::TYPE_SANDBOX_VALIDATION)
        ->and($firstSandbox->template_key)->toBe(Agreement::TEMPLATE_FRONT_YARD_SANDBOX_VALIDATION)
        ->and($firstSandbox->title)->toStartWith('TEST MODE ONLY')
        ->and($firstSandbox->currentVersion->subscription_payload['validation_only'])->toBeTrue()
        ->and($clientAgain->id)->toBe($client->id)
        ->and($clientAgain->currentVersion->content_hash)->toBe($clientHash)
        ->and($clientAgain->versions()->count())->toBe(1);

    $firstSandbox->forceFill(['status' => 'active'])->save();
    expect(fn () => $service->createAmendment($firstSandbox, null))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $service->createSupplementalWork($firstSandbox, null, 'Not allowed', 5000))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $service->createImplementationMilestone($firstSandbox, null))->toThrow(InvalidArgumentException::class)
        ->and(fn () => app(AgreementTerminationService::class)->request($firstSandbox, null))->toThrow(InvalidArgumentException::class);
});

test('proposal private link opens directly and remains host locked and secret safe', function (): void {
    $sent = sentAgreement(agreementTenant());
    $agreement = $sent['agreement'];

    expect($agreement->public_token_hash)->toBe(hash('sha256', $sent['token']))
        ->and($agreement->public_token_hash)->not->toBe($sent['token'])
        ->and(Hash::check($sent['password'], $agreement->password_hash))->toBeTrue()
        ->and($agreement->password_hash)->not->toContain($sent['password']);

    $this->get('http://not-evergrove.test/proposals/'.$sent['token'])->assertNotFound();
    $this->get('http://evergrove.test/proposals/'.$sent['token'])->assertOk()->assertSeeText('Pricing and authorization')->assertDontSee('name="password"', false);
    $this->post('http://evergrove.test/proposals/'.$sent['token'].'/unlock', ['password' => 'wrong-password'])->assertSessionHasErrors('password');
    $this->post('http://evergrove.test/proposals/'.$sent['token'].'/unlock', ['password' => $sent['password']])->assertRedirect();
    $this->get('http://evergrove.test/proposals/'.$sent['token'])
        ->assertOk()
        ->assertSeeText('Pricing and authorization')
        ->assertSeeText('$50.00')
        ->assertSee('signer_legal_name', false)
        ->assertSee('electronic_signature_value', false)
        ->assertSeeText('Evergrove uses Front Yard Foods data')
        ->assertSee('placeholder="Full legal name"', false)
        ->assertDontSee('placeholder="Laura ..."', false);
    $this->assertDatabaseHas('agreement_events', ['agreement_id' => $agreement->id, 'event_type' => 'password_failed']);
});

test('proposal overview uses the locked customer agreement without leaking another customer', function (): void {
    $tenant = agreementTenant('collins-electric');
    $management = app(AgreementManagementService::class);
    $agreement = $management->prepareCollinsElectric($tenant, null, 29900, 6900, 6900);
    $access = $management->send($agreement, null, 'ProposalPass123');
    $token = basename(parse_url($access['url'], PHP_URL_PATH));
    $url = 'http://evergrove.test/proposals/'.$token;

    $this->post($url.'/unlock', ['password' => 'ProposalPass123'])->assertRedirect();
    $this->get($url)
        ->assertOk()
        ->assertSeeText('Provide Collins Electric with a branded field-operations workspace')
        ->assertSeeText('Evergrove will use Collins Electric data only')
        ->assertDontSeeText('Front Yard Foods data')
        ->assertDontSeeText('Shopify store expenses');
});

test('short agreement link redirects to the current private proposal', function (): void {
    $sent = sentAgreement(agreementTenant());
    $management = app(AgreementManagementService::class);
    $shortUrl = $management->shortPublicUrl($sent['agreement']);
    $invalidUrl = substr($shortUrl, 0, -1).(str_ends_with($shortUrl, 'a') ? 'b' : 'a');

    $this->get($shortUrl)->assertRedirect($sent['url']);
    $this->get($invalidUrl)->assertNotFound();

    $management->send($sent['agreement']->fresh(['currentVersion']), null, 'ReplacementPass123');

    $this->get($shortUrl)->assertNotFound();
});

test('evergrove agreement pages use a host-only session cookie for private links', function (): void {
    config()->set('session.domain', 'theeverbranch.com');
    $sent = sentAgreement(agreementTenant());

    $this->get('http://evergrove.test/proposals/'.$sent['token'])->assertOk();

    expect(config('session.domain'))->toBeNull();
});

test('operator can text one agreement link to comma separated distinct recipients', function (): void {
    $tenant = agreementTenant('collins-electric');
    $agreement = app(AgreementManagementService::class)->prepareFrontYardFoods($tenant, null);
    $operator = User::factory()->create(['role' => 'admin', 'is_active' => true, 'email_verified_at' => now()]);

    $twilio = \Mockery::mock(TwilioSmsService::class);
    $twilio->shouldReceive('sendSms')
        ->twice()
        ->withArgs(fn (string $phone, string $message, array $options): bool => in_array($phone, ['(864) 640-6642', '(931) 703-0915'], true)
            && str_contains($message, 'workspace is ready')
            && str_contains($message, 'evergrove.test/a/'.$agreement->id.'/')
            && ! str_contains($message, '/proposals/')
            && ! str_contains($message, 'Code:')
            && $options['tenant_id'] === $tenant->id)
        ->andReturn([
            'success' => true,
            'provider' => 'twilio',
            'provider_message_id' => 'sms-test',
            'status' => 'sent',
        ]);
    app()->instance(TwilioSmsService::class, $twilio);

    $this->actingAs($operator)
        ->post('https://app.theeverbranch.com/landlord/agreements/'.$agreement->id.'/send-text', [
            'recipient_phone' => '(864) 640-6642, 8646406642, (931) 703-0915',
            'expires_in_days' => 14,
        ])
        ->assertRedirect(route('landlord.agreements.show', $agreement))
        ->assertSessionHas('status', 'Agreement link was texted to 2 recipients.');

    $agreement->refresh();
    $event = $agreement->events()->where('event_type', 'agreement_text_sent')->firstOrFail();
    expect($agreement->recipient_phone)->toBe('(864) 640-6642, (931) 703-0915')
        ->and($agreement->sms_sent_at)->not->toBeNull()
        ->and(data_get($event->metadata, 'recipient_phones'))->toBe(['(864) 640-6642', '(931) 703-0915']);
});

test('operator can tailor an agreement message and include a previewed MMS image', function (): void {
    $tenant = agreementTenant('collins-electric');
    $agreement = app(AgreementManagementService::class)->prepareFrontYardFoods($tenant, null);
    $operator = User::factory()->create(['role' => 'admin', 'is_active' => true, 'email_verified_at' => now()]);
    $imageUrl = 'https://cdn.example.test/collins-service-card.jpg';

    $twilio = \Mockery::mock(TwilioSmsService::class);
    $twilio->shouldReceive('sendSms')->once()->andReturn(['success' => true]);
    app()->instance(TwilioSmsService::class, $twilio);

    $this->actingAs($operator)->post('https://app.theeverbranch.com/landlord/agreements/'.$agreement->id.'/send-text', [
        'recipient_phone' => '(864) 640-6642',
        'message_intro' => 'Your electrical workspace is ready, {{tenant_name}}.',
        'image_url' => $imageUrl,
    ])->assertRedirect();

    $agreement->refresh();
    expect($agreement->agreement_sms_message)->toBe('Your electrical workspace is ready, Collins Electric.')
        ->and($agreement->agreement_mms_image_url)->toBe($imageUrl);
});

test('front yard first checkout agreement can leave implementation pricing to a separate work order', function (): void {
    $tenant = agreementTenant();
    $agreement = app(AgreementManagementService::class)->prepareFrontYardFoods($tenant, null, null, null, null);
    $cards = collect($agreement->currentVersion->pricing_payload['cards'])->keyBy('key');

    expect($cards['shopify_implementation']['amount_cents'])->toBeNull()
        ->and($cards['shopify_implementation']['display_amount'])->toBe('Separate written quote/work order')
        ->and($cards['shopify_implementation']['detail'])->toContain('Not charged in the first Checkout')
        ->and($agreement->currentVersion->pricing_payload['implementation_payment_schedule']['due_on_acceptance_cents'])->toBeNull()
        ->and($agreement->currentVersion->rendered_content)->toContain('Separate written quote/work order');
});

test('acceptance binds every confirmation and authorizes a billing order without creating a charge', function (): void {
    $sent = sentAgreement(agreementTenant());
    $url = 'http://evergrove.test/proposals/'.$sent['token'];
    $this->post($url.'/unlock', ['password' => $sent['password']])->assertRedirect();
    $this->post($url.'/accept', acceptancePayload())->assertRedirect();

    $agreement = $sent['agreement']->fresh(['currentVersion', 'acceptance']);
    $authorization = SubscriptionAuthorization::query()->where('agreement_id', $agreement->id)->firstOrFail();
    expect($agreement->status)->toBe('active')
        ->and($agreement->acceptance)->not->toBeNull()
        ->and($agreement->acceptance->agreement_version_id)->toBe($agreement->current_version_id)
        ->and($authorization->status)->toBe('authorized_pending_provider')
        ->and($authorization->billing_lane)->toBe('stripe_direct')
        ->and($authorization->provider)->toBe('stripe')
        ->and($authorization->provider_subscription_id)->toBeNull()
        ->and($authorization->authorized_line_items)->toHaveCount(5)
        ->and(TenantBillingOrder::query()->where('agreement_id', $agreement->id)->value('status'))->toBe('authorized')
        ->and(TenantBillingOrder::query()->where('agreement_id', $agreement->id)->value('provider_checkout_session_id'))->toBeNull();
    Storage::disk('local')->assertExists((string) $agreement->acceptance->snapshot_path);
    expect(hash('sha256', Storage::disk('local')->get($agreement->acceptance->snapshot_path)))->toBe($agreement->acceptance->snapshot_hash);

    $this->post($url.'/accept', acceptancePayload())->assertRedirect();
    expect(AgreementAcceptance::query()->where('agreement_id', $agreement->id)->count())->toBe(1);
});

test('every agreement download surface streams the signed immutable snapshot', function (): void {
    $tenant = agreementTenant('download-client');
    $sent = sentAgreement($tenant);
    $this->post($sent['url'].'/unlock', ['password' => $sent['password']])->assertRedirect();
    $this->post($sent['url'].'/accept', acceptancePayload())->assertRedirect();
    $agreement = $sent['agreement']->fresh(['acceptance']);
    $snapshot = (string) Storage::disk('local')->get((string) $agreement->acceptance->snapshot_path);

    $this->get($sent['url'].'/download')
        ->assertOk()
        ->assertDownload('everbranch-agreement-'.$agreement->id.'.html')
        ->assertStreamedContent($snapshot);

    $tenantUser = User::factory()->create(['role' => 'admin', 'is_active' => true]);
    $tenantUser->tenants()->attach($tenant->id, ['role' => 'admin', 'membership_active' => true]);
    $this->actingAs($tenantUser)
        ->get('https://app.theeverbranch.com/agreements/'.$agreement->id.'/download?tenant='.$tenant->slug)
        ->assertOk()
        ->assertDownload('user-agreement-'.$agreement->id.'.html')
        ->assertStreamedContent($snapshot);

    $operator = User::factory()->create(['role' => 'admin', 'is_active' => true]);
    $this->actingAs($operator)
        ->get('https://app.theeverbranch.com/landlord/agreements/'.$agreement->id.'/download')
        ->assertOk()
        ->assertDownload('agreement-'.$agreement->id.'-accepted.html')
        ->assertStreamedContent($snapshot);
});

test('invalid public acceptance returns to the agreement form instead of the post-only endpoint', function (): void {
    $sent = sentAgreement(agreementTenant());
    $url = 'http://evergrove.test/proposals/'.$sent['token'];

    $this->post($url.'/unlock', ['password' => $sent['password']])->assertRedirect();
    $this->post($url.'/accept', acceptancePayload(['electronic_consent' => null]))
        ->assertRedirect($url.'#acceptance')
        ->assertSessionHasErrors('electronic_consent');
});

test('acceptance is rejected unless every checkbox and typed signature match', function (): void {
    $sent = sentAgreement(agreementTenant());
    $url = 'http://evergrove.test/proposals/'.$sent['token'];
    $this->post($url.'/unlock', ['password' => $sent['password']]);
    $payload = acceptancePayload(['electronic_signature_value' => 'Someone Else']);
    unset($payload['accepted_hourly_rate']);
    $this->post($url.'/accept', $payload)->assertSessionHasErrors(['accepted_hourly_rate']);
    expect(AgreementAcceptance::query()->count())->toBe(0)->and(SubscriptionAuthorization::query()->count())->toBe(0);
});

test('expired and revoked proposal links fail closed', function (): void {
    $expired = sentAgreement(agreementTenant('expired-client'));
    $expired['agreement']->forceFill(['access_expires_at' => now()->subMinute()])->save();
    $this->get('http://evergrove.test/proposals/'.$expired['token'])->assertStatus(410);

    $revoked = sentAgreement(agreementTenant('revoked-client'));
    app(AgreementManagementService::class)->revoke($revoked['agreement'], null);
    $this->get('http://evergrove.test/proposals/'.$revoked['token'])->assertStatus(410);
});

test('accepted versions and evidence are immutable', function (): void {
    $sent = sentAgreement(agreementTenant());
    $version = $sent['agreement']->currentVersion;
    expect(fn () => $version->forceFill(['title' => 'Changed'])->save())->toThrow(RuntimeException::class);

    $url = 'http://evergrove.test/proposals/'.$sent['token'];
    $this->post($url.'/unlock', ['password' => $sent['password']]);
    $this->post($url.'/accept', acceptancePayload());
    $acceptance = AgreementAcceptance::query()->firstOrFail();
    expect(fn () => $acceptance->forceFill(['signer_title' => 'Changed'])->save())->toThrow(RuntimeException::class);
});

test('tenant agreements are financially permissioned tenant scoped and hide internal notes', function (): void {
    $tenantA = agreementTenant('tenant-a');
    $tenantB = agreementTenant('tenant-b');
    $sent = sentAgreement($tenantA);
    $url = 'http://evergrove.test/proposals/'.$sent['token'];
    $this->post($url.'/unlock', ['password' => $sent['password']]);
    $this->post($url.'/accept', acceptancePayload());
    $sent['agreement']->forceFill(['internal_notes' => 'PRIVATE LANDLORD NOTE'])->save();

    $ownerA = User::factory()->create(['role' => 'admin', 'is_active' => true]);
    $ownerA->tenants()->attach($tenantA->id, ['role' => 'owner']);
    $ownerB = User::factory()->create(['role' => 'admin', 'is_active' => true]);
    $ownerB->tenants()->attach($tenantB->id, ['role' => 'owner']);

    $this->actingAs($ownerA)->get('http://tenant-a.theeverbranch.com/agreements?tenant=tenant-a')
        ->assertOk()
        ->assertSeeText('User Agreements')
        ->assertDontSeeText('PRIVATE LANDLORD NOTE')
        ->assertDontSee('data-tenant-theme="everbranch"', false);
    $this->actingAs($ownerB)->get('http://tenant-b.theeverbranch.com/agreements/'.$sent['agreement']->id.'?tenant=tenant-b')->assertNotFound();
});

test('sandbox agreements and their receipts are hidden from tenant agreement pages', function (): void {
    $tenant = agreementTenant();
    $service = app(AgreementManagementService::class);
    $sandbox = $service->createFrontYardFoodsSandboxValidation($tenant, null);
    $access = $service->send($sandbox, null, 'SandboxPass123');
    $token = basename(parse_url($access['url'], PHP_URL_PATH));
    $url = 'http://evergrove.test/proposals/'.$token;
    $this->post($url.'/unlock', ['password' => 'SandboxPass123']);
    $this->post($url.'/accept', acceptancePayload(['signer_email' => 'john@example.test']))->assertRedirect();
    $order = TenantBillingOrder::query()->where('agreement_id', $sandbox->id)->firstOrFail();
    TenantBillingReceipt::query()->create([
        'tenant_id' => $tenant->id,
        'tenant_billing_order_id' => $order->id,
        'subscription_authorization_id' => $order->subscription_authorization_id,
        'provider' => 'stripe',
        'provider_receipt_id' => 'in_sandbox_hidden',
        'status' => 'paid',
        'currency' => 'USD',
        'subtotal_amount_cents' => 35800,
        'tax_amount_cents' => 0,
        'total_amount_cents' => 35800,
        'provider_calculated_tax' => true,
        'billed_at' => now(),
        'paid_at' => now(),
    ]);
    $owner = User::factory()->create(['role' => 'admin', 'is_active' => true]);
    $owner->tenants()->attach($tenant->id, ['role' => 'owner']);

    $this->actingAs($owner)
        ->get('http://front-yard-foods.theeverbranch.com/agreements?tenant=front-yard-foods')
        ->assertOk()
        ->assertDontSeeText('TEST MODE ONLY')
        ->assertDontSeeText('in_sandbox_hidden');
    $this->actingAs($owner)
        ->get('http://front-yard-foods.theeverbranch.com/agreements/'.$sandbox->id.'?tenant=front-yard-foods')
        ->assertNotFound();
    $this->actingAs($owner)
        ->get('http://front-yard-foods.theeverbranch.com/agreements/'.$sandbox->id.'/download?tenant=front-yard-foods')
        ->assertNotFound();
});

test('provider receipts are idempotent tax aware and cannot cross tenant boundaries', function (): void {
    $tenant = agreementTenant();
    $other = agreementTenant('other-client');
    $ledger = app(TenantBillingReceiptLedger::class);
    $receipt = ['provider_receipt_id' => 'shopify-bill-123', 'invoice_number' => 'B-123', 'status' => 'paid', 'subtotal_amount_cents' => 5900, 'tax_amount_cents' => 354, 'total_amount_cents' => 6254, 'receipt_url' => 'https://admin.shopify.com/store/example/settings/billing', 'billed_at' => now()];
    $ledger->recordVerifiedProviderReceipt($tenant, 'shopify', $receipt);
    $ledger->recordVerifiedProviderReceipt($tenant, 'shopify', $receipt);

    expect(TenantBillingReceipt::query()->count())->toBe(1)
        ->and(TenantBillingReceipt::query()->first()->provider_calculated_tax)->toBeTrue()
        ->and(fn () => $ledger->recordVerifiedProviderReceipt($other, 'shopify', $receipt))->toThrow(InvalidArgumentException::class);
});

test('billing activation remains blocked after signature until provider and fulfillment evidence exist', function (): void {
    $sent = sentAgreement(agreementTenant());
    $url = 'http://evergrove.test/proposals/'.$sent['token'];
    $this->post($url.'/unlock', ['password' => $sent['password']]);
    $this->post($url.'/accept', acceptancePayload());
    $authorization = SubscriptionAuthorization::query()->firstOrFail();
    $result = app(AgreementBillingActivationGuard::class)->evaluate($authorization);

    expect($result['allowed'])->toBeFalse()
        ->and($result['reasons'])->toContain('verified_provider_subscription_required')
        ->and($result['reasons'])->toContain('active_provider_ledger_subscription_required')
        ->and($result['reasons'])->toContain('settled_agreement_billing_order_required')
        ->and($result['reasons'])->toContain('configured_promotional_schedule_required')
        ->and($result['reasons'])->toContain('audited_entitlement_fulfillment_required');
});

test('termination tracks notice export window client ownership and child amendments', function (): void {
    $sent = sentAgreement(agreementTenant());
    $url = 'http://evergrove.test/proposals/'.$sent['token'];
    $this->post($url.'/unlock', ['password' => $sent['password']]);
    $this->post($url.'/accept', acceptancePayload());
    $agreement = $sent['agreement']->fresh(['currentVersion']);
    $effective = now()->addDays(30)->startOfDay();
    $termination = app(AgreementTerminationService::class)->request($agreement, null, 'Client request', $effective);
    app(AgreementTerminationService::class)->markExport($agreement->fresh(), null, 'requested', 'export-job-17');

    expect($agreement->fresh()->status)->toBe('termination_pending')
        ->and($termination->effective_at->toDateString())->toBe($effective->toDateString())
        ->and($termination->export_window_ends_at->toDateString())->toBe($effective->copy()->addDays(30)->toDateString())
        ->and($termination->fresh()->export_status)->toBe('requested')
        ->and($agreement->currentVersion->termination_payload['terms'])->toContain('Front Yard Foods keeps its Shopify store, Square account, domain, branding, content, and client-owned data.')
        ->and($agreement->currentVersion->termination_payload['terms'])->toContain('The shared Everbranch application remains in the App Store; termination does not remove it.');

    $amendment = app(AgreementManagementService::class)->createAmendment($agreement->fresh(), null, 50000, 'Add a final data mapping workshop.');
    expect($amendment->parent_agreement_id)->toBe($agreement->id)
        ->and($amendment->status)->toBe('draft')
        ->and($amendment->currentVersion->version_number)->toBe(1)
        ->and($amendment->currentVersion->rendered_content)->toContain('Add a final data mapping workshop.');
});

test('landlord agreement management is host locked and operator only', function (): void {
    $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
    $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
    $registeredHost = app('router')->getRoutes()->getByName('landlord.agreements.index')?->getDomain() ?: parse_url(route('landlord.agreements.index'), PHP_URL_HOST) ?: 'localhost';
    config()->set('tenancy.landlord.primary_host', $registeredHost);
    config()->set('tenancy.landlord.hosts', [$registeredHost]);
    $landlordUrl = 'http://'.$registeredHost.'/landlord/agreements';

    $this->actingAs($admin)->get($landlordUrl)->assertOk()->assertSeeText('Agreements');
    $this->actingAs($admin)->get('http://wrong.theeverbranch.com/landlord/agreements')->assertNotFound();
    $this->actingAs($manager)->get($landlordUrl)->assertForbidden();
});

test('landlord can email a secure agreement to its customer from the agreement screen', function (): void {
    Mail::fake();
    $tenant = agreementTenant('collins-electric');
    $agreement = app(AgreementManagementService::class)->prepareCollinsElectric($tenant, null);
    $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
    $host = app('router')->getRoutes()->getByName('landlord.agreements.send')?->getDomain() ?: 'app.theeverbranch.com';
    config()->set('tenancy.landlord.primary_host', $host);
    config()->set('tenancy.landlord.hosts', [$host]);

    $this->actingAs($admin)->post('http://'.$host.'/landlord/agreements/'.$agreement->id.'/send', [
        'recipient_email' => 'collinselectric91@gmail.com',
        'expires_in_days' => 14,
    ])->assertRedirect();

    expect($agreement->fresh()->status)->toBe('sent')
        ->and($agreement->fresh()->recipient_email)->toBe('collinselectric91@gmail.com')
        ->and($agreement->fresh()->email_sent_at)->not->toBeNull();
    Mail::assertSent(\App\Mail\AgreementProposalMail::class, fn ($mail): bool => $mail->hasTo('collinselectric91@gmail.com'));
});

test('opening a private link only records a view and does not accept or bill', function (): void {
    $sent = sentAgreement(agreementTenant());
    $hash = $sent['agreement']->currentVersion->content_hash;
    $html = $sent['agreement']->currentVersion->rendered_content;
    $this->get($sent['url'])->assertOk()->assertSee($html, false)->assertSeeText('$358.00');
    $this->get($sent['url'])->assertOk();
    expect($sent['agreement']->fresh()->status)->toBe('viewed')
        ->and($sent['agreement']->fresh()->view_count)->toBe(1)
        ->and($sent['agreement']->fresh()->currentVersion->content_hash)->toBe($hash);
    $this->assertDatabaseCount('agreement_acceptances', 0);
    $this->assertDatabaseCount('tenant_billing_orders', 0);
});

test('proposal invitation is branded and never includes the legacy access code', function (): void {
    $sent = sentAgreement(agreementTenant('collins-electric'));
    $mail = new \App\Mail\AgreementProposalMail($sent['agreement'], $sent['url'], $sent['password']);
    $html = $mail->render();
    expect($html)->toContain('brand/everbranch-lockup.png', 'Review your agreement', 'No password needed', $sent['url'])
        ->not->toContain($sent['password'], 'Proposal password:', '🌿');
});

test('stale proposal submissions refresh safely without replaying acceptance or checkout', function (string $action): void {
    app()->bind(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, fn ($app) => new class($app, $app['encrypter']) extends \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken
    {
        protected function runningUnitTests(): bool
        {
            return false;
        }
    });
    $sent = sentAgreement(agreementTenant());
    $this->get($sent['url'])->assertOk();
    $response = $this->post($sent['url'].'/'.$action, array_merge(acceptancePayload(), ['_token' => 'stale-token', 'password' => 'do-not-reflect']));
    $response->assertStatus(303)->assertRedirect('/proposals/'.$sent['token'].'?session_expired=1');
    $this->get($sent['url'].'?session_expired=1')->assertOk()->assertSeeText('Your last submission was not processed.')->assertDontSeeText('do-not-reflect');
    $this->assertDatabaseCount('agreement_acceptances', 0);
    $this->assertDatabaseCount('tenant_billing_orders', 0);
    $this->postJson($sent['url'].'/'.$action, ['_token' => 'stale-token'])->assertStatus(419);
    $this->post('https://app.theeverbranch.com/login', ['_token' => 'stale-token'])->assertStatus(419);
})->with(['unlock', 'accept', 'checkout']);

test('paid agreements show the receipt without another acceptance or payment prompt', function (): void {
    $sent = sentAgreement(agreementTenant('collins-electric'));
    $this->get($sent['url'])->assertOk()->assertHeader('Referrer-Policy', 'no-referrer');
    $this->post($sent['url'].'/accept', acceptancePayload())->assertRedirect();
    $agreement = $sent['agreement']->fresh(['acceptance']);
    $snapshotHash = $agreement->acceptance->snapshot_hash;
    $order = $agreement->billingOrders()->firstOrFail();
    $order->update(['status' => 'paid', 'paid_at' => now()]);
    $order->receipts()->create([
        'tenant_id' => $agreement->tenant_id,
        'provider' => 'stripe',
        'provider_receipt_id' => 'in_paid_proposal',
        'paid_at' => now(),
        'source_event_id' => 'evt_paid_proposal',
        'subtotal_amount_cents' => 35800,
        'status' => 'paid',
        'currency' => 'USD',
        'total_amount_cents' => 35800,
        'hosted_invoice_url' => 'https://invoice.stripe.test/paid',
    ]);
    $this->get($sent['url'])->assertOk()
        ->assertSeeText('Payment confirmed by Stripe.')
        ->assertSee('https://invoice.stripe.test/paid', false)
        ->assertSeeText('Download permanent agreement copy')
        ->assertDontSeeText('Continue to secure payment')
        ->assertDontSee('name="electronic_signature_value"', false);
    $mail = new \App\Mail\AgreementProposalMail($agreement->fresh(), $sent['url']);
    expect($mail->render())->toContain('Your payment is confirmed.', 'View your agreement')->not->toContain('continue to secure payment');
    $receipt = $order->receipts()->firstOrFail();
    $confirmation = new \App\Mail\AgreementPaymentConfirmationMail($agreement->fresh(), $receipt, $sent['url']);
    expect($confirmation->render())->toContain('brand/everbranch-lockup.png', 'Amount paid', '$358.00', 'View your payment receipt', 'View your signed agreement')
        ->not->toContain('Continue to secure payment', 'Proposal password');
    $receipt->status = 'processing';
    expect(fn () => new \App\Mail\AgreementPaymentConfirmationMail($agreement, $receipt, $sent['url']))->toThrow(InvalidArgumentException::class);
    expect($agreement->acceptance->fresh()->snapshot_hash)->toBe($snapshotHash);
    $this->assertDatabaseCount('agreement_acceptances', 1);
    $this->assertDatabaseCount('tenant_billing_orders', 1);
});
