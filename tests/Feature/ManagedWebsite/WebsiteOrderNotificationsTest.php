<?php

use App\Jobs\SendWebsiteOrderNotification;
use App\Mail\WebsiteOrderUpdateMail;
use App\Models\Tenant;
use App\Models\TenantAccessProfile;
use App\Models\TenantModuleEntitlement;
use App\Models\TenantModuleState;
use App\Models\User;
use App\Models\WebsiteFulfillment;
use App\Models\WebsiteOrder;
use App\Models\WebsiteOrderLine;
use App\Models\WebsiteOrderNotification;
use App\Models\WebsiteShipment;
use App\Services\ManagedWebsite\ManagedWebsiteService;
use App\Services\ManagedWebsite\WebsiteOrderNotificationService;
use App\Services\ManagedWebsite\WebsiteOrderNotificationTransport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Support\SelfServiceWebsitePurchaseFixture;
use Tests\Support\WebsiteLoopbackMailbox;

beforeEach(function (): void {
    $this->withoutVite();
    $this->nativeMailManager = app('mail.manager');
    Mail::fake();
    Queue::fake();
    Http::preventStrayRequests();
    $this->tenant = Tenant::query()->create(['name' => 'Native order updates', 'slug' => 'order-updates']);
    $this->actor = User::factory()->tenantAdmin()->create(['is_active' => true, 'email_verified_at' => now(), 'approved_at' => now()]);
    $this->actor->tenants()->attach($this->tenant->id, ['role' => 'admin', 'membership_active' => true]);
    TenantModuleEntitlement::query()->create(['tenant_id' => $this->tenant->id, 'module_key' => 'managed_website', 'availability_status' => 'available', 'enabled_status' => 'enabled', 'billing_status' => 'add_on_comped', 'entitlement_source' => 'test', 'price_source' => 'catalog']);
    config()->set(['managed_website.editor_enabled' => true, 'managed_website.editor_tenant_ids' => [$this->tenant->id],
        'managed_website.publishing_enabled' => true, 'managed_website.public_render_enabled' => true,
        'managed_website.order_notifications_enabled' => true, 'managed_website.order_notifications_tenant_ids' => [$this->tenant->id],
        'managed_website.order_notifications_sender_approved' => true, 'managed_website.order_notifications_mailer' => 'native_test',
        'managed_website.order_notifications_from_address' => 'orders@everbranch.example', 'managed_website.order_notifications_from_name' => 'Everbranch order updates',
        'mail.mailers.native_test' => ['transport' => 'array'], 'tenancy.domains.canonical.base_domain' => 'theeverbranch.com']);
    $websites = app(ManagedWebsiteService::class);
    $this->site = $websites->createSite($this->tenant, $this->actor);
    $websites->applyTheme($this->site, 'outdoor-elements', $this->actor);
    $websites->publish($this->site->fresh(), $this->actor);
    $this->site->refresh();
    $this->order = WebsiteOrder::query()->create(['tenant_id' => $this->tenant->id, 'tenant_site_id' => $this->site->id,
        'number' => 'WEB-NOTIFICATION', 'lookup_token' => Str::random(56), 'currency' => 'usd', 'source' => 'native',
        'payment_status' => 'paid', 'fulfillment_status' => 'unfulfilled', 'fulfillment_method' => 'ship', 'subtotal_cents' => 1000,
        'shipping_cents' => 200, 'tax_cents' => 99, 'total_cents' => 1299, 'customer_snapshot' => ['name' => 'Private Buyer', 'email' => 'private-buyer@example.test']]);
    WebsiteOrderLine::query()->create(['tenant_id' => $this->tenant->id, 'website_order_id' => $this->order->id,
        'title' => 'Native kit', 'product_type' => 'physical', 'quantity' => 2, 'unit_price_cents' => 500, 'line_total_cents' => 1000, 'snapshot' => []]);
    $this->notifications = app(WebsiteOrderNotificationService::class);
    $this->record = fn (string $key = 'paid', string $kind = 'confirmed', ?WebsiteShipment $shipment = null) => DB::transaction(fn () => $this->notifications->record($this->order, $key, $kind, $shipment));
    $this->shipment = function (): WebsiteShipment {
        $fulfillment = WebsiteFulfillment::query()->create(['tenant_id' => $this->tenant->id, 'website_order_id' => $this->order->id, 'method' => 'ship', 'status' => 'fulfilled']);

        return WebsiteShipment::query()->create(['tenant_id' => $this->tenant->id, 'website_order_id' => $this->order->id,
            'website_fulfillment_id' => $fulfillment->id, 'provider' => 'easypost', 'provider_shipment_id' => 'shp_'.Str::random(10),
            'carrier' => 'USPS', 'tracking_number' => '9400000000000000000000', 'status' => 'label_purchased']);
    };
});

test('accepted transitions have one encrypted frozen notification and one acceptance', function (): void {
    ($this->record)();
    ($this->record)();
    $notification = WebsiteOrderNotification::query()->sole();
    expect($notification->status)->toBeIn(['pending', 'queued'])->and($notification->snapshot['order_url'])->toStartWith('https://order-updates.theeverbranch.com/orders/track?');
    $raw = DB::table('website_order_notifications')->sole();
    expect($raw->snapshot)->not->toContain('private-buyer')->not->toContain($this->order->lookup_token)->not->toContain('Native kit');
    $this->order->update(['customer_snapshot' => ['email' => 'changed@example.test'], 'total_cents' => 999999]);
    $this->notifications->deliver($notification->id);
    $this->notifications->deliver($notification->id);
    expect($notification->fresh()->status)->toBe('accepted')->and($notification->fresh()->attempts)->toBe(1);
    Mail::assertSent(WebsiteOrderUpdateMail::class, fn ($mail) => $mail->hasTo('private-buyer@example.test') && $mail->update['total_cents'] === 1299 && $mail->envelope()->from->address === 'orders@everbranch.example');
    Mail::assertSentCount(1);
});

