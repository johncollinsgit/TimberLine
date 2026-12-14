<?php

use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\InventoryLevel;
use App\Models\Marketplace\LedgerEntry;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\User;
use App\Services\Marketplace\PilotPolicy;
use App\Services\Marketplace\WholesalePartnership;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->owner = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    config(['marketplace.enabled' => true, 'marketplace.host' => 'maker.test', 'marketplace.checkout_provider' => 'shopify',
        'marketplace.operator_user_ids' => [$this->owner->id], 'app.url' => 'https://hq.test']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach ([true, false] as $public) {
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with((string) $route->getName(), 'marketplace.public.') === $public) {
                $routes->add($route);
            }
        }
    }
    Route::setRoutes($routes);
    $this->withoutVite();
    Http::preventStrayRequests();
    $this->shop = Maker::create(['slug' => 'orchard', 'name' => 'Orchard', 'city' => 'Greenville', 'status' => 'approved', 'story' => 'Handmade goods']);
    $this->supplier = Identity::create(['email' => 'owner@example.test', 'active' => true]);
    Membership::create(['maker_id' => $this->shop->id, 'identity_id' => $this->supplier->id, 'role' => 'owner', 'active' => true]);
    $this->makerUrl = 'https://maker.test/maker/'.$this->shop->id.'/wholesale';
    $this->hq = 'https://hq.test/marketplace/operations/wholesale';
    $this->update = $this->hq.'/'.$this->shop->id;
    $this->quote = ['action' => 'quote', 'revision' => 2, 'ship_days' => 3, 'terms' => 'Ground freight. Net 30. Returns within 14 days.',
        'lines' => [['sku' => 'P-8', 'name' => 'Pine 8 oz', 'cost' => '12.00', 'freight' => '2.00', 'stock' => 3],
            ['sku' => 'P-16', 'name' => 'Pine 16 oz', 'cost' => '18.50', 'freight' => '1.50', 'stock' => 8]]];
    $this->offer = ['action' => 'price', 'revision' => 3, 'minimum_bps' => 2000, 'retail' => ['17.50', '29.99'], 'accept' => 1];
});

test('the two private roles approve exact variant prices and rehearse fulfillment without stacking a commission or creating a real order', function () {
    $this->get($this->makerUrl)->assertForbidden();
    $this->actingAs(User::factory()->create())->get($this->hq)->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->supplier->id])->get($this->makerUrl)->assertOk()->assertSee('Request an invitation');
    $this->post($this->makerUrl, [...$this->quote, 'revision' => 0])->assertConflict();
    $this->post($this->makerUrl, ['action' => 'invite', 'revision' => 0])->assertForbidden();
    $this->post($this->makerUrl, ['action' => 'request', 'revision' => 0])->assertRedirect();
    $this->actingAs($this->owner)->get($this->hq)->assertOk()->assertSee('Interest received');
    $this->post($this->update, ['action' => 'invite', 'revision' => 1])->assertRedirect();
    $this->get($this->makerUrl)->assertOk()->assertSee('Quote a product');
    $this->post($this->makerUrl, $this->quote)->assertSessionHasNoErrors()->assertRedirect();
    $this->post($this->makerUrl, $this->quote)->assertConflict();
    $this->get($this->hq.'?maker='.$this->shop->id)->assertOk()->assertSee('Pine 8 oz')->assertSee('Pine 16 oz')->assertSee('$12.00');
    $this->post($this->update, [...$this->offer, 'retail' => ['17.49', '29.99']])->assertSessionHasErrors('retail.0');
    $this->post($this->update, $this->offer)->assertSessionHasNoErrors()->assertRedirect();
    $this->get($this->makerUrl)->assertOk()->assertSee('$17.50')->assertSee('Approve agreement');
    $this->post($this->makerUrl, ['action' => 'approve', 'revision' => 4, 'accept' => 1])->assertSessionHasNoErrors()->assertRedirect();
    $agreement = Operation::where('kind', 'mm_wholesale_terms')->sole();
    expect($agreement->payload['commission_cents'])->toBe(0)
        ->and($agreement->payload['lines'][0])->toMatchArray(['stock' => 3, 'cost' => 1200, 'freight' => 200, 'retail' => 1750, 'margin' => 350, 'margin_bps' => 2000])
        ->and($agreement->payload['lines'][1]['margin'])->toBe(999)
        ->and($agreement->getRawOriginal('payload'))->not->toContain('Pine 8 oz');
    $this->post($this->update, [...$this->offer, 'revision' => 5])->assertConflict();
    $this->post($this->update, ['action' => 'sample', 'revision' => 5, 'line' => 0, 'units' => 4])->assertUnprocessable();
    $this->post($this->update, ['action' => 'sample', 'revision' => 5, 'line' => 0, 'units' => 2])->assertRedirect();
    $this->get($this->makerUrl)->assertOk()->assertSee('Simulate shipment')->assertSee('$28.00');
    $this->post($this->makerUrl, ['action' => 'ship', 'revision' => 6])->assertRedirect();
    $this->post($this->update, ['action' => 'received', 'revision' => 7])->assertRedirect();
    $this->get($this->hq.'?maker='.$this->shop->id)->assertOk()->assertSee('Rehearsal complete')->assertSee('$7.00');
    expect(WholesalePartnership::queue()->sole()->status)->toBe('rehearsed')
        ->and($agreement->fresh()->payload)->toBe($agreement->payload)
        ->and(Listing::count() + Checkout::count() + Order::count())->toBe(0);
    $other = Identity::create(['email' => 'other@example.test', 'active' => true]);
    $this->withSession(['marketplace_identity' => $other->id])->get($this->makerUrl)->assertForbidden();
    Http::assertNothingSent();
});

