<?php

use App\Mail\MarketplaceOrderUpdateMail;
use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\LedgerEntry;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\Store;
use App\Models\Tenant;
use App\Services\Marketplace\MarketplaceLabels;
use App\Services\Marketplace\MarketplaceOrders;
use App\Services\Marketplace\OrderUpdateEmails;
use App\Services\Marketplace\PickupReminders;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

beforeEach(function (): void {
    config(['marketplace.enabled' => true, 'marketplace.checkout_provider' => 'everbranch',
        'marketplace.host' => 'marketsandmakers.test', 'mail.default' => 'array',
        'marketplace-mail.order_updates_enabled' => true, 'marketplace-mail.order_from_address' => 'orders@marketsandmakers.test',
        'marketplace-mail.order_reply_to' => 'help@marketsandmakers.test']);
    Http::preventStrayRequests();
    $this->transport = Mail::mailer('array')->getSymfonyTransport();
    $this->emails = app(OrderUpdateEmails::class);
    $this->tenant = Tenant::create(['name' => 'Markets and Makers', 'slug' => 'markets-and-makers']);
    $this->store = Store::create(['tenant_id' => $this->tenant->id, 'name' => 'Markets and Makers',
        'host' => 'marketsandmakers.test', 'verified_at' => now()]);
    $this->buyer = Identity::create(['email' => 'buyer@example.test', 'active' => true]);
    $this->owner = Identity::create(['email' => 'mugmaker@example.test', 'active' => true]);
    $this->otherOwner = Identity::create(['email' => 'vasemaker@example.test', 'active' => true]);
    $this->maker = Maker::create(['slug' => 'mug-studio', 'name' => 'Mug Studio', 'city' => 'Easley', 'story' => 'Ceramics', 'status' => 'approved']);
    $this->otherMaker = Maker::create(['slug' => 'vase-studio', 'name' => 'Vase Studio', 'city' => 'Easley', 'story' => 'Vases', 'status' => 'approved']);
    Membership::create(['maker_id' => $this->maker->id, 'identity_id' => $this->owner->id, 'active' => true, 'role' => 'owner']);
    Membership::create(['maker_id' => $this->otherMaker->id, 'identity_id' => $this->otherOwner->id, 'active' => true, 'role' => 'owner']);
    $this->checkout = Checkout::create(['uuid' => Str::uuid(), 'provider' => 'stripe', 'session_hash' => hash('sha256', 'fixture'), 'expires_at' => now()->addHour(), 'group_key' => 'shipping',
        'status' => 'paid', 'paid_at' => now(), 'snapshot' => ['merchant' => ['store_id' => $this->store->id, 'tenant_id' => $this->tenant->id,
            'account_id' => 'acct_fixture', 'livemode' => true]], 'provider_cart' => ['payment_intent_id' => 'pi_fixture', 'shipping_tax_cents' => 0]]);
    $this->order = Order::create(['checkout_id' => $this->checkout->id, 'provider' => 'stripe', 'provider_order_gid' => 'pi_fixture',
        'number' => 'MM-EMAIL', 'identity_id' => $this->buyer->id, 'customer' => ['email' => $this->buyer->email,
            'shipping_address' => ['address1' => 'Private billing address']], 'email_hash' => hash('sha256', $this->buyer->email),
        'group_key' => 'shipping', 'status' => 'paid', 'test_mode' => false, 'merchandise_cents' => 8000,
        'shipping_cents' => 1200, 'tax_cents' => 644, 'total_cents' => 9844]);
    $this->line = $this->order->lines()->create(['maker_id' => $this->maker->id, 'listing_id' => 1, 'rate_id' => 1, 'provider_line_gid' => 'li_mug',
        'title' => 'Everyday mug', 'quantity' => 2, 'unit_price_cents' => 2500, 'maker_unit_cents' => 2000]);
    $this->otherLine = $this->order->lines()->create(['maker_id' => $this->otherMaker->id, 'listing_id' => 2, 'rate_id' => 1, 'provider_line_gid' => 'li_vase',
        'title' => 'Tall vase', 'quantity' => 1, 'unit_price_cents' => 3000, 'maker_unit_cents' => 2400]);
    $this->pending = fn () => Operation::where('kind', OrderUpdateEmails::KIND)->get();
});

test('confirmed order receipts snapshot the buyer and each maker once and never create marketing consent', function (): void {
    $this->emails->paid($this->order);
    $this->emails->paid($this->order);
    expect(($this->pending)())->toHaveCount(3)->and($this->transport->messages())->toHaveCount(0);
    $buyer = ($this->pending)()->first(fn ($op) => $op->payload['maker'] === null);
    expect($buyer->payload['items'])->toHaveCount(2)->and($buyer->payload['amount_cents'])->toBe(9844)
        ->and(DB::table('marketplace_operations')->find($buyer->id)->payload)->not->toContain('buyer@example.test');
    $original = $buyer->payload;
    $this->line->update(['title' => 'A later catalog name']);
    $this->emails->paid($this->order);
    expect($buyer->fresh()->payload)->toBe($original);
    expect($this->emails->run())->toBe(3)->and($this->emails->run())->toBe(0);
    $messages = $this->transport->messages()->map(fn ($sent) => $sent->getOriginalMessage())->keyBy(fn ($mail) => $mail->getTo()[0]->getAddress());
    expect($messages)->toHaveCount(3);
    expect($messages[$this->buyer->email]->getTextBody())->toContain('Everyday mug', 'Tall vase', '$98.44 USD', '/account/orders/'.$this->order->id)
        ->not->toContain('Private billing address');
    expect($messages[$this->owner->email]->getTextBody())->toContain('Everyday mug', '/maker/'.$this->maker->id.'?tab=orders&detail=line-'.$this->line->id)
        ->not->toContain('Tall vase', '$98.44', $this->buyer->email);
    expect($messages[$this->otherOwner->email]->getTextBody())->toContain('Tall vase')->not->toContain('Everyday mug');
    expect(Operation::where('kind', OrderUpdateEmails::KIND)->where('status', 'sent')->count())->toBe(3)
        ->and(DB::table('marketplace_alert_subscriptions')->count())->toBe(0)
        ->and(DB::table('marketplace_alert_phones')->count())->toBe(0)
        ->and(DB::table('marketing_profiles')->count())->toBe(0);
    Http::assertNothingSent();
});

