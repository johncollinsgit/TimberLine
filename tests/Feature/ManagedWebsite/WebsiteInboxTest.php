<?php

use App\Mail\WebsiteQuoteReplyMail;
use App\Models\FormSubmission;
use App\Models\MarketingProfile;
use App\Models\MarketingProfileLink;
use App\Models\MessagingConversation;
use App\Models\MessagingConversationMessage;
use App\Models\Tenant;
use App\Models\TenantAccessProfile;
use App\Models\TenantForm;
use App\Models\TenantModuleEntitlement;
use App\Models\TenantSite;
use App\Models\TenantSitePage;
use App\Models\User;
use App\Models\WebsiteCustomer;
use App\Models\WebsiteOrder;
use App\Models\WebsiteOrderNotification;
use App\Services\Billing\SelfServicePurchaseEligibility;
use App\Services\ManagedWebsite\ManagedWebsiteService;
use App\Services\ManagedWebsite\WebsiteInbox;
use App\Services\ManagedWebsite\WebsiteInboxReplyAddress;
use App\Services\Marketing\MarketingEmailUnsubscribeService;
use App\Services\Marketing\Messaging\TenantMessagingGateway;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Tests\Support\WebsiteLoopbackMailbox;

beforeEach(function () {
    $this->withoutVite();
    Http::preventStrayRequests();
    $this->nativeMailManager = app('mail.manager');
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

test('an authenticated shopper response reopens its original website inquiry and is safe to replay', function () {
    config(['managed_website.inbox_reply_domain' => 'replies.everbranch.example',
        'managed_website.inbox_reply_tenant_ids' => [$this->tenant->id],
        'managed_website.inbox_reply_oauth_secret' => $secret = 'fake-test-secret-used-only-for-this-fixture']);
    $url = $this->url;
    $path = $url('/inbox/'.$this->question->id.'/reply');
    $replyAddress = app(WebsiteInboxReplyAddress::class)->forSubmission($this->site, $this->question);
    $this->postJson($path, ['attempt' => $id = (string) Str::uuid(), 'subject' => 'Collection time', 'reply' => 'Friday at 2.', 'confirmed' => 1])->assertRedirect();
    Mail::assertSent(WebsiteQuoteReplyMail::class, fn ($mail) => $mail->hasReplyTo($replyAddress));
    $original = $this->question->fresh()->metadata['reply_history'][$id]['message_id'];
    $this->patch($url('/inbox/form/'.$this->question->id), ['assigned_to' => $this->actor->id, 'read' => true])->assertRedirect();
    $endpoint = 'https://app.theeverbranch.com/webhooks/sendgrid/website-inbox';
    $credentials = ['client_id' => 'everbranch-website-replies', 'client_secret' => $secret, 'grant_type' => 'client_credentials'];
    $grant = $this->post($endpoint.'/token', $credentials)->assertOk();
    expect($grant->baseResponse->headers->hasCacheControlDirective('no-store'))->toBeTrue();
    $headers = ['Authorization' => 'Bearer '.$grant->json('access_token')];
    $payload = ['from' => 'Contact Buyer <buyer@example.test>', 'envelope' => json_encode(['to' => [$replyAddress]], JSON_THROW_ON_ERROR),
        'to' => $replyAddress, 'subject' => 'Re: Collection time', 'text' => "See you then.\n<script>untrusted</script>",
        'headers' => "Message-ID: <customer-note@example.test>\r\nIn-Reply-To: <$original>\r\nAuto-Submitted: no\r\n"];
    $this->post($endpoint.'/token', ['client_secret' => 'wrong'] + $credentials)->assertUnauthorized();
    $this->post($endpoint.'?token=ignored-query-token', $payload)->assertUnauthorized();
    $this->post('https://fictional-orchard.theeverbranch.com/webhooks/sendgrid/website-inbox', $payload, $headers)->assertNotFound();
    $this->post($endpoint, ['from' => 'different@example.test'] + $payload, $headers)->assertOk()->assertJsonPath('accepted', false);
    $this->post($endpoint, ['headers' => "Message-ID: <customer-note@example.test>\r\nIn-Reply-To: <some-other-thread@example.test>\r\n"] + $payload, $headers)
        ->assertOk()->assertJsonPath('accepted', false);
    $this->post($endpoint, ['headers' => $payload['headers']."Auto-Submitted: auto-replied\r\n"] + $payload, $headers)
        ->assertOk()->assertJsonPath('accepted', false);
    foreach ([$this->quote->id, $this->other->id] as $unrelated) {
        $differentAddress = substr_replace($replyAddress, (string) $unrelated, 4, strlen((string) $this->question->id));
        $this->post($endpoint, ['envelope' => json_encode(['to' => [$differentAddress]])] + $payload, $headers)->assertOk()->assertJsonPath('accepted', false);
    }
    $this->post($endpoint, ['envelope' => json_encode(['to' => ['elsewhere@example.test']])] + $payload, $headers)->assertOk()->assertJsonPath('accepted', false);
    expect(MessagingConversationMessage::query()->count())->toBe(0);

    $this->post($endpoint, $payload, $headers)->assertOk()->assertJsonPath('accepted', true);
    $this->post($endpoint, $payload, $headers)->assertOk()->assertJsonPath('accepted', true);
    $state = MessagingConversation::query()->where('channel', 'website_inbox')->sole();
    expect($state->source_id)->toBe((string) $this->question->id)
        ->and($state->unread_count)->toBe(1)->and($state->assigned_to)->toBe($this->actor->id)
        ->and($state->messages()->count())->toBe(1)
        ->and(MessagingConversation::query()->where('channel', '!=', 'website_inbox')->exists())->toBeFalse();
    $this->get($url('/inbox').'&view=unread&q=See+you+then')->assertOk()->assertSee('Customer replies')->assertSee('See you then.')
        ->assertDontSee('<script>untrusted</script>', false)->assertDontSee('Quote Buyer');
    $this->patch($url('/inbox/form/'.$this->question->id), ['read' => true])->assertRedirect();
    $this->post($endpoint, $payload, $headers)->assertOk();
    expect($state->fresh()->unread_count)->toBe(0);

    $this->postJson($path, ['attempt' => (string) Str::uuid(), 'subject' => 'Re: Collection time', 'reply' => 'Thanks.', 'confirmed' => 1])->assertRedirect();
    Mail::assertSent(WebsiteQuoteReplyMail::class, fn ($mail) => $mail->reply === 'Thanks.'
        && ($mail->headers()->text['In-Reply-To'] ?? null) === '<customer-note@example.test>');
    $this->travel(6)->minutes();
    $this->post($endpoint, $payload, $headers)->assertUnauthorized();
    $this->travelBack();
    config(['managed_website.inbox_reply_oauth_secret' => str_repeat('r', 32)]);
    $this->post($endpoint, $payload, $headers)->assertUnauthorized();
    Http::assertNothingSent();
});

test('native contact submissions require the host tenant and the actual published contact block', function () {
    $host = 'https://'.$this->site->subdomain.'.theeverbranch.com';
    $foreign = TenantSite::query()->create(['tenant_id' => $this->foreign->id, 'status' => 'published', 'public_enabled' => true, 'subdomain' => 'other-inquiries']);
    $other = TenantSitePage::query()->create(['tenant_id' => $this->foreign->id, 'tenant_site_id' => $foreign->id,
        'slug' => 'contact', 'page_type' => 'contact', 'title' => 'Foreign contact']);
    $this->postJson($host.'/website/forms/'.$other->id, [])->assertNotFound();
    $contact = $this->site->pages()->where('slug', 'contact')->firstOrFail();
    $uri = '/website/forms/'.$contact->id;
    $this->postJson('https://app.theeverbranch.com'.$uri, [])->assertNotFound();
    $this->postJson($host.$uri, [])->assertUnprocessable();
    $contact->publishedVersion->update(['blocks' => [['type' => 'contact_form', 'hidden' => 'true']]]);
    $this->postJson($host.$uri, [])->assertNotFound();
    $contact->publishedVersion->update(['blocks' => [['type' => 'hero', 'heading' => 'No form']]]);
    $this->postJson($host.$uri, [])->assertNotFound();
    $contact->update(['published_version_id' => null]);
    $this->postJson($host.$uri, [])->assertNotFound();
    expect(FormSubmission::query()->count())->toBe(3);
    Mail::assertNothingSent();
    Http::assertNothingSent();
});

test('a pilot inbox reply emits the protected reply address over SMTP', function () {
    config([
        'managed_website.inbox_reply_domain' => 'replies.everbranch.example',
        'managed_website.inbox_reply_tenant_ids' => [$this->tenant->id],
        'managed_website.inbox_reply_oauth_secret' => str_repeat('t', 40),
    ]);
    Mail::swap($this->nativeMailManager);
    $url = ($this->url)('/inbox/'.$this->quote->id.'/reply');
    $replyAddress = app(WebsiteInboxReplyAddress::class)->forSubmission($this->site, $this->quote);
    $attempt = (string) Str::uuid();
    $capture = WebsiteLoopbackMailbox::capture(fn () => $this->postJson($url, [
        'attempt' => $attempt, 'subject' => 'Friday collection', 'reply' => 'Ready at 2pm.', 'confirmed' => 1,
    ])->assertRedirect());
    $original = $this->quote->fresh()->metadata['reply_history'][$attempt]['message_id'];
    expect($capture)->toHaveCount(1)
        ->and($capture[0]['to'])->toBe(['buyer@example.test'])
        ->and($capture[0]['raw'])->toContain($replyAddress)->toContain('<'.$original.'>')
        ->and($capture[0]['raw'])->not->toContain(str_repeat('t', 40));
    Http::assertNothingSent();
});

test('a public contact form reaches the right inbox once and one confirmed direct reply never grants marketing consent', function () {
    // Keep RFC validation but do not query a real DNS server for the fictional email domain.
    Validator::resolver(fn (...$arguments) => new class(...$arguments) extends Illuminate\Validation\Validator
    {
        public function validateEmail($attribute, $value, $parameters)
        {
            return parent::validateEmail($attribute, $value, array_diff($parameters, ['dns']));
        }
    });
    $host = 'https://'.$this->site->subdomain.'.theeverbranch.com';
    $page = $this->site->pages()->where('slug', 'contact')->firstOrFail();
    $uri = $host.'/website/forms/'.$page->id;
    $body = $this->get($host.'/contact')->assertOk()->getContent();
    expect(preg_match('/name="attempt" value="([0-9a-f-]{36})"/', $body, $matches))->toBe(1);
    $lead = ['name' => 'Fictional Lead', 'email' => 'visitor@example.test', 'message' => 'Could I reserve a blue planter?',
        'tenant_id' => $this->foreign->id, 'attempt' => $matches[1]];
    $this->postJson($uri, ['website' => 'bot'] + $lead)->assertUnprocessable();
    $this->from($host.'/contact')->post($uri, $lead)->assertRedirect($host.'/contact')->assertSessionHas('website_form_status');
    $this->post($uri, $lead)->assertRedirect()->assertSessionHas('website_form_status');
    $this->postJson($uri, ['email' => 'other@example.test'] + $lead)->assertUnprocessable();
    $submission = FormSubmission::query()->where('submitter_name', 'Fictional Lead')->sole();
    expect($submission->tenant_id)->toBe($this->tenant->id)
        ->and($submission->normalized_payload)->toMatchArray(['page_id' => $page->id, 'tenant_site_id' => $this->site->id]);
    Mail::assertNothingSent();
    $url = $this->url;
    $this->get($url('/inbox').'&kind=inquiry')->assertOk()->assertSee('Fictional Lead')->assertDontSee('Foreign Buyer');
    $reply = $url('/inbox/'.$submission->id.'/reply');
    $data = ['attempt' => (string) Str::uuid(), 'confirmed' => 1, 'subject' => 'Your planter', 'reply' => 'One is ready.',
        'recipient' => 'other@example.test'];
    $this->post($reply, $data)->assertRedirect()->assertSessionDoesntHaveErrors();
    $this->postJson($reply, $data)->assertUnprocessable();
    Mail::assertSent(WebsiteQuoteReplyMail::class, fn ($mail) => $mail->hasTo('visitor@example.test') && ! $mail->hasTo('other@example.test'));
    Mail::assertSentCount(1);
    expect($submission->fresh()->status)->toBe('responded')->and(MarketingProfile::query()->count())->toBe(0);
    Http::assertNothingSent();
});

test('loopback SMTP captures one direct answer to an inquiry without restoring opted out marketing', function () {
    TenantAccessProfile::updateOrCreate(['tenant_id' => $this->tenant->id], ['plan_key' => 'base', 'operating_mode' => 'direct',
        'source' => 'test', 'metadata' => ['self_service_registration' => true, 'self_service_offer' => 'store']]);
    $this->mock(SelfServicePurchaseEligibility::class)->shouldReceive('paidForTenant', 'hasVerifiedPurchase')->andReturn(true);
    foreach (['customers', 'messaging'] as $key) {
        TenantModuleEntitlement::create(['tenant_id' => $this->tenant->id, 'module_key' => $key, 'availability_status' => 'available',
            'enabled_status' => 'enabled', 'billing_status' => 'included', 'entitlement_source' => 'self_service_purchase', 'price_source' => 'store_offer']);
    }
    Validator::resolver(fn (...$arguments) => new class(...$arguments) extends Illuminate\Validation\Validator
    {
        public function validateEmail($attribute, $value, $parameters)
        {
            return parent::validateEmail($attribute, $value, array_diff($parameters, ['dns']));
        }
    });
    $visitor = 'orchard-visitor@example.test';
    $customer = fn ($tenant) => MarketingProfile::factory()->create(['tenant_id' => $tenant->id, 'email' => $visitor,
        'normalized_email' => $visitor, 'accepts_email_marketing' => true, 'accepts_sms_marketing' => true]);
    $profile = $customer($this->tenant);
    $foreign = $customer($this->foreign);
    $optOut = app(MarketingEmailUnsubscribeService::class);
    $link = $optOut->url($this->tenant->id, $visitor);
    $this->get($link)->assertOk();
    expect($optOut->suppressed($this->tenant->id, $visitor))->toBeFalse();
    $this->post($link, ['confirm' => '1'])->assertOk();
    $this->post($link, ['List-Unsubscribe' => 'One-Click'])->assertOk();
    expect($optOut->suppressed($this->tenant->id, $visitor))->toBeTrue();

    $host = 'https://'.$this->site->subdomain.'.theeverbranch.com';
    $page = $this->site->pages()->where('slug', 'contact')->sole();
    $body = $this->get($host.'/contact')->assertOk()->getContent();
    expect(preg_match('/name="attempt" value="([0-9a-f-]{36})"/', $body, $matches))->toBe(1);
    $question = ['attempt' => $matches[1], 'name' => 'Local customer', 'email' => $visitor, 'message' => 'Can I collect the blue pot on Friday?'];
    foreach ([1, 2] as $request) {
        $this->post($host.'/website/forms/'.$page->id, $question)->assertRedirect()->assertSessionHas('website_form_status');
    }
    $submission = FormSubmission::where('submitter_email', $visitor)->sole();
    $url = ($this->url)('/inbox/'.$submission->id.'/reply');
    $answer = ['attempt' => (string) Str::uuid(), 'subject' => 'Collecting your planter',
        'reply' => "Friday works.\nBring your name & order number.", 'confirmed' => 1, 'recipient' => 'override@example.test'];
    Mail::assertNothingSent();
    Mail::swap($this->nativeMailManager);
    $capture = WebsiteLoopbackMailbox::capture(function () use ($url, $answer, $visitor) {
        $this->post($url, $answer)->assertRedirect()->assertSessionDoesntHaveErrors();
        $this->postJson($url, $answer)->assertUnprocessable();
        $this->postJson($url, ['attempt' => strtoupper($answer['attempt'])] + $answer)->assertUnprocessable();
        foreach (['campaign', 'direct_message'] as $kind) {
            $result = app(TenantMessagingGateway::class)->sendEmail($this->tenant->id, $visitor, 'Promotion', 'Offer', ['campaign_type' => $kind]);
            expect($result['error_code'])->toBe('email_unsubscribed');
        }
    });
    expect($capture)->toHaveCount(1)->and($capture[0]['from'])->toBe('orders@everbranch.example')
        ->and($capture[0]['to'])->toBe([$visitor])
        ->and(quoted_printable_decode($capture[0]['raw']))->toContain('Subject: Collecting your planter')
        ->toContain('Content-Type: text/plain')->toContain('Content-Type: text/html')
        ->toContain('Bring your name & order number.')->toContain('Bring your name &amp; order number.')
        ->not->toContain('List-Unsubscribe:')->not->toContain('override@example.test')
        ->and($profile->fresh()->accepts_email_marketing)->toBeFalse()->and($profile->fresh()->accepts_sms_marketing)->toBeTrue()
        ->and($foreign->fresh()->accepts_email_marketing)->toBeTrue()->and($submission->fresh()->status)->toBe('responded');
    Http::assertNothingSent();
});

test('loopback SMTP lost acknowledgment keeps an inquiry pending and blocks another attempt', function () {
    Mail::swap($this->nativeMailManager);
    $url = ($this->url)('/inbox/'.$this->question->id.'/reply');
    $answer = ['attempt' => (string) Str::uuid(), 'subject' => 'Thursday pickup', 'reply' => 'We close at 4.', 'confirmed' => 1];
    $capture = WebsiteLoopbackMailbox::capture(function () use ($url, $answer) {
        $this->postJson($url, $answer)->assertUnprocessable()->assertJsonValidationErrors('reply');
        $this->postJson($url, ['attempt' => (string) Str::uuid()] + $answer)->assertUnprocessable();
    }, dropAcknowledgment: true);
    expect($capture)->toHaveCount(1)->and($capture[0]['to'])->toBe(['buyer@example.test'])
        ->and($this->question->fresh()->status)->toBe('submitted')
        ->and(data_get($this->question->fresh()->metadata, 'reply_pending.attempt'))->toBe($answer['attempt'])
        ->and($capture[0]['raw'])->toContain('<'.data_get($this->question->fresh()->metadata, 'reply_pending.message_id').'>');
    Http::assertNothingSent();
});

test('loopback SMTP accepts a reply once after a local rendering failure without leaving it stuck pending', function () {
    Mail::swap($this->nativeMailManager);
    $broken = true;
    view()->composer('emails.website-quote-reply-text', function () use (&$broken) {
        if ($broken) {
            throw new RuntimeException('Fictional missing plain text reply template');
        }
    });
    $url = ($this->url)('/inbox/'.$this->quote->id.'/reply');
    $answer = ['attempt' => (string) Str::uuid(), 'subject' => 'Collection time', 'reply' => 'Friday at 2.', 'confirmed' => 1];
    $capture = WebsiteLoopbackMailbox::capture(function () use ($url, $answer, &$broken) {
        $this->postJson($url, $answer)->assertUnprocessable()->assertJsonValidationErrors('reply');
        expect(data_get($this->quote->fresh()->metadata, 'reply_pending'))->toBeNull();
        $broken = false;
        $this->post($url, $answer)->assertRedirect()->assertSessionDoesntHaveErrors();
        $this->postJson($url, $answer)->assertUnprocessable();
    });
    expect($capture)->toHaveCount(1)->and($capture[0]['raw'])
        ->toContain('<'.data_get($this->quote->fresh()->metadata, 'quote_response.message_id').'>');
    Http::assertNothingSent();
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

test('an inbox item returns to Unassigned when its assignee loses access to that item', function () {
    $url = $this->url;
    $staff = User::factory()->create(['is_active' => true]);
    $staff->tenants()->attach($this->tenant->id, ['role' => 'manager', 'membership_active' => true]);
    $staff->tenants()->attach($this->foreign->id, ['role' => 'manager', 'membership_active' => true]);
    $order = WebsiteOrder::create(['tenant_id' => $this->tenant->id, 'tenant_site_id' => $this->site->id,
        'number' => 'WEB-STAFF-333', 'lookup_token' => Str::random(56), 'currency' => 'usd', 'source' => 'native',
        'payment_status' => 'paid', 'fulfillment_method' => 'ship', 'fulfillment_status' => 'unfulfilled',
        'subtotal_cents' => 1000, 'total_cents' => 1000, 'customer_snapshot' => ['email' => 'private-buyer@example.test']]);
    $notice = WebsiteOrderNotification::create(['tenant_id' => $this->tenant->id, 'website_order_id' => $order->id,
        'transition_key' => hash('sha256', 'assignment'), 'kind' => 'confirmed', 'status' => 'accepted',
        'snapshot' => ['order_number' => $order->number, 'message' => 'Order confirmed']]);
    $orderUrl = $url('/inbox/order/'.$notice->id);
    $unassigned = $url('/inbox').'&view=unassigned';
    $this->patch($orderUrl, ['assigned_to' => $staff->id, 'read' => 1])->assertSessionHasNoErrors()->assertRedirect();
    $this->patch($url('/inbox/form/'.$this->question->id), ['assigned_to' => $staff->id])->assertSessionHasNoErrors()->assertRedirect();
    $this->get($unassigned)->assertOk()->assertDontSee('WEB-STAFF-333')->assertDontSee('Contact Buyer');
    $staff->tenants()->updateExistingPivot($this->tenant->id, ['role' => 'marketing_manager']);
    $this->get($unassigned)->assertOk()->assertSee('WEB-STAFF-333')->assertDontSee('Contact Buyer');
    $this->patchJson($orderUrl, ['assigned_to' => $staff->id])->assertUnprocessable();
    $staff->tenants()->updateExistingPivot($this->tenant->id, ['membership_active' => false]);
    $this->get($unassigned)->assertOk()->assertSee('WEB-STAFF-333')->assertSee('Contact Buyer');
    $this->get($url('/inbox').'&view=unread')->assertOk()->assertDontSee('WEB-STAFF-333');
    $this->patch($orderUrl, ['assigned_to' => $this->actor->id])->assertSessionHasNoErrors()->assertRedirect();
    $this->get($url('/inbox').'&view=mine')->assertOk()->assertSee('WEB-STAFF-333');
    Mail::assertNothingSent();
});

test('customer inbox finds older explicitly linked order notices and rejects conflicting associations', function () {
    $tenantId = $this->tenant->id;
    $profile = MarketingProfile::create(['tenant_id' => $tenantId, 'email' => 'shopper@example.test']);
    $alias = MarketingProfile::create(['tenant_id' => $tenantId, 'merged_into_profile_id' => $profile->id]);
    $other = MarketingProfile::create(['tenant_id' => $tenantId]);
    $shopper = WebsiteCustomer::create(['tenant_id' => $tenantId, 'email' => 'shopper@example.test']);
    $link = fn ($owner, $type, $id) => MarketingProfileLink::create([
        'tenant_id' => $tenantId, 'marketing_profile_id' => $owner->id, 'source_type' => $type, 'source_id' => (string) $id,
    ]);
    $link($alias, 'website_customer', $shopper->id);
    $base = ['tenant_id' => $tenantId, 'tenant_site_id' => $this->site->id, 'website_customer_id' => $shopper->id,
        'source' => 'native', 'currency' => 'usd', 'payment_status' => 'paid', 'paid_at' => now()->subYear(), 'total_cents' => 1200];
    $notice = function ($number, array $changes = []) use ($tenantId, $base) {
        $order = WebsiteOrder::create($changes + $base + ['number' => $number, 'lookup_token' => Str::random(56)]);
        WebsiteOrderNotification::create(['tenant_id' => $tenantId, 'website_order_id' => $order->id,
            'transition_key' => hash('sha256', $number), 'kind' => 'confirmed',
            'snapshot' => ['order_number' => $number], 'status' => 'accepted']);

        return $order;
    };
    $old = $notice('EARLY-ORDER');
    $direct = $notice('DIRECT-ORDER', ['website_customer_id' => null]);
    $link($profile, 'website_order', $direct->id);
    $conflict = $notice('CONFLICT');
    $link($other, 'website_order', $conflict->id);
    $otherShopper = WebsiteCustomer::create(['tenant_id' => $tenantId, 'email' => 'other-shopper@example.test']);
    $link($other, 'website_customer', $otherShopper->id);
    $disputed = $notice('DISPUTED', ['website_customer_id' => $otherShopper->id]);
    $link($profile, 'website_order', $disputed->id);
    $notice('SAME-EMAIL', ['website_customer_id' => null, 'customer_snapshot' => ['email' => $profile->email]]);
    $notice('PRACTICE', ['source' => 'pos_simulation']);
    foreach (range(1, 55) as $index) {
        $notice('LATER-'.$index, ['paid_at' => now()]);
    }

    $inbox = app(WebsiteInbox::class);
    $items = fn ($search) => $inbox->items($this->site, $this->actor, ['kind' => 'order', 'q' => $search], $profile);
    expect($items('')->total())->toBe(57)
        ->and($items('EARLY-ORDER')->sole()->record->website_order_id)->toEqual($old->id)
        ->and($items('DIRECT-ORDER')->sole()->record->website_order_id)->toEqual($direct->id)
        ->and($items('CONFLICT')->total())->toBe(0)
        ->and($items('SAME-EMAIL')->total())->toBe(0)
        ->and($items('DISPUTED')->total())->toBe(0)
        ->and($items('PRACTICE')->total())->toBe(0);
    $this->actor->tenants()->updateExistingPivot($tenantId, ['role' => 'marketing_manager']);
    expect($items('')->total())->toBe(0);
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

test('a failed confirmation keeps the draft on its own inquiry and sent answers are searchable', function () {
    $url = $this->url;
    $this->question->update(['submitter_email' => 'other-inquiry@example.test']);
    $post = $url('/inbox/'.$this->quote->id.'/reply');
    $draft = ['attempt' => (string) Str::uuid(), 'subject' => 'Shipping', 'reply' => 'Your blue vase will ship on Tuesday.'];
    $this->from($url('/inbox'))->post($post, $draft)->assertSessionHasErrors('confirmed');
    $page = $this->get($url('/inbox'))->assertOk()->assertSeeText($draft['reply']);
    expect(substr_count($page->getContent(), $draft['reply']))->toBe(1);
    Mail::assertNothingSent();
    $this->post($post, $draft + ['confirmed' => 1])->assertRedirect()->assertSessionHasNoErrors();
    $this->get($url('/inbox').'&q=blue%20vase')->assertOk()->assertSeeText('Quote Buyer')->assertSeeText($draft['reply'])->assertDontSeeText('Contact Buyer');
    Mail::assertSent(WebsiteQuoteReplyMail::class, 1);
});

test('an owner can reconcile a lost acknowledgment from evidence without a duplicate or an editable copy of the sent reply', function () {
    Mail::swap($this->nativeMailManager);
    $post = ($this->url)('/inbox/'.$this->quote->id.'/reply');
    $review = ($this->url)('/inbox/'.$this->quote->id.'/reply/review');
    $answer = ['attempt' => (string) Str::uuid(), 'subject' => 'Thursday pickup', 'reply' => 'The maple planter is ready.', 'confirmed' => 1];
    $capture = WebsiteLoopbackMailbox::capture(function () use ($post, $answer) {
        $this->postJson($post, $answer)->assertUnprocessable();
    }, dropAcknowledgment: true);
    $pending = $this->quote->fresh()->metadata['reply_pending'];
    expect($capture)->toHaveCount(1)->and($capture[0]['raw'])->toContain($pending['message_id']);
    $proof = ['attempt' => $answer['attempt'], 'outcome' => 'accepted', 'evidence' => 'Provider case 482 confirmed acceptance', 'confirmed' => 1];
    Mail::fake();
    $this->postJson($review, $proof)->assertStatus(409);
    $this->travel(6)->minutes();
    $this->get(($this->url)('/inbox'))->assertOk()->assertSeeText('Review delivery')->assertSeeText($pending['message_id']);
    $this->postJson($review, ['attempt' => (string) Str::uuid()] + $proof)->assertStatus(409);
    $this->postJson($review, ['confirmed' => 0] + $proof)->assertUnprocessable();
    $this->postJson($review, ['evidence' => ''] + $proof)->assertUnprocessable();
    $this->postJson(($this->url)('/inbox/'.$this->other->id.'/reply/review'), $proof)->assertNotFound();
    $this->actor->tenants()->updateExistingPivot($this->tenant->id, ['role' => 'marketing_manager']);
    $this->postJson($review, $proof)->assertForbidden();
    $this->actor->tenants()->updateExistingPivot($this->tenant->id, ['role' => 'admin']);
    $this->post($review, $proof + ['reply' => 'Changed', 'subject' => 'Altered'])->assertRedirect()->assertSessionDoesntHaveErrors();
    $this->postJson($review, $proof)->assertStatus(409);
    $this->postJson($post, $answer)->assertUnprocessable();
    $meta = $this->quote->fresh()->metadata;
    expect($meta)->not->toHaveKey('reply_pending')
        ->and($meta['quote_response']['reply'])->toBe($answer['reply'])
        ->and($meta['quote_response']['message_id'])->toBe($pending['message_id'])
        ->and($meta['reply_history'])->toHaveCount(1)
        ->and($meta['reply_reviews'][$answer['attempt']]['reviewed_by'])->toBe($this->actor->id);
    $this->get(($this->url)('/inbox').'&q=maple')->assertOk()->assertSeeText($answer['reply']);
    Mail::assertNothingSent();
    Http::assertNothingSent();
});

test('confirmed nonacceptance releases the inbox for one deliberate new reply and never replays the previous submission', function () {
    $post = ($this->url)('/inbox/'.$this->question->id.'/reply');
    $review = ($this->url)('/inbox/'.$this->question->id.'/reply/review');
    $attempt = (string) Str::uuid();
    $this->question->update(['metadata' => ['reply_pending' => ['attempt' => $attempt, 'user' => $this->actor->id,
        'started' => now()->subHour()->toIso8601String(), 'message_id' => 'old-reply@example.test']]]);
    $answer = ['attempt' => strtoupper($attempt), 'subject' => 'Pickup time', 'reply' => 'See you at four.', 'confirmed' => 1];
    $proof = ['attempt' => $attempt, 'outcome' => 'confirmed_not_accepted', 'evidence' => 'Rejected in provider log #244', 'confirmed' => 1];
    $this->post($review, $proof)->assertRedirect()->assertSessionDoesntHaveErrors();
    expect($this->question->fresh()->status)->toBe('submitted');
    $this->postJson($post, $answer)->assertUnprocessable();
    Mail::assertNothingSent();
    $retry = ['attempt' => (string) Str::uuid()] + $answer;
    $this->post($post, $retry)->assertRedirect()->assertSessionDoesntHaveErrors();
    $this->postJson($post, $retry)->assertUnprocessable();
    Mail::assertSent(WebsiteQuoteReplyMail::class, 1);
    Http::assertNothingSent();
});

test('linking a quote preserves a delivery review saved after the initial match', function () {
    $this->quote->update(['submitter_phone' => '555-0100']);
    $customer = WebsiteCustomer::create(['tenant_id' => $this->tenant->id, 'email' => 'buyer@example.test', 'phone' => '5550100']);
    $saved = false;
    $id = $this->quote->id;
    FormSubmission::retrieved(function (FormSubmission $submission) use ($id, &$saved): void {
        if (! $saved && $submission->id === $id) {
            $saved = true;
            FormSubmission::query()->whereKey($id)->update(['metadata' => json_encode(['reply_reviews' => ['test' => ['outcome' => 'accepted']]])]);
        }
    });
    app(\App\Services\ManagedWebsite\WebsiteQuoteAttributionService::class)->link($customer);
    $meta = $this->quote->fresh()->metadata;
    expect($saved)->toBeTrue()
        ->and($meta['quote_attribution']['website_customer_id'])->toBe($customer->id)
        ->and($meta['reply_reviews']['test']['outcome'])->toBe('accepted');
});