test('signed SendGrid outcomes belong to the exact native receipt attempt and never resend it', function (): void {
    $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
    config([
        'marketing.messaging.responses.verify_sendgrid_event_signature' => true,
        'marketing.messaging.responses.sendgrid_event_public_key' => openssl_pkey_get_details($key)['key'],
        'website_order_delivery.sendgrid_tenant_ids' => [$this->tenant->id],
        'mail.mailers.native_test' => ['transport' => 'smtp', 'host' => 'smtp.sendgrid.net', 'port' => 587],
    ]);
    ($this->record)();
    $notice = WebsiteOrderNotification::query()->sole();
    $this->notifications->deliver($notice->id);
    $notice->refresh();
    expect($notice->status)->toBe('accepted')->and($notice->snapshot['sendgrid_evidence'] ?? null)->toBeNull();
    $argument = \App\Services\ManagedWebsite\WebsiteOrderDeliveryEvidence::ARGUMENT;
    $eventReference = null;
    Mail::assertSent(WebsiteOrderUpdateMail::class, function ($mail) use ($argument, &$eventReference) {
        $headers = json_decode($mail->headers()->text['X-SMTPAPI'], true);
        $eventReference = $headers['unique_args'][$argument];

        return is_string($eventReference) && $headers['filters']['clicktrack']['settings']['enable'] === 0
            && ! str_contains($eventReference, $mail->update['recipient']);
    });
    $when = now()->timestamp;
    $event = [$argument => $eventReference, 'event' => 'delivered', 'email' => 'private-buyer@example.test', 'timestamp' => $when + 1];
    $endpoint = route('marketing.webhooks.sendgrid-events');
    $post = function (array $event) use ($key, $endpoint, $when) {
        $body = json_encode([$event], JSON_THROW_ON_ERROR);
        openssl_sign($when.$body, $signature, $key, OPENSSL_ALGO_SHA256);

        return $this->call('POST', $endpoint, [], [], [], ['CONTENT_TYPE' => 'application/json',
            'HTTP_X_TWILIO_EMAIL_EVENT_WEBHOOK_SIGNATURE' => base64_encode($signature),
            'HTTP_X_TWILIO_EMAIL_EVENT_WEBHOOK_TIMESTAMP' => (string) $when], $body);
    };
    $this->postJson($endpoint, [$event])->assertForbidden();
    $post(array_replace($event, ['email' => 'another@example.test']))->assertOk();
    $post(array_replace($event, [$argument => \Illuminate\Support\Facades\Crypt::encryptString($notice->id.':'.Str::uuid())]))->assertOk();
    expect($notice->fresh()->snapshot['sendgrid_evidence'] ?? null)->toBeNull();
    $post($event)->assertOk()->assertJsonPath('matched', 0);
    $post($event)->assertOk();
    $post(array_replace($event, ['event' => 'bounce', 'timestamp' => $when]))->assertOk();
    expect($notice->fresh()->snapshot['sendgrid_evidence'])->toBe(['type' => 'delivered', 'at' => $when + 1]);
    $post(array_replace($event, ['event' => 'bounce', 'timestamp' => $when + 2]))->assertOk();
    expect($notice->fresh()->snapshot['sendgrid_evidence'])->toBe(['type' => 'bounce', 'at' => $when + 2])
        ->and($notice->fresh()->status)->toBe('accepted')
        ->and($notice->fresh()->attempts)->toBe(1);
    $this->notifications->deliver($notice->id);
    Mail::assertSentCount(1);
    Http::assertNothingSent();
});

test('a late signed SendGrid event stops a reviewed retry before its first transport call', function (): void {
    $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
    config([
        'marketing.messaging.responses.verify_sendgrid_event_signature' => true,
        'marketing.messaging.responses.sendgrid_event_public_key' => openssl_pkey_get_details($key)['key'],
        'website_order_delivery.sendgrid_tenant_ids' => [$this->tenant->id],
        'mail.mailers.native_test' => ['transport' => 'smtp', 'host' => 'smtp.sendgrid.net', 'port' => 587],
    ]);
    $reference = null;
    $argument = \App\Services\ManagedWebsite\WebsiteOrderDeliveryEvidence::ARGUMENT;
    $transport = Mockery::mock(WebsiteOrderNotificationTransport::class)->makePartial();
    $transport->shouldReceive('send')->once()->andReturnUsing(function ($notice, $mail) use (&$reference, $argument) {
        $reference = json_decode($mail->headers()->text['X-SMTPAPI'], true)['unique_args'][$argument];

        throw new RuntimeException('Connection ended without the SMTP acceptance response.');
    });
    app()->instance(WebsiteOrderNotificationTransport::class, $transport);
    ($this->record)();
    $row = WebsiteOrderNotification::query()->sole();
    $this->notifications->deliver($row->id);
    expect($row->fresh()->status)->toBe('unknown');
    $this->notifications->resolveUnknown($this->order, $row->id, $this->actor, 'confirmed_not_accepted', 'The provider review found no acceptance at the time.');
    $this->notifications->retryBlocked($this->order, $row->id, $this->actor, 'Retry approved after reviewing the original send.');
    expect($row->fresh()->status)->toBeIn(['pending', 'queued']);

    $timestamp = now()->timestamp;
    $body = json_encode([[
        $argument => $reference, 'event' => 'delivered', 'email' => 'private-buyer@example.test', 'timestamp' => $timestamp,
    ]], JSON_THROW_ON_ERROR);
    openssl_sign($timestamp.$body, $signature, $key, OPENSSL_ALGO_SHA256);
    $this->call('POST', route('marketing.webhooks.sendgrid-events'), [], [], [], ['CONTENT_TYPE' => 'application/json',
        'HTTP_X_TWILIO_EMAIL_EVENT_WEBHOOK_SIGNATURE' => base64_encode($signature),
        'HTTP_X_TWILIO_EMAIL_EVENT_WEBHOOK_TIMESTAMP' => (string) $timestamp], $body)->assertOk();

    $this->notifications->deliver($row->id);
    expect($row->fresh()->status)->toBe('unknown')
        ->and($row->fresh()->failure_code)->toBe('sendgrid_delivery_reported')
        ->and($row->fresh()->snapshot['sendgrid_evidence'])->toBe(['type' => 'delivered', 'at' => $timestamp]);
    Http::assertNothingSent();
});

test('loopback SMTP captures one discounted receipt and both pickup updates for their original recipient', function () {
    Mail::swap($this->nativeMailManager);
    $this->order->update(['fulfillment_method' => 'pickup', 'discount_cents' => 250, 'total_cents' => 1049]);
    $this->order->lines()->sole()->update(['title' => "Planter & John's stand"]);
    $capture = WebsiteLoopbackMailbox::capture(function () {
        ($this->record)();
        ($this->record)();
        $deliver = function (string $kind) {
            $row = WebsiteOrderNotification::where('kind', $kind)->sole();
            $this->notifications->deliver($row->id);
            $this->notifications->deliver($row->id);
            expect($row->fresh()->status)->toBe('accepted')->and($row->fresh()->attempts)->toBe(1);
        };
        $deliver('confirmed');
        $commerce = app(\App\Services\ManagedWebsite\WebsiteCommerceService::class);
        $commerce->fulfill($this->order, $this->actor, prepareOnly: true);
        $deliver('ready_for_pickup');
        $commerce->fulfill($this->order, $this->actor);
        $deliver('picked_up');
    });
    expect($capture)->toHaveCount(3);
    $ids = [];
    foreach ($capture as $index => $mail) {
        $mime = quoted_printable_decode($mail['raw']);
        $link = WebsiteOrderNotification::orderBy('id')->get()[$index]->snapshot['order_url'];
        expect($mail['from'])->toBe('orders@everbranch.example')->and($mail['to'])->toBe(['private-buyer@example.test'])
            ->and($mime)->toContain('Content-Type: text/plain')->toContain('Content-Type: text/html')
            ->toContain('X-Everbranch-Logical-Message-ID:')->toContain('X-SMTPAPI:')
            ->toContain($link)->toContain('href="'.e($link).'"')->not->toContain('List-Unsubscribe:')
            ->and(preg_match('/^Message-ID:\s*<([^>]+)>/mi', $mime, $matches))->toBe(1);
        $ids[] = $matches[1];
    }
    expect(array_unique($ids))->toHaveCount(3)
        ->and(quoted_printable_decode($capture[0]['raw']))->toContain("2 x Planter & John's stand: $10.00")
        ->toContain('Discount: −$2.50')->toContain('Shipping: $2.00')->toContain('Tax: $0.99')->toContain('Total paid: $10.49 USD')
        ->and(quoted_printable_decode($capture[1]['raw']))->toContain('Your order is ready for pickup.')
        ->and(quoted_printable_decode($capture[2]['raw']))->toContain('The store marked your order as picked up.');
    Http::assertNothingSent();
});