test('each paid group names the method on buyer and maker receipts even with no shipping charge', function (string $group, string $buyer, string $maker) {
    config(['marketplace.profile' => 'markets', 'marketplace.basket_design_preview' => true]);
    $this->checkout->update(['group_key' => $group]);
    $this->order->update(['group_key' => $group, 'shipping_cents' => 0, 'total_cents' => 8644]);
    $this->emails->paid($this->order);
    expect($this->emails->run())->toBe(3);
    foreach ($this->transport->messages() as $sent) {
        $email = $sent->getOriginalMessage();
        $label = $email->getTo()[0]->getAddress() === $this->buyer->email ? $buyer : $maker;
        $action = $label === $maker ? 'Open Maker orders' : ($group === 'shipping' ? 'View your order' : 'View pickup details');
        expect($email->getSubject())->toContain($label)
            ->and($email->getHtmlBody())->toContain($label, $action, 'class="mail-landscape"')
            ->and($email->getTextBody())->toContain($label, $action)->not->toContain('Private billing address')
            ->and(collect($email->getAttachments())->map(fn ($image) => $image->getFilename())->all())->toBe(['wordmark-mail.png', 'blue-ridge-email.jpg']);
    }
    Http::assertNothingSent();
})->with([
    ['shipping', 'Shipping order confirmed', 'New order to ship'],
    ['pickup:42', 'Pickup order confirmed', 'New order for pickup'],
]);

test('pickup receipts show only the agreed current venue and leave private instructions in the order', function (string $case) {
    config(['marketplace.profile' => 'markets', 'marketplace.basket_design_preview' => true]);
    $this->travelTo(now()->startOfSecond());
    $location = \App\Models\Marketplace\PickupLocation::create(['name' => 'Fern Studio', 'address' => '100 Test Road, Suite 8',
        'instructions' => 'Private instructions', 'shopify_location_gid' => 'eb:pickup:fern', 'active' => true]);
    $group = 'pickup:'.$location->id;
    $this->checkout->update(['group_key' => $group, 'snapshot' => [...$this->checkout->snapshot,
        'pickup' => $location->only('id', 'name', 'address', 'instructions')]]);
    $this->order->update(['group_key' => $group, 'shipping_cents' => 0, 'total_cents' => 8644]);
    $studio = str_starts_with($case, 'studio');
    if (! $studio) {
        $date = \App\Models\Marketplace\Market::create(['name' => 'Spring Market', 'slug' => 'spring-market',
            'address' => '12 Main Street, Easley', 'pickup_location_id' => $location->id,
            'starts_at' => now()->addDays(3), 'ends_at' => now()->addDays(3)->addHours(4),
            'timezone' => 'America/New_York', 'status' => 'published', 'created_by' => \App\Models\User::factory()->create()->id]);
        foreach ([$this->line, $this->otherLine] as $line) {
            \App\Models\Marketplace\EventPickupLine::create(['order_line_id' => $line->id, 'market_id' => $date->id,
                'status' => 'reserved', 'organizer_assignment_id' => 1, 'organizer_identity_id' => $this->owner->id,
                'terms' => ['market_id' => $date->id, 'market' => $date->name, 'address' => $date->address,
                    'starts_at' => $date->starts_at->toIso8601String(), 'ends_at' => $date->ends_at->toIso8601String(),
                    'timezone' => $date->timezone, 'booth_at_selection' => 'Old booth Q4'],
                'private_details' => ['customer_request' => 'Private notes'], 'reminder_at' => now()->addDays(2), 'resolve_at' => now()->addDays(5)]);
        }
    }
    $this->emails->paid($this->order);
    if ($case === 'event moved') {
        $date->update(['address' => 'New unconfirmed address']);
    } elseif ($case === 'studio moved') {
        $location->update(['name' => 'New unconfirmed address']);
    }
    expect($this->emails->run())->toBe(3)->and($this->emails->run())->toBe(0);
    foreach ($this->transport->messages() as $sent) {
        $mail = $sent->getOriginalMessage();
        foreach ([$mail->getHtmlBody(), $mail->getTextBody()] as $content) {
            expect($content)->not->toContain('Private instructions', 'Old booth Q4', 'Private notes', 'New unconfirmed address');
            if ($case === 'event') {
                expect($content)->toContain($date->name, $date->pickupWindow(), $date->address)->not->toContain('Fern Studio');
            } elseif ($case === 'studio') {
                expect($content)->toContain($location->name, $location->address)->not->toContain('Spring Market');
            } else {
                expect($content)->not->toContain('Spring Market', '12 Main Street', 'Fern Studio', '100 Test Road');
            }
        }
    }
    Http::assertNothingSent();
})->with(['event', 'studio', 'event moved', 'studio moved']);

test('receipts wait for review if the checkout no longer agrees with the saved delivery method', function () {
    $this->emails->paid($this->order);
    $this->checkout->update(['group_key' => 'pickup:45']);
    expect($this->emails->run())->toBe(0)
        ->and(($this->pending)()->where('status', 'held'))->toHaveCount(3)
        ->and($this->transport->messages())->toBeEmpty();
    Http::assertNothingSent();
});

test('transactional mail remains off without its dedicated enablement and sender', function (): void {
    config(['marketplace-mail.order_updates_enabled' => false]);
    $this->emails->paid($this->order);
    config(['marketplace-mail.order_updates_enabled' => true, 'marketplace-mail.order_from_address' => null]);
    $this->emails->paid($this->order);
    expect(($this->pending)())->toHaveCount(0)->and($this->emails->run())->toBe(0);
});

test('uncaptured, test, held, other-store and mismatched buyer records cannot queue a receipt', function (string $case): void {
    match ($case) {
        'authorization' => $this->checkout->update(['status' => 'authorized', 'paid_at' => null]),
        'test' => $this->order->update(['test_mode' => true]),
        'review' => $this->order->update(['review_required' => true]),
        'other-store' => $this->checkout->update(['snapshot' => ['merchant' => ['store_id' => $this->store->id + 1, 'tenant_id' => $this->tenant->id, 'livemode' => true]]]),
        'email' => $this->order->update(['email_hash' => hash('sha256', 'another@example.test')]),
        'identity' => $this->order->update(['identity_id' => $this->owner->id]),
    };
    $this->emails->paid($this->order);
    expect(($this->pending)())->toHaveCount(0)->and($this->emails->run())->toBe(0);
})->with(['authorization', 'test', 'review', 'other-store', 'email', 'identity']);

