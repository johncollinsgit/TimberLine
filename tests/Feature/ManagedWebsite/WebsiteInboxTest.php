<?php

use App\Mail\WebsiteQuoteReplyMail;
use App\Models\FormSubmission;
use App\Models\MarketingProfile;
use App\Models\MessagingConversation;
use App\Models\Tenant;
use App\Models\TenantAccessProfile;
use App\Models\TenantForm;
use App\Models\TenantModuleEntitlement;
use App\Models\User;
use App\Models\WebsiteCustomer;
use App\Models\WebsiteOrder;
use App\Models\WebsiteOrderNotification;
use App\Services\Billing\SelfServicePurchaseEligibility;
use App\Services\ManagedWebsite\ManagedWebsiteService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->withoutVite();
    Http::preventStrayRequests();
    Mail::fake();
    $this->tenant = Tenant::query()->create(['name' => 'Orchard Supply', 'slug' => 'fictional-orchard']);
    $this->foreign = Tenant::query()->create(['name' => 'Unrelated Company', 'slug' => 'unrelated-company']);
    $this->actor = User::factory()->tenantAdmin()->create(['is_active' => true, 'email_verified_at' => now(), 'approved_at' => now()]);
    $this->actor->tenants()->attach($this->tenant->id, ['role' => 'admin', 'membership_active' => true]);
    TenantModuleEntitlement::query()->create(['tenant_id' => $this->tenant->id, 'module_key' => 'managed_website', 'availability_status' => 'available', 'enabled_status' => 'enabled', 'billing_status' => 'add_on_comped', 'entitlement_source' => 'test', 'price_source' => 'catalog']);
    config()->set(['managed_website.editor_enabled' => true, 'managed_website.editor_tenant_ids' => [$this->tenant->id],
        'managed_website.publishing_enabled' => true, 'managed_website.public_render_enabled' => true,
        'managed_website.order_notifications_enabled' => true, 'managed_website.order_notifications_tenant_ids' => [$this->tenant->id],
        'managed_website.order_notifications_sender_approved' => true, 'managed_website.order_notifications_mailer' => 'native_test',
        'managed_website.order_notifications_from_address' => 'orders@everbranch.example', 'managed_website.order_notifications_from_name' => 'Test updates',
        'mail.mailers.native_test' => ['transport' => 'array'], 'tenancy.domains.canonical.base_domain' => 'theeverbranch.com']);
    $websites = app(ManagedWebsiteService::class);
    $this->site = $websites->createSite($this->tenant, $this->actor);
    $websites->applyTheme($this->site, 'outdoor-elements', $this->actor);
    $websites->publish($this->site->fresh(), $this->actor);
    $this->site->refresh();
    $this->url = fn (string $path) => 'https://app.theeverbranch.com/website'.$path.'?tenant='.$this->tenant->slug;
    $make = function ($tenant, string $source, string $name) {
        $form = TenantForm::create(['tenant_id' => $tenant->id, 'slug' => 'test-'.Str::random(12), 'name' => 'Website question', 'status' => 'active', 'channel' => 'website']);

        return FormSubmission::create(['tenant_id' => $tenant->id, 'tenant_form_id' => $form->id, 'source' => $source, 'source_key' => (string) Str::uuid(),
            'submitted_at' => now(), 'status' => 'submitted', 'submitter_name' => $name, 'submitter_email' => 'buyer@example.test',
            'payload' => ['message' => 'When can I collect my order?']]);
    };
    $this->quote = $make($this->tenant, 'managed_website_quote', 'Quote Buyer');
    $this->question = $make($this->tenant, 'managed_website', 'Contact Buyer');
    $this->other = $make($this->foreign, 'managed_website', 'Foreign Buyer');
    $this->actingAs($this->actor);
});

test('Store direct Inbox requests still require the messaging Branch', function () {
    TenantAccessProfile::query()->updateOrCreate(['tenant_id' => $this->tenant->id],
        ['plan_key' => 'base', 'operating_mode' => 'direct', 'source' => 'test', 'metadata' => ['self_service_registration' => true, 'self_service_offer' => 'store']]);
    $this->mock(SelfServicePurchaseEligibility::class)->shouldReceive('paidForTenant', 'hasVerifiedPurchase')->andReturn(true);
    $url = $this->url;
    $this->get($url('/inbox'))->assertForbidden();
    $this->patch($url('/inbox/form/'.$this->question->id), ['read' => 1])->assertForbidden();
    expect(MessagingConversation::query()->count())->toBe(0);
    Mail::assertNothingSent();
});

test('one quote can be opened without including an email address in the link', function () {
    $url = $this->url;
    $this->get($url('/orders/quotes'))->assertOk()->assertSee('submission='.$this->quote->id)->assertDontSee('q=buyer%40example.test');
    $this->get($url('/inbox').'&kind=quote&submission='.$this->quote->id)->assertOk()->assertSee('Quote Buyer')->assertDontSee('Contact Buyer');
    $this->get($url('/inbox').'&kind=quote&submission='.$this->other->id)->assertOk()->assertDontSee('Quote Buyer')->assertDontSee('Foreign Buyer');
});