test('loopback SMTP excludes a premature shipment notice and an outdated carrier exception', function () {
    Mail::swap($this->nativeMailManager);
    $shipment = ($this->shipment)();
    $capture = WebsiteLoopbackMailbox::capture(function () use ($shipment) {
        ($this->record)('premature', 'shipped', $shipment);
        $this->notifications->deliver(WebsiteOrderNotification::sole()->id);
        ($this->record)('packed', 'preparing', $shipment);
        $this->notifications->deliver(WebsiteOrderNotification::latest('id')->first()->id);
        $shipment->update(['status' => 'in_transit', 'parcel' => ['_native' => ['carrier_accepted_at' => now()->toIso8601String()]]]);
        ($this->record)('accepted', 'shipped', $shipment);
        $this->notifications->deliver(WebsiteOrderNotification::latest('id')->first()->id);
        foreach ([1, 2] as $episode) {
            $shipment->update(['status' => 'failure', 'parcel' => ['_native' => ['exception_active' => true, 'exception_episode' => $episode]]]);
            ($this->record)('exception-'.$episode, 'exception', $shipment);
        }
        foreach (WebsiteOrderNotification::where('kind', 'exception')->orderBy('id')->get() as $notice) {
            $this->notifications->deliver($notice->id);
        }
        $shipment->update(['status' => 'delivered', 'parcel' => ['_native' => ['exception_active' => false]]]);
        ($this->record)('delivered', 'delivered', $shipment);
        $this->notifications->deliver(WebsiteOrderNotification::latest('id')->first()->id);
    });
    expect($capture)->toHaveCount(4)
        ->and(WebsiteOrderNotification::where('status', 'superseded')->count())->toBe(2);
    foreach (['not yet been handed', 'handed to the carrier', 'Your delivery needs attention', 'Your package was delivered'] as $index => $text) {
        expect($capture[$index]['to'])->toBe(['private-buyer@example.test'])
            ->and(quoted_printable_decode($capture[$index]['raw']))->toContain($text)->toContain('USPS tracking: '.$shipment->tracking_number);
    }
    Http::assertNothingSent();
});

test('loopback SMTP receives one receipt after the worker retries a local text rendering failure', function () {
    Mail::swap($this->nativeMailManager);
    $broken = true;
    view()->composer('emails.website-order-update-text', function () use (&$broken) {
        if ($broken) {
            throw new RuntimeException('Fictional missing text receipt');
        }
    });
    $capture = WebsiteLoopbackMailbox::capture(function () use (&$broken) {
        ($this->record)();
        $row = WebsiteOrderNotification::sole();
        $this->notifications->deliver($row->id);
        expect($row->refresh()->status)->toBe('retry')->and($row->failure_code)->toBe('local_preparation_failed')
            ->and($this->notifications->scan()['enqueued'])->toBe(0);
        $broken = false;
        $this->travel(3)->minutes();
        expect($this->notifications->scan()['enqueued'])->toBe(1);
        $this->notifications->deliver($row->id);
        $this->notifications->deliver($row->id);
        expect($row->refresh()->status)->toBe('accepted')->and($row->attempts)->toBe(2);
    });
    expect($capture)->toHaveCount(1)->and($capture[0]['to'])->toBe(['private-buyer@example.test']);
    Http::assertNothingSent();
});

test('loopback SMTP ambiguity preserves one captured receipt through operator resolution', function () {
    Mail::swap($this->nativeMailManager);
    $capture = WebsiteLoopbackMailbox::capture(function () {
        ($this->record)();
        $row = WebsiteOrderNotification::sole();
        $this->notifications->deliver($row->id);
        expect($row->fresh()->status)->toBe('unknown')->and($row->fresh()->attempts)->toBe(1)
            ->and($this->notifications->scan()['enqueued'])->toBe(0);
        $this->notifications->deliver($row->id);
        $this->notifications->resolveUnknown($this->order, $row->id, $this->actor, 'accepted', 'Local fixture captured the completed DATA command.');
        $this->notifications->deliver($row->id);
        expect($row->fresh()->status)->toBe('accepted')->and($row->fresh()->attempts)->toBe(1);
    }, dropAcknowledgment: true);
    expect($capture)->toHaveCount(1)->and($capture[0]['to'])->toBe(['private-buyer@example.test']);
    Http::assertNothingSent();
});

test('private order links and direct replies cannot be rerouted by a global destination override', function (string $setting) {
    ($this->record)();
    config([$setting => ['address' => 'elsewhere@example.test', 'name' => 'Override']]);
    expect($this->notifications->readiness($this->tenant)['ready'])->toBeFalse()
        ->and(app(\App\Services\ManagedWebsite\WebsiteInbox::class)->ready($this->site))->toBeFalse();
    $row = WebsiteOrderNotification::sole();
    $this->notifications->deliver($row->id);
    expect($row->fresh()->status)->toBe('blocked')->and($row->fresh()->attempts)->toBe(0);
    Mail::assertNothingSent();
})->with(['mail.to', 'mail.mailers.native_test.to']);

test('each recorded shipment transition remains distinct and label preparation never claims handoff', function (): void {
    $shipment = ($this->shipment)();
    foreach (['preparing', 'shipped', 'delivered', 'exception', 'label_updated'] as $kind) {
        ($this->record)('shipment-transition-'.$kind, $kind, $shipment);
        ($this->record)('shipment-transition-'.$kind, $kind, $shipment);
    }
    expect(WebsiteOrderNotification::query()->count())->toBe(5);
    $snapshot = WebsiteOrderNotification::query()->where('kind', 'preparing')->sole()->snapshot;
    expect($snapshot['message'])->toContain('not yet been handed')->and($snapshot)->not->toHaveKey('label_url');
});

test('disabled at transition rows never become a historical send after activation', function (): void {
    config()->set('managed_website.order_notifications_enabled', false);
    ($this->record)();
    $notification = WebsiteOrderNotification::query()->sole();
    expect($notification->status)->toBe('blocked');
    config()->set('managed_website.order_notifications_enabled', true);
    ($this->record)();
    $this->notifications->deliver($notification->id);
    expect($this->notifications->scan()['enqueued'])->toBe(0);
    Queue::assertNotPushed(SendWebsiteOrderNotification::class);
    Mail::assertNothingSent();
});