test('a refund email requires the successful original refund and reconciled line debit', function (): void {
    $op = Operation::create(['uuid' => (string) Str::uuid(), 'kind' => 'native_refund', 'subject_id' => $this->line->id,
        'status' => 'completed', 'payload' => ['quantity' => 1, 'expected_cents' => 2675],
        'result' => ['id' => 're_fixture', 'status' => 'pending', 'currency' => 'usd', 'amount' => 2675]]);
    $this->emails->refund($this->order, $op);
    $op->update(['result' => [...$op->result, 'status' => 'succeeded']]);
    $this->emails->refund($this->order, $op);
    expect(($this->pending)())->toHaveCount(0);
    $this->line->update(['refunded_quantity' => 1]);
    LedgerEntry::create(['maker_id' => $this->maker->id, 'order_line_id' => $this->line->id, 'source_key' => 'native-refund:re_fixture:'.$this->line->id,
        'kind' => 'refund', 'amount_cents' => -2000]);
    $this->emails->refund($this->order->fresh(), $op);
    $this->emails->refund($this->order->fresh(), $op);
    expect(($this->pending)())->toHaveCount(2)->and($this->emails->run())->toBe(2);
    $messages = $this->transport->messages()->map(fn ($sent) => $sent->getOriginalMessage());
    expect($messages->first()->getSubject())->toContain('Refund confirmed')
        ->and($messages->first()->getTextBody())->toContain('1 × Everyday mug', '$26.75 USD')->not->toContain('Tall vase');
    $laterOwner = Identity::create(['email' => 'later-refund-owner@example.test', 'active' => true]);
    Membership::create(['maker_id' => $this->maker->id, 'identity_id' => $laterOwner->id, 'active' => true, 'role' => 'owner']);
    $this->emails->refund($this->order->fresh(), $op);
    expect(($this->pending)())->toHaveCount(2)->and($this->emails->run())->toBe(0);
});

test('a shipping-only refund queues one buyer and affected maker update with its real amount', function (): void {
    $op = Operation::create(['uuid' => (string) Str::uuid(), 'kind' => 'native_refund', 'subject_id' => $this->line->id,
        'status' => 'completed', 'payload' => ['quantity' => 0, 'shipping_cents' => 600, 'expected_cents' => 600],
        'result' => ['id' => 're_shipping', 'status' => 'succeeded', 'currency' => 'usd', 'amount' => 600]]);
    expect(app(MarketplaceOrders::class)->recordShippingOnlyRefund($this->order, $op))->toBeTrue();
    expect(app(MarketplaceOrders::class)->recordShippingOnlyRefund($this->order->fresh(), $op))->toBeFalse();
    expect(($this->pending)())->toHaveCount(2)->and($this->emails->run())->toBe(2);
    expect($this->transport->messages()->first()->getOriginalMessage()->getTextBody())->toContain('Shipping refund', '$6.00 USD');
});

test('pickup and shipment updates use actual fulfillment and keep pickup codes private', function (): void {
    $this->order->update(['group_key' => 'pickup:1']);
    $this->emails->fulfillment($this->line, 'ready');
    expect(($this->pending)())->toHaveCount(0);
    $this->line->update(['fulfillment_status' => 'ready']);
    $this->emails->fulfillment($this->line, 'ready');
    $this->emails->fulfillment($this->line, 'ready');
    expect(($this->pending)())->toHaveCount(1)->and($this->emails->run())->toBe(1);
    $this->line->update(['fulfillment_status' => 'fulfilled', 'fulfilled_at' => now()]);
    $this->emails->fulfillment($this->line, 'collected');
    expect(($this->pending)())->toHaveCount(2)->and($this->emails->run())->toBe(1);
    $messages = $this->transport->messages()->map(fn ($sent) => $sent->getOriginalMessage());
    $code = app(\App\Services\Marketplace\MarketplaceFulfillment::class)->pickupCode($this->line);
    expect($messages->first()->getSubject())->toContain('Ready for pickup')
        ->and($messages->last()->getSubject())->toContain('Pickup collected');
    foreach ($messages as $message) {
        expect($message->getTextBody())->not->toContain($code, 'Private billing address');
    }
});

test('collection or a full refund retires a queued ready notice before the next dispatch', function (string $change): void {
    $this->order->update(['group_key' => 'pickup:1']);
    $this->line->update(['fulfillment_status' => 'ready']);
    $this->emails->fulfillment($this->line, 'ready');
    $ready = ($this->pending)()->sole();
    if ($change === 'collected') {
        $this->line->update(['fulfillment_status' => 'fulfilled', 'fulfilled_at' => now()]);
        $this->emails->fulfillment($this->line, 'collected');
    } else {
        $this->line->update(['refunded_quantity' => 2]);
    }

    $this->artisan('marketplace:order-emails')->assertSuccessful();
    $this->artisan('marketplace:order-emails')->assertSuccessful();
    $messages = $this->transport->messages();
    expect($messages)->toHaveCount($change === 'collected' ? 1 : 0)
        ->and($ready->fresh()->status)->toBe('superseded')
        ->and($ready->fresh()->result)->not->toHaveKey('attempt');
    if ($change === 'collected') {
        expect($messages->sole()->getOriginalMessage()->getSubject())->toContain('Pickup collected');
    }
})->with(['collected', 'refunded']);

test('a changed pickup needs review instead of sending the stale ready snapshot', function (string $change): void {
    $this->order->update(['group_key' => 'pickup:1']);
    $this->line->update(['fulfillment_status' => 'ready']);
    $this->emails->fulfillment($this->line, 'ready');
    match ($change) {
        'partial refund' => $this->line->update(['refunded_quantity' => 1]),
        'withdrawn' => $this->line->update(['fulfillment_status' => 'unfulfilled']),
        'shipped instead' => $this->order->update(['group_key' => 'shipping']),
    };

    expect($this->emails->run())->toBe(0)->and($this->emails->run())->toBe(0)
        ->and($this->transport->messages())->toHaveCount(0)
        ->and(($this->pending)()->sole()->status)->toBe('held');
})->with(['partial refund', 'withdrawn', 'shipped instead']);