test('the shared inbox filters original records and scopes read and assignment state', function () {
    $url = $this->url;
    $order = WebsiteOrder::query()->create(['tenant_id' => $this->tenant->id, 'tenant_site_id' => $this->site->id,
        'number' => 'WEB-INBOX-111', 'lookup_token' => Str::random(56), 'currency' => 'usd', 'source' => 'native',
        'payment_status' => 'paid', 'fulfillment_status' => 'unfulfilled', 'fulfillment_method' => 'ship', 'subtotal_cents' => 1000,
        'shipping_cents' => 200, 'tax_cents' => 99, 'total_cents' => 1299, 'customer_snapshot' => ['email' => 'private-buyer@example.test']]);
    $notice = WebsiteOrderNotification::query()->create(['tenant_id' => $this->tenant->id, 'website_order_id' => $order->id,
        'transition_key' => hash('sha256', 'fixture'), 'kind' => 'confirmed', 'snapshot' => ['order_number' => $order->number,
            'message' => 'Order confirmed', 'order_url' => 'private-order-token'], 'status' => 'accepted']);
    $this->get($url('/inbox'))->assertOk()->assertSee('Quote Buyer')->assertSee('Contact Buyer')->assertSee('WEB-INBOX-111')
        ->assertDontSee('Foreign Buyer')->assertDontSee('private-order-token');
    expect(MessagingConversation::query()->count())->toBe(0);
    $this->get($url('/inbox').'&kind=quote')->assertOk()->assertSee('Quote Buyer')->assertDontSee('Contact Buyer')->assertDontSee('WEB-INBOX-111');
    $this->get($url('/inbox').'&q=WEB-INBOX')->assertOk()->assertSee('WEB-INBOX-111')->assertDontSee('Quote Buyer');
    $this->patch($url('/inbox/form/'.$this->quote->id), ['read' => 1, 'assigned_to' => $this->actor->id])->assertRedirect();
    $this->patch($url('/inbox/order/'.$notice->id), ['read' => 1])->assertRedirect();
    $this->get($url('/inbox').'&view=unread')->assertOk()->assertSee('Contact Buyer')->assertDontSee('Quote Buyer')->assertDontSee('WEB-INBOX-111');
    $this->get($url('/inbox').'&view=mine')->assertOk()->assertSee('Quote Buyer')->assertDontSee('Contact Buyer');
    $this->patchJson($url('/inbox/form/'.$this->other->id), ['read' => 1])->assertNotFound();
    $this->patchJson($url('/inbox/form/'.$this->question->id), ['assigned_to' => 987654321])->assertUnprocessable();
    expect($notice->fresh()->status)->toBe('accepted');
    Mail::assertNothingSent();
    Http::assertNothingSent();
});

test('replies require verified delivery and confirmation and never accept a replacement recipient', function () {
    $url = $this->url;
    $request = ['attempt' => (string) Str::uuid(), 'subject' => 'Your inquiry', 'reply' => 'On Thursday.', 'confirmed' => 1, 'recipient' => 'elsewhere@example.test'];
    $reply = $url('/inbox/'.$this->quote->id.'/reply');
    $this->postJson($url('/inbox/'.$this->other->id.'/reply'), $request)->assertNotFound();
    $this->postJson($reply, array_diff_key($request, ['confirmed' => 1]))->assertUnprocessable();
    config(['managed_website.order_notifications_sender_approved' => false]);
    $this->postJson($reply, $request)->assertStatus(423);
    Mail::assertNothingSent();
    config(['managed_website.order_notifications_sender_approved' => true]);
    $this->post($reply, $request)->assertRedirect()->assertSessionDoesntHaveErrors();
    $this->postJson($reply, $request)->assertUnprocessable();
    Mail::assertSent(WebsiteQuoteReplyMail::class, fn ($mail) => $mail->hasTo('buyer@example.test') && ! $mail->hasTo('elsewhere@example.test'));
    Mail::assertSentCount(1);
    expect($this->quote->fresh()->status)->toBe('responded');
    $this->get($url('/inbox'))->assertOk()->assertSee('On Thursday.');
    $this->get($url('/orders/quotes'))->assertOk()->assertDontSee('Carolina Barrel')->assertSee('On Thursday.');
    Http::assertNothingSent();
});

test('a reviewed customer association resolves history without changing consent or copying source records', function () {
    $url = $this->url;
    $customer = WebsiteCustomer::create(['tenant_id' => $this->tenant->id, 'first_name' => 'Jules', 'email' => 'jules@example.test', 'status' => 'active']);
    $profile = MarketingProfile::create(['tenant_id' => $this->tenant->id, 'first_name' => 'Jules', 'email' => 'profile@example.test']);
    $other = MarketingProfile::create(['tenant_id' => $this->foreign->id, 'first_name' => 'Jules', 'email' => 'other-profile@example.test']);
    $source = $customer->fresh()->getRawOriginal();
    $path = '/customers/'.$customer->id;
    $this->get($url('/customers'))->assertOk()->assertSee('Jules')->assertSee('Last order');
    $this->get($url($path).'&profile_search=Jules')->assertOk()->assertSee('profile@example.test')->assertDontSee('other-profile@example.test');
    $details = ['reason' => 'Verified by the account owner.', 'confirmed' => 1];
    $this->postJson($url($path.'/link'), ['profile_id' => $other->id] + $details)->assertNotFound();
    $this->post($url($path.'/link'), ['profile_id' => $profile->id] + $details)->assertRedirect()->assertSessionDoesntHaveErrors();
    $this->get($url($path))->assertOk()->assertSee('Linked purchase history')->assertSee('Customer #'.$profile->id);
    expect($customer->fresh()->getRawOriginal())->toEqual($source)
        ->and($customer->email)->toBe($source['email']);
    Mail::assertNothingSent();
    Http::assertNothingSent();
});