test('recording a rolled back transition leaves no notification', function (): void {
    try {
        DB::transaction(function (): void {
            $this->notifications->record($this->order, 'rolled-back', 'confirmed');
            throw new RuntimeException('Rollback fixture');
        });
    } catch (RuntimeException $exception) {
        expect($exception->getMessage())->toBe('Rollback fixture');
    }
    expect(WebsiteOrderNotification::query()->count())->toBe(0);
    Queue::assertNotPushed(SendWebsiteOrderNotification::class);
});

test('scanner recovers a committed notification whose queue handoff was lost', function (): void {
    ($this->record)();
    WebsiteOrderNotification::query()->sole()->update(['next_attempt_at' => now()->subSecond()]);
    Queue::fake();
    $this->artisan('website:dispatch-order-notifications', ['--limit' => 1])->assertSuccessful();
    Queue::assertPushed(SendWebsiteOrderNotification::class, fn ($job) => $job->notificationId === WebsiteOrderNotification::query()->sole()->id);
    Mail::assertNothingSent();
});

test('transport ambiguity becomes unknown and cannot be automatically resent', function (): void {
    ($this->record)();
    $notification = WebsiteOrderNotification::query()->sole();
    $mock = Mockery::mock(WebsiteOrderNotificationTransport::class)->makePartial();
    $mock->shouldReceive('send')->once()->andThrow(new RuntimeException('Fixture response lost after acceptance'));
    $this->app->instance(WebsiteOrderNotificationTransport::class, $mock);
    $this->notifications->deliver($notification->id);
    expect($notification->fresh()->status)->toBe('unknown')->and($notification->fresh()->failure_code)->toBe('transport_acceptance_unknown');
    $this->notifications->deliver($notification->id);
    expect($this->notifications->scan()['enqueued'])->toBe(0);
    Mail::assertNothingSent();
});

test('only local preparation failures receive bounded retries before sending', function (): void {
    ($this->record)();
    $notification = WebsiteOrderNotification::query()->sole();
    $mock = Mockery::mock(WebsiteOrderNotificationTransport::class);
    $mock->shouldReceive('prepare')->times(5)->andThrow(new RuntimeException('Fixture view unavailable'));
    $mock->shouldNotReceive('send');
    $this->app->instance(WebsiteOrderNotificationTransport::class, $mock);
    for ($attempt = 1; $attempt <= 5; $attempt++) {
        $this->notifications->deliver($notification->id);
        if ($attempt < 5) {
            expect($notification->fresh()->status)->toBe('retry');
            $this->travel(61)->minutes();
        }
    }
    expect($notification->fresh()->status)->toBe('failed')->and($notification->fresh()->attempts)->toBe(5);
    Mail::assertNothingSent();
});

test('expired sending leases become unknown without another send attempt', function (): void {
    ($this->record)();
    $notification = WebsiteOrderNotification::query()->sole();
    $notification->update(['status' => 'processing', 'attempts' => 1, 'lease_token' => (string) Str::uuid(), 'lease_expires_at' => now()->subSecond()]);
    Queue::fake();
    expect($this->notifications->scan()['unknown'])->toBe(1)->and($notification->fresh()->status)->toBe('unknown');
    Queue::assertNotPushed(SendWebsiteOrderNotification::class);
    Mail::assertNothingSent();
});

test('a duplicate worker cannot claim an active sending lease', function (): void {
    ($this->record)();
    $notification = WebsiteOrderNotification::query()->sole();
    $notification->update(['status' => 'processing', 'attempts' => 1, 'lease_token' => (string) Str::uuid(), 'lease_expires_at' => now()->addMinutes(5)]);
    $this->notifications->deliver($notification->id);
    expect($notification->fresh()->attempts)->toBe(1);
    Mail::assertNothingSent();
});

test('paused checkout does not pause already approved transactional updates', function (): void {
    ($this->record)();
    config()->set('managed_website.commerce_enabled', false);
    $this->notifications->deliver(WebsiteOrderNotification::query()->sole()->id);
    Mail::assertSentCount(1);
});

test('sender identity changes block queued messages instead of silently retargeting their transport', function (): void {
    ($this->record)();
    config()->set('managed_website.order_notifications_from_address', 'other@example.test');
    $notification = WebsiteOrderNotification::query()->sole();
    $this->notifications->deliver($notification->id);
    expect($notification->fresh()->status)->toBe('blocked')->and($notification->fresh()->failure_code)->toBe('readiness_changed');
    Mail::assertNothingSent();
});

test('revoked guest access tokens block pending links', function (): void {
    ($this->record)();
    $this->order->update(['lookup_token' => Str::random(56)]);
    $notification = WebsiteOrderNotification::query()->sole();
    $this->notifications->deliver($notification->id);
    expect($notification->fresh()->status)->toBe('blocked');
    Mail::assertNothingSent();
});

test('unapproved fallback transports and missing rollout readiness cannot enqueue mail', function (string $change): void {
    match ($change) {
        'log' => config()->set('mail.mailers.native_test.transport', 'log'),
        'failover' => config()->set('mail.mailers.native_test.transport', 'failover'),
        'unapproved' => config()->set('managed_website.order_notifications_sender_approved', false),
        'unlisted' => config()->set('managed_website.order_notifications_tenant_ids', []),
        'global-fallback' => config()->set('managed_website.order_notifications_mailer', ''),
        'private-site' => $this->site->update(['public_enabled' => false]),
    };
    expect($this->notifications->readiness($this->tenant)['ready'])->toBeFalse();
    ($this->record)();
    expect(WebsiteOrderNotification::query()->sole()->status)->toBe('blocked');
    Mail::assertNothingSent();
})->with(['log', 'failover', 'unapproved', 'unlisted', 'global-fallback', 'private-site']);

test('foreign shipments and connected imported orders cannot enter this outbox', function (): void {
    $shipment = ($this->shipment)();
    $shipment->update(['tenant_id' => Tenant::query()->create(['name' => 'Other', 'slug' => 'other-notifications'])->id]);
    expect(fn () => ($this->record)('foreign', 'preparing', $shipment))->toThrow(Illuminate\Database\Eloquent\ModelNotFoundException::class);
    $this->order->update(['source' => 'shopify']);
    ($this->record)();
    expect(WebsiteOrderNotification::query()->count())->toBe(0);
    Http::assertNothingSent();
    Mail::assertNothingSent();
});

test('recording and delivery never create marketing or legacy records', function (): void {
    $tables = ['orders', 'customers', 'marketing_profiles', 'messaging_contact_channel_states', 'tenant_messaging_ledger_entries'];
    $before = collect($tables)->mapWithKeys(fn ($table) => [$table => Illuminate\Support\Facades\Schema::hasTable($table) ? DB::table($table)->count() : null]);
    ($this->record)();
    $this->notifications->deliver(WebsiteOrderNotification::query()->sole()->id);
    foreach ($tables as $table) {
        expect(Illuminate\Support\Facades\Schema::hasTable($table) ? DB::table($table)->count() : null)->toBe($before[$table]);
    }
    Http::assertNothingSent();
});