test('carrier delivery needs the matching handoff and confirmed carrier evidence', function (): void {
    $this->line->update(['fulfillment_status' => 'fulfilled', 'fulfilled_at' => now(), 'tracking_number' => 'TEST-PARCEL']);
    $this->emails->shipment($this->order->fresh(), $this->order->lines()->whereKey($this->line->id)->get(), 'same-handoff');
    $this->emails->shipment($this->order->fresh(), $this->order->lines()->whereKey($this->line->id)->get(), 'same-handoff');
    $label = Operation::create(['uuid' => Str::uuid(), 'kind' => MarketplaceLabels::KIND, 'subject_id' => $this->line->id,
        'status' => 'delivered', 'payload' => [], 'result' => ['tracking' => 'TEST-PARCEL', 'status' => 'delivered']]);
    $this->order->update(['fulfillment_details' => ['fedex_tracking' => [$this->line->id => [['number' => 'TEST-PARCEL', 'status' => 'delivered']]]]]);
    $this->emails->delivered($this->order->fresh(), $label);
    expect(($this->pending)())->toHaveCount(1);
    Audit::create(['action' => MarketplaceLabels::DELIVERY_CONFIRMED, 'subject_id' => $label->id]);
    $this->emails->delivered($this->order->fresh(), $label);
    $this->emails->delivered($this->order->fresh(), $label);
    expect(($this->pending)())->toHaveCount(2)->and($this->emails->run())->toBe(2);
    $messages = $this->transport->messages()->map(fn ($sent) => $sent->getOriginalMessage());
    expect($messages->first()->getSubject())->toContain('on its way')->and($messages->last()->getSubject())->toContain('Package delivered');
});

test('removed owners and changed buyer addresses are held before transport without replacing recipients', function (): void {
    $this->emails->paid($this->order);
    Membership::where('maker_id', $this->maker->id)->update(['active' => false]);
    $this->order->update(['customer' => ['email' => 'new@example.test'], 'email_hash' => hash('sha256', 'new@example.test')]);
    expect($this->emails->run())->toBe(1)
        ->and(Operation::where('kind', OrderUpdateEmails::KIND)->where('status', 'held')->count())->toBe(2);
    expect($this->transport->messages()->sole()->getOriginalMessage()->getTo()[0]->getAddress())->toBe($this->otherOwner->email);
});

test('rollback removes unsent snapshots and never causes synchronous mail traffic', function (): void {
    DB::beginTransaction();
    $this->emails->paid($this->order);
    expect(($this->pending)())->toHaveCount(3)->and($this->transport->messages())->toHaveCount(0);
    DB::rollBack();
    expect(($this->pending)())->toHaveCount(0)->and($this->emails->run())->toBe(0);
});

test('uncertain transport outcomes retain one claim and cannot be blindly resent', function (): void {
    $this->emails->paid($this->order);
    $calls = 0;
    Event::listen(MessageSending::class, function () use (&$calls): void {
        $calls++;
        throw new RuntimeException('Simulated ambiguous transport result');
    });
    expect($this->emails->run())->toBe(0)->and($this->emails->run())->toBe(0)
        ->and($calls)->toBe(3)->and($this->transport->messages())->toHaveCount(0)
        ->and(Operation::where('kind', OrderUpdateEmails::KIND)->where('status', 'unknown')->count())->toBe(3);
    $this->artisan('marketplace:order-emails')->assertExitCode(1);
});

test('the original recipient set cannot expand when later reconciliation sees a new maker owner', function (): void {
    $this->emails->paid($this->order);
    $newOwner = Identity::create(['email' => 'later-owner@example.test', 'active' => true]);
    Membership::create(['maker_id' => $this->maker->id, 'identity_id' => $newOwner->id, 'active' => true, 'role' => 'owner']);
    Membership::where('maker_id', $this->maker->id)->where('identity_id', $this->owner->id)->update(['active' => false]);
    $this->emails->paid($this->order);
    $this->emails->paid($this->order->fresh());
    expect(($this->pending)())->toHaveCount(3)
        ->and(($this->pending)()->contains(fn ($row) => $row->payload['to'] === $newOwner->email))->toBeFalse()
        ->and($this->emails->run())->toBe(2);
    expect($this->transport->messages()->contains(fn ($sent) => $sent->getOriginalMessage()->getTo()[0]->getAddress() === $newOwner->email))->toBeFalse();
});

test('later enablement and refunded records cannot generate a historical prepare-order message', function (): void {
    config(['marketplace-mail.order_updates_enabled' => false]);
    $this->emails->paid($this->order);
    config(['marketplace-mail.order_updates_enabled' => true]);
    $this->emails->paid($this->order->fresh());
    $this->line->update(['refunded_quantity' => 1]);
    $this->emails->paid($this->order);
    expect(($this->pending)())->toHaveCount(0)->and($this->emails->run())->toBe(0);
});

test('a pending prepare message is held after its maker item is refunded or fulfilled', function (string $change): void {
    $this->emails->paid($this->order);
    $this->line->update($change === 'refund' ? ['refunded_quantity' => 1] : ['fulfillment_status' => 'fulfilled', 'fulfilled_at' => now()]);
    expect($this->emails->run())->toBe(2)
        ->and(Operation::where('kind', OrderUpdateEmails::KIND)->where('status', 'held')->count())->toBe(1);
    expect($this->transport->messages()->contains(fn ($sent) => $sent->getOriginalMessage()->getTo()[0]->getAddress() === $this->owner->email))->toBeFalse();
})->with(['refund', 'fulfilled']);

test('sender, reply address, transport and store changes hold a frozen unsent message', function (string $change): void {
    $this->emails->paid($this->order);
    match ($change) {
        'from' => config(['marketplace-mail.order_from_address' => 'changed@marketsandmakers.test']),
        'reply' => config(['marketplace-mail.order_reply_to' => 'changed@marketsandmakers.test']),
        'mailer' => config(['mail.default' => 'smtp']),
        'transport' => config(['mail.mailers.array.transport' => 'failover']),
        'tenant' => $this->store->update(['tenant_id' => Tenant::create(['name' => 'Other', 'slug' => 'other'])->id]),
    };
    expect($this->emails->run())->toBe(0)->and($this->transport->messages())->toHaveCount(0)
        ->and(Operation::where('kind', OrderUpdateEmails::KIND)->where('status', 'held')->count())->toBe(3);
    $this->artisan('marketplace:order-emails')->assertExitCode(1);
})->with(['from', 'reply', 'mailer', 'transport', 'tenant']);

test('captured mail uses only the reviewed marketplace sender and reply address', function (): void {
    $this->emails->paid($this->order);
    expect($this->emails->run())->toBe(3);
    foreach ($this->transport->messages() as $sent) {
        $mail = $sent->getOriginalMessage();
        expect($mail->getFrom()[0]->getAddress())->toBe('orders@marketsandmakers.test')
            ->and($mail->getReplyTo()[0]->getAddress())->toBe('help@marketsandmakers.test');
    }
});