test('practice cancellations, shipment and disputed credits preserve the signed quote and never move money or inventory', function (string $reason) {
    $hqPage = $this->hq.'?maker='.$this->shop->id;
    $this->actingAs($this->owner)->post($this->update, ['action' => 'invite', 'revision' => 0])->assertRedirect();
    $this->withSession(['marketplace_identity' => $this->supplier->id])->post($this->makerUrl, [...$this->quote, 'revision' => 1])->assertRedirect();
    $this->post($this->update, [...$this->offer, 'revision' => 2])->assertRedirect();
    $this->post($this->makerUrl, ['action' => 'approve', 'revision' => 3, 'accept' => 1])->assertRedirect();
    $terms = Operation::where('kind', 'mm_wholesale_terms')->sole();
    $start = ['action' => 'sample', 'line' => 0, 'units' => 2, 'supplier_cents' => 1, 'commission_cents' => 1000];
    $this->post($this->makerUrl, [...$start, 'revision' => 4])->assertForbidden();
    $this->post($this->update, [...$start, 'revision' => 4])->assertRedirect();
    $this->get($this->makerUrl)->assertOk()->assertSee('Cancel practice order');
    $this->post($this->makerUrl, ['action' => 'cancel', 'revision' => 5])->assertRedirect();
    $this->post($this->makerUrl, ['action' => 'ship', 'revision' => 5])->assertConflict();
    $this->get($hqPage)->assertOk()->assertSee('Practice order cancelled')->assertSee('Start practice order');
    $cancelled = Operation::where('kind', 'mm_wholesale_practice')->sole();
    expect($cancelled->payload['sample']['result'])->toBe(['retail_cents' => 0, 'supplier_cents' => 0, 'margin_cents' => 0, 'commission_cents' => 0]);
    $this->post($this->update, [...$start, 'revision' => 6])->assertRedirect();
    $this->post($this->makerUrl, ['action' => 'ship', 'revision' => 7, 'tracking' => 'external'])->assertRedirect();
    $this->get($hqPage)->assertOk()->assertSee('PRACTICE-'.$terms->id.'-7')->assertSee('Confirm practice delivery');
    $this->post($this->update, ['action' => 'cancel', 'revision' => 8])->assertConflict();
    $this->post($this->update, ['action' => 'received', 'revision' => 8])->assertRedirect();
    $this->get($hqPage)->assertOk()->assertSee('Practice a return or damage claim');
    $issue = ['action' => 'issue', 'reason' => $reason, 'revision' => 9, 'affected' => 1, 'customer_refund' => '17.50', 'supplier_credit' => '14.00'];
    $this->post($this->update, [...$issue, 'affected' => 3])->assertSessionHasErrors('affected');
    $this->post($this->update, [...$issue, 'supplier_credit' => '14.01'])->assertSessionHasErrors('affected');
    $this->post($this->update, [...$issue, 'customer_refund' => '17.51'])->assertSessionHasErrors('affected');
    $this->post($this->update, $issue)->assertRedirect()->assertSessionHasNoErrors();
    $this->get($this->makerUrl)->assertOk()->assertSee('Approve practice credit')->assertDontSee('gross margin');
    $this->post($this->update, ['action' => 'settle', 'revision' => 10, 'accept' => 1])->assertConflict();
    $this->post($this->update, ['action' => 'approve_credit', 'revision' => 10, 'accept' => 1])->assertForbidden();
    $this->post($this->makerUrl, ['action' => 'revise_credit', 'revision' => 10])->assertRedirect();
    $this->post($this->update, [...$issue, 'revision' => 11, 'supplier_credit' => '12.00'])->assertRedirect();
    $this->post($this->makerUrl, ['action' => 'approve_credit', 'revision' => 10, 'accept' => 1])->assertConflict();
    $this->post($this->makerUrl, ['action' => 'approve_credit', 'revision' => 12, 'accept' => 1])->assertRedirect();
    $this->get($hqPage)->assertOk()->assertSee('Supplier $16.00')->assertSee('Margin $1.50');
    $settle = ['action' => 'settle', 'revision' => 13, 'accept' => 1];
    $this->post($this->makerUrl, $settle)->assertForbidden();
    $this->post($this->update, $settle)->assertRedirect();
    $this->post($this->update, $settle)->assertConflict();
    $this->get($hqPage)->assertOk()->assertSee('Practice settlement complete');
    $this->post($this->update, ['action' => 'close', 'revision' => 14])->assertRedirect();
    $finished = Operation::where('kind', 'mm_wholesale_practice')->where('status', 'settled')->sole();
    expect($finished->payload['agreement_id'])->toBe($terms->id)
        ->and($finished->payload['sample'])->toMatchArray(['retail_cents' => 3500, 'freight_cents' => 400, 'supplier_cents' => 2800, 'margin_cents' => 700])
        ->and($finished->payload['sample']['result'])->toBe(['retail_cents' => 1750, 'supplier_cents' => 1600, 'margin_cents' => 150, 'commission_cents' => 0])
        ->and($terms->fresh()->payload)->toBe($terms->payload)
        ->and(Operation::where('kind', 'mm_wholesale_practice')->count())->toBe(2)
        ->and(Listing::count() + Checkout::count() + Order::count() + InventoryLevel::count() + LedgerEntry::count())->toBe(0);
    Http::assertNothingSent();
})->with(['damage', 'return']);

test('supplier edits invalidate approval and a changed floor requires fresh review', function () {
    $this->actingAs($this->owner)->post($this->update, ['action' => 'invite', 'revision' => 0])->assertRedirect();
    $this->withSession(['marketplace_identity' => $this->supplier->id])->post($this->makerUrl, [...$this->quote, 'revision' => 1])->assertRedirect();
    $this->post($this->update, [...$this->offer, 'revision' => 2])->assertSessionHasNoErrors();
    PilotPolicy::publish(['margin_bps' => 3000], 1, $this->owner);
    $this->post($this->makerUrl, ['action' => 'approve', 'revision' => 3, 'accept' => 1])->assertConflict();
    $this->post($this->makerUrl, [...$this->quote, 'revision' => 3])->assertSessionHasNoErrors();
    expect(WholesalePartnership::queue()->sole()->payload)->not->toHaveKey('operator_approval');
    $this->post($this->makerUrl, ['action' => 'approve', 'revision' => 4, 'accept' => 1])->assertConflict();
    $this->post($this->update, [...$this->offer, 'revision' => 4, 'minimum_bps' => 3000])->assertSessionHasErrors('retail.0');
    expect(Operation::where('kind', 'mm_wholesale_terms')->exists())->toBeFalse();
});