test('blocked history needs an explicit authorized and audited retry after readiness is restored', function (): void {
    config()->set('managed_website.order_notifications_enabled', false);
    ($this->record)();
    $row = WebsiteOrderNotification::query()->sole();
    config()->set('managed_website.order_notifications_enabled', true);
    expect($this->notifications->scan()['enqueued'])->toBe(0);
    $this->notifications->retryBlocked($this->order, $row->id, $this->actor, 'Approved the verified transactional sender for this order.');
    $this->notifications->deliver($row->id);
    expect($row->fresh()->status)->toBe('accepted')->and($this->order->events()->where('event_type', 'notification_retry_requested')->count())->toBe(1);
    Mail::assertSentCount(1);
});

test('unknown acceptance needs evidence and a separate explicit retry before any resend', function (): void {
    ($this->record)();
    $row = WebsiteOrderNotification::query()->sole();
    $row->update(['status' => 'unknown', 'failure_code' => 'transport_acceptance_unknown']);
    expect(fn () => $this->notifications->retryBlocked($this->order, $row->id, $this->actor, 'Trying to bypass provider review.'))->toThrow(Symfony\Component\HttpKernel\Exception\HttpException::class);
    $this->notifications->resolveUnknown($this->order, $row->id, $this->actor, 'confirmed_not_accepted', 'Provider support confirmed request ABC was rejected before acceptance.');
    expect($row->fresh()->status)->toBe('blocked')->and($this->notifications->scan()['enqueued'])->toBe(0);
    Mail::assertNothingSent();
    $this->notifications->retryBlocked($this->order, $row->id, $this->actor, 'Retrying after confirmed provider nonacceptance ABC.');
    $this->notifications->deliver($row->id);
    Mail::assertSentCount(1);
});

test('operator confirmed acceptance closes ambiguity without another email', function (): void {
    ($this->record)();
    $row = WebsiteOrderNotification::query()->sole();
    $row->update(['status' => 'unknown']);
    $this->notifications->resolveUnknown($this->order, $row->id, $this->actor, 'accepted', 'Provider reference ABC confirms this message was accepted.');
    $this->notifications->deliver($row->id);
    expect($row->fresh()->status)->toBe('accepted')->and($row->fresh()->failure_code)->toBe('operator_confirmed_acceptance');
    Mail::assertNothingSent();
});