test('mail contains both accessible formats and uses a single stable delivery reference with tracking disabled', function (): void {
    $this->emails->paid($this->order);
    $op = ($this->pending)()->first();
    $mail = new MarketplaceOrderUpdateMail($op->uuid, $op->payload);
    expect($mail->headers()->messageId)->toBe($op->uuid.'@marketsandmakers.test')
        ->and($mail->headers()->text['X-SMTPAPI'])->toContain('"enable":0')
        ->and($mail->content()->view)->toBe('emails.marketplace-order-update')
        ->and($mail->content()->text)->toBe('emails.marketplace-order-update-text');
    config(['marketplace-mail.order_updates_enabled' => false]);
    expect($this->emails->run())->toBe(0)->and(Operation::where('kind', OrderUpdateEmails::KIND)->where('status', 'pending')->count())->toBe(3);
});

function marketplaceSendgridMailFixture($test): void
{
    config(['mail.default' => 'sendgrid_fixture', 'mail.mailers.sendgrid_fixture' => [
        'transport' => 'smtp', 'host' => 'smtp.sendgrid.net', 'port' => 587],
        'marketing.messaging.responses.verify_sendgrid_event_signature' => true,
        'marketing.messaging.responses.sendgrid_event_public_key' => 'fixture-public-key',
        'app.url' => 'https://app.theeverbranch.test']);
    Mail::extend('smtp', fn () => new \Illuminate\Mail\Transport\ArrayTransport);
    $test->transport = Mail::mailer('sendgrid_fixture')->getSymfonyTransport();
}

function marketplaceMailEvent(Operation $row, string $kind = 'delivered', array $extra = []): array
{
    return $extra + ['provider' => 'sendgrid', 'event' => $kind, 'email' => $row->payload['to'],
        'timestamp' => $row->result['attempt']['started_at'], 'sg_event_id' => $kind.'-'.$row->id,
        'smtp-id' => '<'.$row->uuid.'@'.$row->payload['host'].'>',
        \App\Services\Marketplace\MarketplaceOrderDeliveryEvidence::ARGUMENT => $row->result['attempt']['reference']];
}

test('signed provider evidence resolves acceptance once and never regresses on older or weaker events', function (): void {
    marketplaceSendgridMailFixture($this);
    $this->emails->paid($this->order);
    expect($this->emails->run())->toBe(3);
    $row = ($this->pending)()->first();
    $events = app(\App\Services\Marketplace\MarketplaceOrderDeliveryEvidence::class);
    foreach (['processed', 'deferred', 'delivered', 'delivered'] as $kind) {
        $events->receive(marketplaceMailEvent($row->fresh(), $kind));
    }
    $events->receive(marketplaceMailEvent($row->fresh(), 'processed', ['sg_event_id' => 'late-processed', 'timestamp' => now()->addSecond()->timestamp]));
    expect($row->fresh()->result['delivery']['kind'])->toBe('delivered')
        ->and(Operation::where('kind', $events::EVENT)->count())->toBe(4)
        ->and($row->fresh()->status)->toBe('sent')->and($this->emails->run())->toBe(0);
    expect($row->result['attempt']['reference'])->not->toContain($row->uuid, $row->payload['to']);
});

test('transactional provider callbacks cannot change a mismatched receipt', function (string $case): void {
    marketplaceSendgridMailFixture($this);
    $this->emails->paid($this->order);
    $this->emails->run();
    $row = ($this->pending)()->first();
    $event = marketplaceMailEvent($row);
    match ($case) {
        'recipient' => $event['email'] = 'different@example.test',
        'reference' => $event['marketplace_order_delivery'] = 'untrusted',
        'timestamp' => $event['timestamp'] = $row->result['attempt']['started_at'] - 1,
        'future' => $event['timestamp'] = now()->addMinutes(6)->timestamp,
        'provider' => $event['provider'] = 'other',
        'message' => $event['smtp-id'] = '<different@example.test>',
        'test_order' => $this->order->update(['test_mode' => true]),
        'tenant' => $this->store->update(['tenant_id' => Tenant::create(['name' => 'Other', 'slug' => 'other'])->id]),
    };
    app(\App\Services\Marketplace\MarketplaceOrderDeliveryEvidence::class)->receive($event);
    expect($row->fresh()->result)->not->toHaveKey('delivery')
        ->and(Operation::where('kind', \App\Services\Marketplace\MarketplaceOrderDeliveryEvidence::EVENT)->count())->toBe(0);
})->with(['recipient', 'reference', 'timestamp', 'future', 'provider', 'message', 'test_order', 'tenant']);

test('hard failures suppress only this marketplace recipient and cannot be cleared by a later delivery replay', function (string $kind): void {
    marketplaceSendgridMailFixture($this);
    $this->emails->paid($this->order);
    $this->emails->run();
    $row = ($this->pending)()->first(fn ($op) => $op->payload['maker'] === null);
    $events = app(\App\Services\Marketplace\MarketplaceOrderDeliveryEvidence::class);
    $events->receive(marketplaceMailEvent($row, $kind));
    $events->receive(marketplaceMailEvent($row->fresh(), $kind));
    $events->receive(marketplaceMailEvent($row->fresh(), 'delivered', ['timestamp' => now()->addSecond()->timestamp]));
    expect($row->fresh()->status)->toBe('suppressed')->and($row->fresh()->result['delivery']['kind'])->toBe($kind)
        ->and(Operation::where('kind', $events::SUPPRESSION)->count())->toBe(1)
        ->and($events->suppressed($row->payload))->toBeTrue()
        ->and($events->suppressed([...$row->payload, 'tenant' => $this->tenant->id + 1]))->toBeFalse()
        ->and($events->suppressed([...$row->payload, 'to' => 'other@example.test']))->toBeFalse();
    $this->order->update(['group_key' => 'pickup:1']);
    $this->line->update(['fulfillment_status' => 'ready']);
    $this->emails->fulfillment($this->line, 'ready');
    expect($this->emails->run())->toBe(0)->and($this->transport->messages())->toHaveCount(3)
        ->and(Operation::where('kind', OrderUpdateEmails::KIND)->where('status', 'held')->count())->toBe(1);
    $this->artisan('marketplace:order-emails')->assertExitCode(1);
})->with(['bounce', 'dropped', 'spamreport']);

test('provider proof is retained when it arrives before the SMTP acknowledgment or a lost response', function (bool $lost): void {
    marketplaceSendgridMailFixture($this);
    Event::listen(MessageSending::class, function ($event) use ($lost): void {
        $row = Operation::where('kind', OrderUpdateEmails::KIND)->where('status', 'sending')->sole();
        app(\App\Services\Marketplace\MarketplaceOrderDeliveryEvidence::class)->receive(marketplaceMailEvent($row));
        if ($lost) {
            throw new RuntimeException('Simulated lost acknowledgment after provider receipt');
        }
    });
    $this->emails->paid($this->order);
    expect($this->emails->run())->toBe(3)->and($this->emails->run())->toBe(0);
    foreach (($this->pending)() as $row) {
        expect($row->status)->toBe('sent')->and($row->result['delivery']['kind'])->toBe('delivered');
    }
})->with([false, true]);