test('inactive or marketing-only members cannot retry or resolve order updates', function (string $membership): void {
    config()->set('managed_website.order_notifications_enabled', false);
    ($this->record)();
    $row = WebsiteOrderNotification::query()->sole();
    $this->actor->tenants()->updateExistingPivot($this->tenant->id, $membership === 'inactive' ? ['membership_active' => false] : ['role' => 'marketing_manager']);
    expect(fn () => $this->notifications->retryBlocked($this->order, $row->id, $this->actor, 'A sufficient operator reason is recorded here.'))->toThrow(Symfony\Component\HttpKernel\Exception\HttpException::class);
    $row->update(['status' => 'unknown']);
    expect(fn () => $this->notifications->resolveUnknown($this->order, $row->id, $this->actor, 'accepted', 'A sufficient provider reference is recorded here.'))->toThrow(Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect($row->fresh()->status)->toBe('unknown');
    Mail::assertNothingSent();
})->with(['inactive', 'marketing-only']);

test('an obsolete queued preparing notice cannot follow a delivery update', function (): void {
    $shipment = ($this->shipment)();
    ($this->record)('packed', 'preparing', $shipment);
    $row = WebsiteOrderNotification::query()->sole();
    $shipment->update(['status' => 'delivered']);
    $this->notifications->deliver($row->id);
    expect($row->fresh()->status)->toBe('superseded');
    Mail::assertNothingSent();
});

test('delayed checkout and packing notices cannot promise a stopped shipment', function (array $stopped): void {
    $shipment = ($this->shipment)();
    ($this->record)();
    ($this->record)('packed', 'preparing', $shipment);
    $this->order->update($stopped);
    foreach (WebsiteOrderNotification::all() as $notice) {
        $this->notifications->deliver($notice->id);
    }
    expect(WebsiteOrderNotification::where('status', 'superseded')->where('attempts', 0)->count())->toBe(2);
    Mail::assertNothingSent();
})->with([
    'payment review' => [['payment_status' => 'paid_review']],
    'partial refund' => [['payment_status' => 'partially_refunded', 'refunded_cents' => 500]],
    'full refund' => [['payment_status' => 'refunded', 'refunded_cents' => 1299]],
    'cancelled order' => [['order_status' => 'cancelled']],
    'cancelled fulfillment' => [['fulfillment_status' => 'cancelled']],
]);

test('delayed shipping notices wait for refund reconciliation and do not hide an actual carrier handoff', function (): void {
    $shipment = ($this->shipment)();
    ($this->record)();
    ($this->record)('packed', 'preparing', $shipment);
    $meta = ['checkout_version' => 1, 'paid_confirmed' => true, 'inventory_committed' => true,
        'refunds' => ['request' => ['status' => 'pending', 'amount_cents' => 500]]];
    $payment = $this->order->payments()->create(['tenant_id' => $this->tenant->id, 'provider' => 'stripe', 'status' => 'paid',
        'amount_cents' => $this->order->total_cents, 'currency' => 'usd', 'metadata' => $meta]);
    foreach (WebsiteOrderNotification::all() as $notice) {
        $this->notifications->deliver($notice->id);
    }
    expect(WebsiteOrderNotification::where('status', 'retry')->where('failure_code', 'refund_pending')->where('attempts', 0)->count())->toBe(2);
    Mail::assertNothingSent();
    $meta['refunds']['request']['status'] = 'failed';
    $payment->update(['metadata' => $meta]);
    $this->travel(6)->minutes();
    expect($this->notifications->scan()['enqueued'])->toBe(2);
    foreach (WebsiteOrderNotification::all() as $notice) {
        $this->notifications->deliver($notice->id);
    }
    Mail::assertSentCount(2);
    $this->order->update(['payment_status' => 'refunded', 'refunded_cents' => 1299]);
    $shipment->update(['status' => 'in_transit']);
    ($this->record)('shipped', 'shipped', $shipment);
    $this->notifications->deliver(WebsiteOrderNotification::where('kind', 'shipped')->sole()->id);
    Mail::assertSent(WebsiteOrderUpdateMail::class, fn ($mail) => $mail->update['kind'] === 'shipped');
});

test('queued shipped notices are superseded when the latest parcel has an exception', function (string $status, bool $active): void {
    $shipment = ($this->shipment)();
    ($this->record)('shipped', 'shipped', $shipment);
    $row = WebsiteOrderNotification::query()->sole();
    $shipment->update(['status' => $status, 'parcel' => ['_native' => ['carrier_accepted_at' => now()->toIso8601String(), 'exception_active' => $active]]]);
    $this->notifications->deliver($row->id);
    expect($row->fresh()->status)->toBe('superseded')->and($row->fresh()->failure_code)->toBe('transition_superseded');
    Mail::assertNothingSent();
})->with([['failure', true], ['error', false], ['return_to_sender', false], ['in_transit', true]]);

test('initial return to sender sends its exception update without an on its way notice', function (): void {
    $shipment = ($this->shipment)();
    $shipment->update(['status' => 'return_to_sender', 'parcel' => ['_native' => ['carrier_accepted_at' => now()->toIso8601String(), 'exception_active' => true]]]);
    ($this->record)('shipped', 'shipped', $shipment);
    ($this->record)('exception-1', 'exception', $shipment);
    foreach (WebsiteOrderNotification::query()->orderBy('id')->get() as $row) {
        $this->notifications->deliver($row->id);
    }
    expect(WebsiteOrderNotification::query()->where('kind', 'shipped')->sole()->status)->toBe('superseded');
    Mail::assertSent(WebsiteOrderUpdateMail::class, fn ($mail) => $mail->update['kind'] === 'exception');
    Mail::assertSentCount(1);
});

test('nonpersistent or fake transports cannot qualify for production sending', function (): void {
    $this->app->detectEnvironment(fn () => 'production');
    expect($this->notifications->readiness($this->tenant)['ready'])->toBeFalse();
    Mail::assertNothingSent();
});

test('the explicit Laravel array transport renders one MIME message with the approved sender and private link', function (): void {
    Mail::swap($this->nativeMailManager);
    ($this->record)();
    $row = WebsiteOrderNotification::query()->sole();
    $this->notifications->deliver($row->id);
    expect($row->fresh()->status)->toBe('accepted');
    $messages = Mail::mailer('native_test')->getSymfonyTransport()->messages();
    expect($messages)->toHaveCount(1);
    $message = $messages->first()->getOriginalMessage();
    expect($message->getFrom()[0]->getAddress())->toBe('orders@everbranch.example')
        ->and($message->getTo()[0]->getAddress())->toBe('private-buyer@example.test')
        ->and(iterator_to_array($message->getHeaders()->all('Message-ID')))->toHaveCount(1)
        ->and($message->getHtmlBody())->toContain('/orders/track?')->toContain('Total paid: $12.99')
        ->and($message->getTextBody())->toContain('Total paid: $12.99')->toContain('&token=')->not->toContain('&amp;token=');
    $tracking = iterator_to_array($message->getHeaders()->all('X-SMTPAPI'), false);
    expect($tracking)->toHaveCount(1)
        ->and(json_decode($tracking[0]->getBodyAsString(), true, flags: JSON_THROW_ON_ERROR))->toBe(['filters' => [
            'clicktrack' => ['settings' => ['enable' => 0, 'enable_text' => false]], 'opentrack' => ['settings' => ['enable' => 0]],
        ]])
        ->and($message->getHtmlBody())->toContain('href="'.e($row->snapshot['order_url']).'"')
        ->and($message->getTextBody())->toContain($row->snapshot['order_url']);
    Mail::mailer('native_test')->raw('Ordinary fixture mail', fn ($mail) => $mail->to('ordinary@example.test')->subject('Ordinary fixture'));
    expect($messages->last()->getOriginalMessage()->getHeaders()->has('X-SMTPAPI'))->toBeFalse();
    Http::assertNothingSent();
});

test('platform order mail requires the confirmed mode and reviewed SES sender configuration', function (): void {
    config(['managed_website.order_notifications_mailer' => 'ses_platform',
        'managed_website.order_notifications_from_address' => 'no-reply@theeverbranch.com']);
    expect($this->notifications->readiness($this->tenant)['ready'])->toBeFalse();
    config(['managed_website.order_notifications_mailer' => 'ses_platform_confirmed']);
    expect($this->notifications->readiness($this->tenant)['ready'])->toBeFalse();
    config(['ses_migration.platform_enabled' => true, 'ses_migration.platform_key' => 'fixture',
        'ses_migration.platform_secret' => 'fixture', 'ses_migration.platform_configuration_set' => 'platform-fixture',
        'ses_migration.approved_attempt_cost_micros' => 1000]);
    expect($this->notifications->readiness($this->tenant)['ready'])->toBeTrue();
});

test('partial and full refund receipts freeze confirmed amounts without paid-order copy', function (): void {
    Mail::swap($this->nativeMailManager);
    $this->order->update(['payment_status' => 'partially_refunded', 'refunded_cents' => 500]);
    DB::transaction(fn () => $this->notifications->record($this->order, 'payment:1:refund:re_first', 'refund_confirmed', refundCents: 500));
    DB::transaction(fn () => $this->notifications->record($this->order, 'payment:1:refund:re_first', 'refund_confirmed', refundCents: 500));
    $first = WebsiteOrderNotification::query()->sole();
    $this->order->update(['payment_status' => 'refunded', 'refunded_cents' => 1299]);
    DB::transaction(fn () => $this->notifications->record($this->order, 'payment:1:refund:re_second', 'refund_confirmed', refundCents: 799));
    $second = WebsiteOrderNotification::query()->latest('id')->firstOrFail();
    foreach ([$first, $second] as $row) {
        $this->notifications->deliver($row->id);
        $this->notifications->deliver($row->id);
        expect($row->fresh()->status)->toBe('accepted')->and($row->fresh()->attempts)->toBe(1);
    }
    expect($first->snapshot['refund_cents'])->toBe(500)->and($first->snapshot['refunded_cents'])->toBe(500)
        ->and($second->snapshot['refund_cents'])->toBe(799)->and($second->snapshot['refunded_cents'])->toBe(1299);
    $messages = Mail::mailer('native_test')->getSymfonyTransport()->messages();
    expect($messages)->toHaveCount(2);
    foreach ($messages as $index => $sent) {
        $message = $sent->getOriginalMessage();
        $amount = $index === 0 ? '$5.00' : '$7.99';
        expect($message->getSubject())->toStartWith('Refund confirmed')
            ->and($message->getHtmlBody())->toContain('Refund confirmed: '.$amount.' USD')->toContain('Original order total: $12.99')->not->toContain('Total paid:')->not->toContain('Order confirmed')
            ->and($message->getTextBody())->toContain('Refund confirmed: '.$amount.' USD')->toContain('/orders/track?')->not->toContain('Total paid:');
        $tracking = iterator_to_array($message->getHeaders()->all('X-SMTPAPI'), false);
        expect($tracking)->toHaveCount(1)
            ->and(json_decode($tracking[0]->getBodyAsString(), true, flags: JSON_THROW_ON_ERROR))->toBe(['filters' => [
                'clicktrack' => ['settings' => ['enable' => 0, 'enable_text' => false]], 'opentrack' => ['settings' => ['enable' => 0]],
            ]])
            ->and($message->getHtmlBody())->toContain('href="'.e($first->snapshot['order_url']).'"')
            ->and($message->getTextBody())->toContain($first->snapshot['order_url']);
    }
    Http::assertNothingSent();
});

test('an original payment notice is superseded after a confirmed refund', function (string $kind): void {
    ($this->record)('paid-before-refund', $kind);
    $row = WebsiteOrderNotification::query()->sole();
    $this->order->update(['payment_status' => 'partially_refunded', 'refunded_cents' => 500]);
    $this->notifications->deliver($row->id);
    expect($row->fresh()->status)->toBe('superseded')->and($row->fresh()->failure_code)->toBe('transition_superseded');
    Mail::assertNothingSent();
})->with(['confirmed', 'invoice_payment']);

test('a new installment receipt survives an earlier refund but not a later one', function (): void {
    $this->order->update(['source' => 'staff_draft_invoice', 'payment_status' => 'partially_paid', 'refunded_cents' => 500]);
    ($this->record)('later-installment', 'invoice_payment');
    $row = WebsiteOrderNotification::query()->sole();
    expect($row->snapshot['refunded_cents'])->toBe(500);
    $this->notifications->deliver($row->id);
    expect($row->fresh()->status)->toBe('accepted');
    Mail::assertSentCount(1);
    ($this->record)('another-installment', 'invoice_payment');
    $later = WebsiteOrderNotification::query()->latest('id')->firstOrFail();
    $this->order->update(['payment_status' => 'partially_refunded', 'refunded_cents' => 700]);
    $this->notifications->deliver($later->id);
    expect($later->fresh()->status)->toBe('superseded');
    Mail::assertSentCount(1);
});

test('a refund notification cannot be manufactured without confirmed refund state', function (): void {
    expect(fn () => DB::transaction(fn () => $this->notifications->record($this->order, 'unconfirmed', 'refund_confirmed', refundCents: 500)))
        ->toThrow(LogicException::class, 'accepted confirmed refund');
    expect(WebsiteOrderNotification::query()->count())->toBe(0);
    Mail::assertNothingSent();
});

test('native order jobs use only their explicitly selected queue', function (): void {
    config()->set(['managed_website.order_notifications_queue' => 'owned-receipts', 'managed_website.order_notifications_connection' => 'owned-connection']);
    $job = new SendWebsiteOrderNotification(123);
    expect($job->queue)->toBe('owned-receipts')->and($job->connection)->toBe('owned-connection');
    ($this->record)();
    WebsiteOrderNotification::query()->sole()->update(['next_attempt_at' => now()->subSecond()]);
    $this->notifications->scan();
    Queue::assertPushedOn('owned-receipts', SendWebsiteOrderNotification::class);
    config()->set('managed_website.order_notifications_queue', '  ');
    expect(fn () => new SendWebsiteOrderNotification(123))->toThrow(LogicException::class)
        ->and($this->notifications->readiness($this->tenant)['ready'])->toBeFalse();
    config()->set(['managed_website.order_notifications_queue' => 'owned-receipts', 'managed_website.order_notifications_connection' => '']);
    expect(fn () => new SendWebsiteOrderNotification(123))->toThrow(LogicException::class)
        ->and($this->notifications->readiness($this->tenant)['ready'])->toBeFalse();
    Mail::assertNothingSent();
});

test('production receipt readiness checks the actual persistent connection driver', function (string $driver, bool $ready): void {
    config()->set(['queue.default' => 'sync', 'managed_website.order_notifications_connection' => 'named-native',
        'queue.connections.named-native' => ['driver' => $driver, 'retry_after' => 150], 'mail.mailers.native_test.transport' => 'smtp']);
    $this->app->detectEnvironment(fn () => 'production');
    expect($this->notifications->readiness($this->tenant)['ready'])->toBe($ready);
    Mail::assertNothingSent();
})->with([['database', true], ['redis', true], ['sqs', true], ['beanstalkd', true], ['sync', false], ['null', false], ['background', false], ['deferred', false], ['failover', false], ['missing', false]]);

test('production receipt readiness rejects missing short or untyped queue leases', function (mixed $lease): void {
    config()->set(['managed_website.order_notifications_connection' => 'native-lease',
        'queue.connections.native-lease' => ['driver' => 'database', 'retry_after' => $lease], 'mail.mailers.native_test.transport' => 'smtp']);
    $this->app->detectEnvironment(fn () => 'production');
    expect($this->notifications->readiness($this->tenant)['ready'])->toBeFalse();
    Mail::assertNothingSent();
})->with([null, 0, 90, '150']);

test('paid self-service notification admission preserves every independent sending gate', function (string $blocker): void {
    TenantAccessProfile::query()->create(['tenant_id' => $this->tenant->id, 'plan_key' => 'starter', 'operating_mode' => 'direct', 'metadata' => ['self_service_registration' => true]]);
    $this->actor->tenants()->updateExistingPivot($this->tenant->id, ['role' => 'owner']);
    SelfServiceWebsitePurchaseFixture::confirm($this->tenant, $this->actor);
    Http::fake();
    config()->set(['tenant_payments.self_service_collection_enabled' => true, 'managed_website.order_notifications_tenant_ids' => []]);
    match ($blocker) {
        'collection switch' => config()->set('tenant_payments.self_service_collection_enabled', false),
        'notification switch' => config()->set('managed_website.order_notifications_enabled', false),
        'sender' => config()->set('managed_website.order_notifications_sender_approved', false),
        'queue' => config()->set('managed_website.order_notifications_queue', ''),
        'host' => $this->site->update(['public_enabled' => false]),
        'revoked' => TenantModuleState::query()->updateOrCreate(['tenant_id' => $this->tenant->id, 'module_key' => 'managed_website'], ['enabled_override' => false]),
        'registration' => TenantAccessProfile::query()->where('tenant_id', $this->tenant->id)->update(['metadata' => []]),
        default => null,
    };
    expect($this->notifications->readiness($this->tenant)['ready'])->toBe($blocker === 'none');
    Http::assertNothingSent();
    Mail::assertNothingSent();
})->with(['none', 'collection switch', 'notification switch', 'sender', 'queue', 'host', 'revoked', 'registration']);

test('an unpaid registration cannot acquire notification admission outside the legacy cohort', function (): void {
    TenantAccessProfile::query()->create(['tenant_id' => $this->tenant->id, 'plan_key' => 'standard', 'operating_mode' => 'direct', 'metadata' => ['self_service_registration' => true]]);
    config()->set(['tenant_payments.self_service_collection_enabled' => true, 'managed_website.order_notifications_tenant_ids' => []]);
    expect($this->notifications->readiness($this->tenant)['ready'])->toBeFalse();
    Http::assertNothingSent();
    Mail::assertNothingSent();
});

test('a manager can save a local update and finish from a refreshed page once without entering a note', function (string $method, string $ready, string $finished, string $label) {
    config(['managed_website.commerce_enabled' => true]);
    $this->actingAs($this->actor)->withSession(['active_tenant_id' => $this->tenant->id]);
    $order = $this->order;
    $order->update(['fulfillment_method' => $method]);
    $url = route('managed-website.orders.fulfill', ['order' => $order, 'tenant' => $this->tenant->slug]);
    $show = route('managed-website.orders.show', ['order' => $order, 'tenant' => $this->tenant->slug]);
    $this->get($show)->assertOk()->assertSeeText($label);
    $this->post($url, ['step' => 'prepare'])->assertRedirect()->assertSessionHasNoErrors();
    expect($order->refresh()->fulfillment_status)->toBe($ready)->and($order->fulfilled_at)->toBeNull()
        ->and($order->fulfillments()->count())->toBe(0);
    $this->post($url, ['step' => 'prepare'])->assertRedirect();
    $this->get($show)->assertOk()->assertDontSeeText($label);
    $notice = WebsiteOrderNotification::sole();
    expect($notice->kind)->toBe($ready);
    $this->notifications->deliver($notice->id);
    $this->notifications->deliver($notice->id);

    $this->post($url)->assertRedirect()->assertSessionHasNoErrors();
    $this->postJson($url)->assertUnprocessable();
    $this->postJson($url, ['step' => 'prepare'])->assertUnprocessable();
    expect($order->refresh()->fulfillment_status)->toBe('fulfilled')
        ->and($order->fulfilled_at)->not->toBeNull()
        ->and($order->fulfillments()->sole()->lines()->sole()->quantity)->toBe(2)
        ->and($order->events()->where('event_type', $ready)->count())->toBe(1);
    $second = WebsiteOrderNotification::where('kind', $finished)->sole();
    $this->notifications->deliver($second->id);
    $this->notifications->deliver($second->id);
    Mail::assertSentCount(2);
    Http::assertNothingSent();
})->with([
    ['pickup', 'ready_for_pickup', 'picked_up', 'Mark ready for pickup'],
    ['local_delivery', 'out_for_delivery', 'local_delivered', 'Mark out for delivery'],
]);

test('a delayed ready message cannot follow pickup, cancellation or refund', function (string $next) {
    $order = $this->order;
    $order->update(['fulfillment_method' => 'pickup']);
    $commerce = app(\App\Services\ManagedWebsite\WebsiteCommerceService::class);
    $commerce->fulfill($order, $this->actor, prepareOnly: true);
    $ready = WebsiteOrderNotification::sole();
    if ($next === 'picked_up') {
        $commerce->fulfill($order, $this->actor);
    } else {
        $order->update($next === 'refund' ? ['payment_status' => 'refunded', 'refunded_cents' => $order->total_cents] : ['cancelled_at' => now()]);
    }
    $this->notifications->deliver($ready->id);
    expect($ready->fresh()->status)->toBe('superseded');
    Mail::assertNothingSent();
})->with(['picked_up', 'refund', 'cancelled']);

test('a pending native refund defers a local invitation until reconciliation without consuming a send attempt', function (string $method, string $state, string $result) {
    $order = $this->order;
    $order->update(['fulfillment_method' => $method]);
    $meta = ['checkout_version' => 1, 'paid_confirmed' => true, 'inventory_committed' => true];
    $payment = $order->payments()->create(['tenant_id' => $order->tenant_id, 'provider' => 'stripe', 'status' => 'paid',
        'amount_cents' => $order->total_cents, 'currency' => 'usd', 'metadata' => $meta]);
    app(\App\Services\ManagedWebsite\WebsiteCommerceService::class)->fulfill($order, $this->actor, prepareOnly: true);
    $ready = WebsiteOrderNotification::sole();
    $message = WebsiteOrderNotificationService::handoffMessage($order->refresh());
    expect($message)->not->toBeNull();
    $order->load('payments');
    $meta['refunds'] = ['one' => ['status' => $state, 'amount_cents' => $order->total_cents]];
    $payment->update(['metadata' => $meta]);
    $this->notifications->deliver($ready->id);
    $this->notifications->deliver($ready->id);
    expect(WebsiteOrderNotificationService::handoffMessage($order))->toBeNull()
        ->and($ready->refresh()->status)->toBe('retry')->and($ready->failure_code)->toBe('refund_pending')
        ->and($ready->attempts)->toBe(0)->and($ready->next_attempt_at->isFuture())->toBeTrue();
    $this->get('https://'.$this->site->subdomain.'.theeverbranch.com/checkout/website/success?order='.$order->number.'&token='.$order->lookup_token)
        ->assertOk()->assertDontSeeText($message);
    Mail::assertNothingSent();
    $meta['refunds']['one']['status'] = $result;
    $payment->update(['metadata' => $meta]);
    if ($result === 'succeeded') {
        $order->update(['payment_status' => 'refunded', 'refunded_cents' => $order->total_cents]);
    }
    $this->travel(6)->minutes();
    expect($this->notifications->scan()['enqueued'])->toBe(1);
    $this->notifications->deliver($ready->id);
    $this->notifications->deliver($ready->id);
    if ($result === 'succeeded') {
        expect($ready->refresh()->status)->toBe('superseded')->and($ready->attempts)->toBe(0)
            ->and(WebsiteOrderNotificationService::handoffMessage($order))->toBeNull();
        Mail::assertNothingSent();
    } else {
        expect($ready->refresh()->status)->toBe('accepted')->and($ready->attempts)->toBe(1)
            ->and(WebsiteOrderNotificationService::handoffMessage($order))->toBe($message);
        Mail::assertSentCount(1);
    }
})->with([
    ['pickup', 'requesting', 'succeeded'],
    ['pickup', 'pending', 'failed'],
    ['local_delivery', 'requires_action', 'canceled'],
    ['local_delivery', 'pending', 'succeeded'],
]);

test('shipping, unpaid and inactive operators cannot use pickup preparation', function () {
    $order = $this->order;
    $prepare = fn () => app(\App\Services\ManagedWebsite\WebsiteCommerceService::class)->fulfill($order, $this->actor, prepareOnly: true);
    expect($prepare)->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $order->update(['fulfillment_method' => 'pickup', 'payment_status' => 'pending']);
    expect($prepare)->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $order->update(['payment_status' => 'paid']);
    $this->actor->tenants()->updateExistingPivot($this->tenant->id, ['membership_active' => false]);
    expect($prepare)->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class)
        ->and($order->refresh()->fulfillment_status)->toBe('unfulfilled')
        ->and(WebsiteOrderNotification::count())->toBe(0);
    Mail::assertNothingSent();
});

test('local handoff persists without claiming delivery when the sender is disabled', function () {
    config(['managed_website.order_notifications_enabled' => false]);
    $order = $this->order;
    $order->update(['fulfillment_method' => 'local_delivery']);
    app(\App\Services\ManagedWebsite\WebsiteCommerceService::class)->fulfill($order, $this->actor);
    expect($order->fresh()->fulfillment_status)->toBe('fulfilled')
        ->and(WebsiteOrderNotification::sole()->status)->toBe('blocked');
    Mail::assertNothingSent();
    Queue::assertNothingPushed();
});

test('a discounted receipt shows the gross items, discount, postage, tax and net amount in both bodies', function () {
    Mail::swap($this->nativeMailManager);
    $this->order->update(['discount_cents' => 150, 'total_cents' => 1149]);
    ($this->record)();
    $this->notifications->deliver(WebsiteOrderNotification::sole()->id);
    $message = Mail::mailer('native_test')->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
    foreach ([$message->getTextBody(), $message->getHtmlBody()] as $body) {
        expect($body)->toContain('Subtotal: $10.00', 'Discount: −$1.50', 'Shipping: $2.00', 'Tax: $0.99', 'Total paid: $11.49');
    }
    Http::assertNothingSent();
});