test('delivery evidence is still recorded while new order email is paused', function (): void {
    marketplaceSendgridMailFixture($this);
    $this->emails->paid($this->order);
    $this->emails->run();
    $row = ($this->pending)()->first();
    config(['marketplace-mail.order_updates_enabled' => false]);
    app(\App\Services\Marketplace\MarketplaceOrderDeliveryEvidence::class)->receive(marketplaceMailEvent($row));
    expect($row->fresh()->result['delivery']['kind'])->toBe('delivered');
});

test('the shared webhook isolates authenticated transaction events from all marketing processing', function (): void {
    marketplaceSendgridMailFixture($this);
    $this->emails->paid($this->order);
    $this->emails->run();
    $row = ($this->pending)()->first();
    $signature = Mockery::mock(\App\Services\Marketing\SendGridEventWebhookSignatureVerifier::class);
    $signature->shouldReceive('verify')->once()->andReturn(true);
    $this->app->instance($signature::class, $signature);
    $this->app->instance(\App\Services\Marketing\SendGridEventWebhookSignatureVerifier::class, $signature);
    $tracking = Mockery::mock(\App\Services\Marketing\MarketingEmailDeliveryTrackingService::class);
    $tracking->shouldReceive('handleSendGridEvents')->once()->with([])->andReturn([
        'processed' => 0, 'matched' => 0, 'updated' => 0, 'duplicates' => 0, 'unmatched' => 0]);
    $this->app->instance(\App\Services\Marketing\MarketingEmailDeliveryTrackingService::class, $tracking);
    $this->postJson('https://app.theeverbranch.test/webhooks/sendgrid/events', [marketplaceMailEvent($row, 'bounce')])
        ->assertOk()->assertJsonPath('processed', 0);
    expect($row->fresh()->status)->toBe('suppressed')
        ->and(DB::table('marketing_profiles')->count())->toBe(0)
        ->and(DB::table('marketplace_alert_subscriptions')->count())->toBe(0);
});

test('the shared webhook rejects unsigned order events before changing any notification evidence', function (): void {
    marketplaceSendgridMailFixture($this);
    $this->emails->paid($this->order);
    $this->emails->run();
    $row = ($this->pending)()->first();
    $signature = Mockery::mock(\App\Services\Marketing\SendGridEventWebhookSignatureVerifier::class);
    $signature->shouldReceive('verify')->once()->andReturn(false);
    $this->app->instance(\App\Services\Marketing\SendGridEventWebhookSignatureVerifier::class, $signature);
    $this->postJson('https://app.theeverbranch.test/webhooks/sendgrid/events', [marketplaceMailEvent($row)])->assertForbidden();
    expect($row->fresh()->result)->not->toHaveKey('delivery');
});

function marketplaceLoopbackSmtp($test): array
{
    $capture = tempnam(sys_get_temp_dir(), 'mm-smtp-');
    $process = new \Symfony\Component\Process\Process([PHP_BINARY, base_path('tests/Support/marketplace-smtp-receiver.php'), $capture]);
    $process->setTimeout(20);
    $process->start();
    $port = null;
    $ready = $process->waitUntil(function ($type, $buffer) use (&$port): bool {
        $record = json_decode(trim($buffer), true);
        if ($type === \Symfony\Component\Process\Process::OUT && ($record['host'] ?? null) === '127.0.0.1'
            && ($record['port'] ?? 0) > 0 && $record['port'] < 65536) {
            $port = $record['port'];

            return true;
        }

        return false;
    });
    if (! $ready || ! $port) {
        $process->stop();
        throw new RuntimeException('Local SMTP receiver did not start');
    }
    config(['mail.default' => 'loopback_order_test', 'mail.mailers.loopback_order_test' => [
        'transport' => 'smtp', 'host' => '127.0.0.1', 'port' => $port, 'username' => null, 'password' => null,
        'scheme' => 'smtp', 'timeout' => 4, 'local_domain' => 'loopback.test']]);

    return [$process, $capture, $port];
}

test('the real SMTP transport delivers a complete order receipt and a reply to the captured support address locally', function (): void {
    [$receiver, $capture, $port] = marketplaceLoopbackSmtp($this);
    try {
        $this->emails->paid($this->order);
        expect($this->emails->run())->toBe(3)->and($this->emails->run())->toBe(0);
        $messages = json_decode(file_get_contents($capture), true)['messages'];
        expect($messages)->toHaveCount(3);
        $buyer = collect($messages)->first(fn ($m) => $m['to'] === [$this->buyer->email]);
        expect($buyer['from'])->toBe('orders@marketsandmakers.test')
            ->and($buyer['raw'])->toContain('Reply-To: Markets & Makers <help@marketsandmakers.test>', 'Content-Type: multipart/alternative', 'Everyday mug')
            ->not->toContain('Private billing address');
        preg_match('/^Message-ID:\s*<([^>]+)>/mi', $buyer['raw'], $id);
        expect($id[1] ?? null)->not->toBeNull();
        Mail::mailer('loopback_order_test')->getSymfonyTransport()->stop();
        $reply = (new \Symfony\Component\Mime\Email)->from($this->buyer->email)->to('help@marketsandmakers.test')
            ->subject('Re: Order confirmed')->text('Can I collect Friday?');
        $reply->getHeaders()->addIdHeader('In-Reply-To', $id[1]);
        $reply->getHeaders()->addIdHeader('References', $id[1]);
        (new \Symfony\Component\Mailer\Mailer(new \Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport('127.0.0.1', $port, false)))->send($reply);
        $received = json_decode(file_get_contents($capture), true)['messages'];
        expect($received)->toHaveCount(4)->and($received[3]['to'])->toBe(['help@marketsandmakers.test'])
            ->and($received[3]['raw'])->toContain('In-Reply-To: <'.$id[1].'>', 'Can I collect Friday?');
    } finally {
        Mail::mailer('loopback_order_test')->getSymfonyTransport()->stop();
        $receiver->stop();
        unlink($capture);
    }
});

test('SMTP rejection and an accepted message with a lost acknowledgment never cause a blind resend', function (string $email): void {
    [$receiver, $capture] = marketplaceLoopbackSmtp($this);
    try {
        $this->buyer->update(['email' => $email]);
        $this->order->update(['customer' => ['email' => $email], 'email_hash' => hash('sha256', $email)]);
        $this->emails->paid($this->order);
        expect($this->emails->run())->toBe(2)->and($this->emails->run())->toBe(0);
        $buyer = ($this->pending)()->first(fn ($op) => $op->payload['maker'] === null);
        $result = json_decode(file_get_contents($capture), true);
        expect($buyer->status)->toBe('unknown');
        if ($email === 'suppressed@example.test') {
            expect($result['messages'])->toHaveCount(2)->and($result['rejected'])->toBe([$email]);
        } else {
            expect($result['messages'])->toHaveCount(3)
                ->and(collect($result['messages'])->filter(fn ($m) => $m['to'] === [$email]))->toHaveCount(1);
        }
    } finally {
        Mail::mailer('loopback_order_test')->getSymfonyTransport()->stop();
        $receiver->stop();
        unlink($capture);
    }
})->with(['suppressed@example.test', 'lost-ack@example.test']);

test('a mixed signed callback batch keeps normal marketing events and diverts all order markers', function (): void {
    marketplaceSendgridMailFixture($this);
    $this->emails->paid($this->order);
    $this->emails->run();
    $row = ($this->pending)()->first();
    $signature = Mockery::mock(\App\Services\Marketing\SendGridEventWebhookSignatureVerifier::class);
    $signature->shouldReceive('verify')->once()->andReturn(true);
    $this->app->instance(\App\Services\Marketing\SendGridEventWebhookSignatureVerifier::class, $signature);
    $tracking = Mockery::mock(\App\Services\Marketing\MarketingEmailDeliveryTrackingService::class);
    $tracking->shouldReceive('handleSendGridEvents')->once()->with(Mockery::on(fn ($events) => count($events) === 1
        && collect($events)->sole()['event'] === 'open' && collect($events)->sole()['provider'] === 'sendgrid'))->andReturn([
            'processed' => 1, 'matched' => 0, 'updated' => 0, 'duplicates' => 0, 'unmatched' => 1]);
    $this->app->instance(\App\Services\Marketing\MarketingEmailDeliveryTrackingService::class, $tracking);
    $this->postJson('https://app.theeverbranch.test/webhooks/sendgrid/events', [
        marketplaceMailEvent($row, 'delivered'),
        ['event' => 'open', 'email' => 'marketing@example.test', 'timestamp' => now()->timestamp],
        marketplaceMailEvent($row, 'unsubscribe', ['sg_event_id' => 'unsubscription-is-not-marketing']),
    ])->assertOk()->assertJsonPath('processed', 1);
    expect($row->fresh()->result['delivery']['kind'])->toBe('delivered')
        ->and(Operation::where('kind', \App\Services\Marketplace\MarketplaceOrderDeliveryEvidence::EVENT)->count())->toBe(1);
});

test('a provider rejection that races the SMTP acknowledgment remains suppressed', function (): void {
    marketplaceSendgridMailFixture($this);
    Event::listen(MessageSending::class, function (): void {
        $row = Operation::where('kind', OrderUpdateEmails::KIND)->where('status', 'sending')->sole();
        app(\App\Services\Marketplace\MarketplaceOrderDeliveryEvidence::class)->receive(marketplaceMailEvent($row, 'bounce'));
    });
    $this->emails->paid($this->order);
    expect($this->emails->run())->toBe(0)->and($this->emails->run())->toBe(0)
        ->and(Operation::where('kind', OrderUpdateEmails::KIND)->where('status', 'suppressed')->count())->toBe(3);
    foreach (($this->pending)() as $row) {
        expect($row->result['delivery']['kind'])->toBe('bounce')->and($row->result)->toHaveKey('accepted_at');
    }
});

test('conflicting reuse of a provider event identifier holds review without replacing the original evidence', function (): void {
    marketplaceSendgridMailFixture($this);
    $this->emails->paid($this->order);
    $this->emails->run();
    $row = ($this->pending)()->first();
    $events = app(\App\Services\Marketplace\MarketplaceOrderDeliveryEvidence::class);
    $events->receive(marketplaceMailEvent($row, 'delivered', ['sg_event_id' => 'one-provider-event']));
    $events->receive(marketplaceMailEvent($row, 'bounce', ['sg_event_id' => 'one-provider-event']));
    expect($row->fresh()->status)->toBe('held')->and($row->fresh()->result['delivery']['kind'])->toBe('delivered')
        ->and($row->fresh()->result['reason'])->toBe('conflicting_delivery_event')
        ->and(Operation::where('kind', $events::EVENT)->count())->toBe(1)
        ->and(Operation::where('kind', $events::SUPPRESSION)->count())->toBe(0);
});

test('a paid event pickup queues one timely buyer reminder with current quantities across makers', function (string $change): void {
    config(['marketplace_alerts.pickup_reminders' => true, 'marketplace.market_reminders' => false, 'marketplace.basket_design_preview' => true]);
    $this->travelTo(now()->startOfSecond());
    $consent = app(PickupReminders::class);
    if ($change !== 'no consent') {
        $consent->save($this->buyer, $consent->settings($this->buyer)['revision'], true);
    }
    $start = now()->addDay();
    $market = \App\Models\Marketplace\Market::create(['name' => 'Saturday on Main', 'slug' => 'saturday-on-main', 'address' => 'Main Street, Greenville',
        'starts_at' => $start, 'ends_at' => $start->copy()->addHours(4), 'status' => 'published',
        'timezone' => 'America/New_York', 'created_by' => \App\Models\User::factory()->create()->id]);
    $this->order->update(['group_key' => 'pickup:1']);
    $attendance = app(\App\Services\Marketplace\PaidMarketAttendance::class);
    foreach ([$this->line, $this->otherLine] as $line) {
        \App\Models\Marketplace\EventPickupLine::create(['order_line_id' => $line->id, 'market_id' => $market->id,
            'organizer_assignment_id' => 1, 'organizer_identity_id' => $this->owner->id, 'status' => 'reserved',
            'terms' => ['market' => $market->name], 'reminder_at' => now(), 'resolve_at' => now()->addDays(3)]);
    }
    expect($attendance->identityIds($market->id)->all())->toBe([$this->buyer->id])
        ->and(app(\App\Services\Marketplace\ShopperActivity::class)->plans($this->buyer)->modelKeys())->toBe([$market->id])
        ->and(DB::table('marketplace_market_rsvps')->count())->toBe(0);
    $this->artisan('marketplace:event-pickups')->assertSuccessful();
    $this->artisan('marketplace:event-pickups')->assertSuccessful();
    $queue = ($this->pending)();
    if ($change === 'no consent') {
        expect($queue)->toHaveCount(0)->and($this->emails->run())->toBe(0);

        return;
    }
    expect($queue)->toHaveCount(1)->and($queue->first()->payload['kind'])->toBe('pickup_reminder');
    if ($change !== 'unchanged') {
        match ($change) {
            'refund' => $this->order->lines()->update(['refunded_quantity' => DB::raw('quantity')]),
            'shipping' => $this->line->eventPickup->update(['status' => 'shipping_paid']),
            'review' => $this->order->update(['review_required' => true]),
            'cancelled' => $market->update(['status' => 'draft']),
            'withdrawn' => $consent->save($this->buyer, $consent->settings($this->buyer)['revision'], false),
            'paused' => config(['marketplace_alerts.pickup_reminders' => false]),
            'past' => $this->travel(2)->days(),
        };
        expect($this->emails->run())->toBe(0)->and($this->transport->messages())->toHaveCount(0);
        if (in_array($change, ['refund', 'review'])) {
            expect($attendance->hasPickup($this->buyer->id, $market->id))->toBeFalse();
        }

        return;
    }
    expect($this->emails->run())->toBe(1)->and($this->emails->run())->toBe(0);
    $message = $this->transport->messages()->sole()->getOriginalMessage();
    expect($message->getTo()[0]->getAddress())->toBe($this->buyer->email)
        ->and($message->getSubject())->toContain('Market pickup reminder')
        ->and($message->getHtmlBody())->toContain('Powered by Everbranch', 'Saturday on Main', 'Main Street, Greenville', 'Everyday mug', 'Tall vase', 'View pickup directions')
        ->not->toContain('Private billing address', 'unsubscribe')
        ->and($message->getTextBody())->toContain('Maker & Basket', 'Main Street, Greenville')
        ->and(DB::table('marketplace_alert_subscriptions')->count())->toBe(0);
    Http::assertNothingSent();
})->with(['unchanged', 'refund', 'shipping', 'review', 'cancelled', 'past', 'no consent', 'withdrawn', 'paused']);

test('only reconciled native wallet market pickups can use the reminder and its delivery evidence', function (string $provider, string $change) {
    config(['marketplace_alerts.pickup_reminders' => true, 'marketplace.paypal_live_merchant_id' => 'PILOTMERCHANT']);
    $consent = app(PickupReminders::class);
    $consent->save($this->buyer, $consent->settings($this->buyer)['revision'], true);
    marketplaceSendgridMailFixture($this);
    $this->travelTo(now()->startOfSecond());
    $actor = \App\Models\User::factory()->create();
    $market = \App\Models\Marketplace\Market::create(['name' => 'Saturday on Main', 'slug' => 'main', 'address' => 'Main Street',
        'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHours(4), 'status' => 'published',
        'timezone' => 'America/New_York', 'created_by' => $actor->id]);
    $pickup = \App\Models\Marketplace\EventPickupLine::create(['order_line_id' => $this->line->id, 'market_id' => $market->id,
        'organizer_assignment_id' => 1, 'organizer_identity_id' => $this->owner->id, 'status' => 'reserved',
        'terms' => ['market' => $market->name], 'reminder_at' => now(), 'resolve_at' => now()->addDays(3)]);
    $snapshot = $this->checkout->snapshot;
    $connectionId = null;
    if ($provider === 'paypal') {
        $snapshot['paypal'] = ['environment' => 'live', 'store_id' => $this->store->id, 'tenant_id' => $this->tenant->id, 'merchant_id' => 'PILOTMERCHANT'];
        $reference = 'PAYPALFIXTURE';
    } else {
        $connectionId = \App\Models\Marketplace\Connection::create(['uuid' => Str::uuid(), 'shop_domain' => 'wallet.example.test',
            'shop_gid' => 'gid://shopify/Shop/1', 'publication_gid' => 'wallet', 'test_mode' => false, 'verified_at' => now(),
            'created_by' => $actor->id, 'credentials' => []])->id;
        $this->store->update(['settings' => ['wallet_connection_id' => $connectionId]]);
        $reference = 'gid://shopify/Order/12';
    }
    $common = ['provider' => $provider, 'identity_id' => $this->buyer->id, 'connection_id' => $connectionId, 'group_key' => 'pickup:1'];
    $this->checkout->update($common + ['snapshot' => $snapshot, 'provider_payment_ref' => $provider === 'paypal' ? 'CAPTUREFIXTURE' : $reference,
        'provider_session_ref' => $provider === 'paypal' ? $reference : 'wallet-fixture', 'provider_order_gid' => $provider === 'shop_pay' ? $reference : null]);
    $this->order->update($common + ['provider_order_gid' => $reference]);
    $this->emails->paid($this->order);
    expect(($this->pending)())->toBeEmpty();
    $this->emails->marketPickup($pickup);
    $this->emails->marketPickup($pickup);
    $row = ($this->pending)()->sole();
    expect($row->payload['kind'])->toBe('pickup_reminder')->and($row->payload['payment_provider'])->toBe($provider);
    if ($change !== 'unchanged') {
        match ($change) {
            'account' => $provider === 'paypal' ? config(['marketplace.paypal_live_merchant_id' => 'OTHER']) : $this->store->update(['settings' => ['wallet_connection_id' => $connectionId + 1]]),
            'payment' => $this->order->update(['provider_order_gid' => 'another-order']),
            'test' => $this->order->update(['test_mode' => true]),
            'buyer' => $this->checkout->update(['identity_id' => $this->owner->id]),
            'scope' => $this->checkout->update(['snapshot' => [...$snapshot, 'merchant' => [...$snapshot['merchant'], 'tenant_id' => $this->tenant->id + 1]]]),
        };
        expect($this->emails->run())->toBe(0)->and($this->transport->messages())->toHaveCount(0);
    } else {
        expect($this->emails->run())->toBe(1)->and($this->emails->run())->toBe(0);
        $message = $this->transport->messages()->sole()->getOriginalMessage();
        expect($message->getTo()[0]->getAddress())->toBe($this->buyer->email)->and($message->getSubject())->toContain('Market pickup reminder');
        app(\App\Services\Marketplace\MarketplaceOrderDeliveryEvidence::class)->receive(marketplaceMailEvent($row->fresh()));
        expect($row->fresh()->result['delivery']['kind'])->toBe('delivered');
    }
    Http::assertNothingSent();
})->with(['paypal', 'shop_pay'])->with(['unchanged', 'account', 'test', 'payment', 'buyer', 'scope']);
