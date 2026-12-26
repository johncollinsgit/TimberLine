<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketCall;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\User;
use App\Services\Marketplace\BoothCancellation;
use App\Services\Marketplace\CoordinatorAccess;
use App\Services\Marketplace\MarketApplications;
use App\Services\Marketplace\MarketSeries;
use App\Services\Marketplace\VendorDesk;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->admin = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    config(['marketplace.enabled' => true, 'marketplace.checkout_provider' => 'shopify', 'marketplace.host' => 'marketsandmakers.test',
        'app.url' => 'https://app.theeverbranch.test', 'marketplace.operator_user_ids' => [$this->admin->id]]);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => str_starts_with((string) $route->getName(), 'marketplace.public.') ? 0 : 1) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->withoutVite();
    $this->ops = 'https://app.theeverbranch.test/marketplace/operations';
    $this->team = $this->ops.'/series';
    $this->site = 'https://marketsandmakers.test/organizer';
    $this->saturday = Identity::create(['active' => true, 'email' => 'saturday@example.test']);
    $this->helper = Identity::create(['active' => true, 'email' => 'helper@example.test']);
    $this->director = Identity::create(['active' => true, 'email' => 'director@example.test']);
    $this->event = fn (int $day) => Market::create(['name' => 'Cedar Grove Market', 'slug' => 'cedar-grove-'.$day,
        'status' => 'published', 'address' => 'Cedar Grove Park, SC', 'timezone' => 'America/New_York',
        'starts_at' => now()->addDays($day), 'ends_at' => now()->addDays($day)->addHours(5), 'created_by' => $this->admin->id]);
    $this->first = ($this->event)(4);
    $this->second = ($this->event)(11);
    $this->other = ($this->event)(7);
    $this->access = app(CoordinatorAccess::class);
    $this->settings = app(MarketSeries::class);
    $this->desk = app(VendorDesk::class);
    $this->cancellations = app(BoothCancellation::class);
    $this->org = $this->access->group($this->admin, 'Cedar Grove');
    $this->series = $this->access->group($this->admin, 'Saturdays', $this->org->id);
    $this->night = $this->access->group($this->admin, 'Night markets', $this->org->id);
    $this->policyPage = $this->site.'/markets/'.$this->first->id.'/policies';
    $this->offer = function (Market $event, string $amount, Maker $maker) {
        $event->makers()->attach($maker->id, ['status' => 'invited']);

        return $this->desk->invite($event->id, $this->saturday, ['maker_id' => $maker->id, 'fee' => $amount,
            'revision' => $this->desk->settings($event->id)['revision']]);
    };
    $this->cancel = function (Market $event) {
        $event->update(['status' => 'cancelled']);
        $this->cancellations->record($event);
    };
    $this->setPolicy = function (string $field, string $value, bool $series = true) {
        $version = $this->settings->editor($this->saturday, $this->first, $series)['version'];
        $this->settings->save($this->saturday, $this->first->id, $series, $field, $value, false, $version);
    };
});

it('requires administrator approval, grants future dates by explicit scope and revokes without dropping independent access', function () {
    $this->actingAs(User::factory()->create())->get($this->team)->assertForbidden();
    $this->post($this->team, ['action' => 'organization', 'name' => 'Unauthorized'])->assertForbidden();
    $this->actingAs($this->admin)->get($this->team)->assertOk()->assertSee('Cedar Grove · Saturdays');
    $this->post($this->team, ['action' => 'attach', 'series' => $this->series->id, 'dates' => [$this->first->id]])->assertRedirect()->assertSessionHasNoErrors();
    $this->post($this->team, ['action' => 'attach', 'series' => $this->night->id, 'dates' => [$this->other->id]])->assertRedirect();
    $this->post($this->team, ['action' => 'attach', 'series' => $this->night->id, 'dates' => [$this->first->id]])->assertConflict();
    $this->postJson($this->team, ['action' => 'grant', 'scope' => 'organization:0', 'email' => $this->helper->email])->assertUnprocessable();
    $this->postJson($this->team, ['action' => 'grant', 'scope' => 'series:'.$this->org->id, 'email' => $this->helper->email])->assertNotFound();
    $this->post($this->team, ['action' => 'grant', 'scope' => 'date:'.$this->first->id, 'email' => $this->helper->email])->assertRedirect();
    $this->post($this->team, ['action' => 'grant', 'scope' => 'series:'.$this->series->id, 'email' => $this->saturday->email, 'cancel' => '1'])->assertRedirect();
    $this->post($this->team, ['action' => 'grant', 'scope' => 'organization:'.$this->org->id, 'email' => $this->director->email])->assertRedirect();
    $this->get($this->team)->assertOk()->assertSee('saturday@example.test')->assertSee('Can cancel');
    $this->post($this->ops.'/markets', ['name' => 'Another Saturday', 'address' => 'Cedar Grove Park', 'kind' => 'market',
        'status' => 'draft', 'timezone' => 'America/New_York', 'starts_at' => now()->addDays(18)->format('Y-m-d').'T10:00',
        'ends_at' => now()->addDays(18)->format('Y-m-d').'T13:00', 'series_id' => $this->series->id])->assertRedirect()->assertSessionHasNoErrors();
    $later = Market::where('name', 'Another Saturday')->sole();
    $owned = fn ($member) => MarketOrganizer::where('status', 'approved')->where('identity_id', $member->id)->orderBy('market_id')->pluck('market_id')->all();
    expect($owned($this->director))->toBe([$this->first->id, $this->other->id, $later->id])
        ->and($owned($this->saturday))->toBe([$this->first->id, $later->id])->and($owned($this->helper))->toBe([$this->first->id])
        ->and($this->settings->canCancel($this->saturday, $later))->toBeTrue()
        ->and($this->settings->canCancel($this->director, $later))->toBeFalse()
        ->and($this->settings->canCancel($this->saturday, $this->other))->toBeFalse();
    $this->access->assign($this->admin, $this->saturday->id, 'date:'.$later->id, false);
    $grant = Operation::where('kind', CoordinatorAccess::GRANT)->where('subject_id', $this->saturday->id)->oldest('id')->first();
    $this->post($this->team, ['action' => 'revoke', 'grant' => $grant->id])->assertRedirect();
    expect($owned($this->saturday))->toBe([$later->id])->and($this->settings->canCancel($this->saturday, $later))->toBeFalse();
    $this->withSession(['marketplace_identity' => $this->saturday->id])->get($this->policyPage)->assertNotFound();
    $this->get($this->site.'/markets/'.$later->id.'/policies')->assertOk()->assertDontSee('Series defaults');
});

it('protects legacy claims, date overrides, historic and unrelated events, and rejects stale or unauthorized edits', function () {
    $legacy = MarketOrganizer::create(['identity_id' => $this->saturday->id, 'market_id' => $this->first->id,
        'requested_name' => 'Cedar Grove Market', 'status' => 'approved']);
    $this->access->attach($this->admin, $this->series->id, [$this->first->id, $this->second->id]);
    $this->withSession(['marketplace_identity' => $this->saturday->id])->get($this->policyPage.'?scope=series')->assertForbidden();
    $this->access->assign($this->admin, $this->saturday->id, 'series:'.$this->series->id, false);
    $this->get($this->policyPage.'?scope=series')->assertOk()->assertSee('2 upcoming dates');
    $version = $this->settings->editor($this->saturday, $this->first, true)['version'];
    $payload = ['action' => 'save', 'scope' => 'series', 'field' => 'weather', 'value' => 'Rain or shine.', 'version' => $version];
    $this->post($this->policyPage, $payload)->assertRedirect()->assertSessionHasNoErrors();
    $this->postJson($this->policyPage, $payload)->assertUnprocessable()->assertJsonValidationErrors('version');
    ($this->setPolicy)('weather', 'Holiday date policy.', false);
    ($this->setPolicy)('weather', 'Check in at the pavilion.');
    expect($this->settings->settings($this->first)['weather'])->toBe('Holiday date policy.')
        ->and($this->settings->settings($this->second)['weather'])->toBe('Check in at the pavilion.')
        ->and($this->settings->settings($this->other)['weather'])->toBeNull();
    $page = $this->get($this->policyPage)->assertOk()->assertSee('Use series policy');
    preg_match('/name="version" value="([a-f0-9]+)"/', $page->getContent(), $version);
    $this->post($this->policyPage, ['scope' => 'date', 'field' => 'weather', 'action' => 'inherit', 'version' => $version[1]])->assertRedirect();
    expect($this->settings->settings($this->first)['weather'])->toBe('Check in at the pavilion.');
    $this->first->update(['starts_at' => now()->subDays(2), 'ends_at' => now()->subDay()]);
    $this->settings->appendFaq($this->saturday, $this->second, true, 'Use gate B.');
    $this->settings->appendFaq($this->saturday, $this->second, true, 'Use gate B.');
    expect($this->settings->settings($this->second)['vendor_faq'])->toBe('Use gate B.')
        ->and($this->settings->settings($this->second)['faq'])->toBeNull()
        ->and($this->settings->settings($this->first)['vendor_faq'])->toBeNull();
    $this->access->assign($this->admin, $this->saturday->id, 'series:'.$this->series->id, false, true);
    expect($legacy->fresh()->status)->toBe('approved')->and($this->settings->canManageSeries($this->saturday, $this->second))->toBeFalse();
});

it('applies forms and fees to new offers, never opens applications or overwrites direct date edits', function () {
    $this->access->attach($this->admin, $this->series->id, [$this->first->id]);
    $this->access->assign($this->admin, $this->saturday->id, 'series:'.$this->series->id, false);
    ($this->setPolicy)('questions', "Which craft?\nNeed power?");
    ($this->setPolicy)('fee', '25.5');
    ($this->setPolicy)('setup', 'Unload before 8.');
    ($this->setPolicy)('booth_policy', 'Full refund if the event is canceled.');
    $this->access->attach($this->admin, $this->series->id, [$this->second->id]);
    $call = MarketCall::findOrFail($this->second->id);
    expect($call->details['question'])->toBe('Which craft?')->and($call->details['extra_questions'])->toBe(['Need power?'])
        ->and($call->mode)->toBe('listing')->and($call->details['fee'])->toBe('$25.50')
        ->and(app(VendorDesk::class)->settings($this->second->id)['fee_cents'])->toBe(2550);
    app(MarketApplications::class)->configure($this->second->id, $this->saturday, ['revision' => $call->revision,
        'mode' => 'hosted', 'question' => 'Special question?', 'fee' => '$45 for a larger space.']);
    ($this->setPolicy)('questions', 'Need water?');
    ($this->setPolicy)('fee', '60');
    expect($call->fresh()->details['question'])->toBe('Special question?')
        ->and($call->fresh()->details['fee'])->toBe('$45 for a larger space.')
        ->and($call->fresh()->details['booth_policy'])->toBe('Full refund if the event is canceled.')
        ->and($call->fresh()->details['setup'])->toBe('Unload before 8.')
        ->and(MarketCall::findOrFail($this->first->id)->details['fee'])->toBe('$60.00');
});

it('freezes accepted terms, limits credits to the same maker and organization, prevents duplicate use and restores credit on a second cancellation', function () {
    $this->access->attach($this->admin, $this->series->id, [$this->first->id, $this->second->id]);
    $this->access->assign($this->admin, $this->saturday->id, 'series:'.$this->series->id, false);
    $this->access->assign($this->admin, $this->saturday->id, 'date:'.$this->other->id, false);
    ($this->setPolicy)('booth_policy', BoothCancellation::TEMPLATES['credit']);
    $maker = Maker::create(['name' => 'Pine Pottery', 'slug' => 'pine', 'city' => 'Easley', 'status' => 'approved', 'story' => 'Stoneware']);
    Membership::create(['maker_id' => $maker->id, 'identity_id' => $this->helper->id, 'role' => 'owner', 'active' => true]);
    $original = ($this->offer)($this->first, '75.00', $maker);
    $payment = ['revision' => 1, 'method' => 'cash', 'action' => 'payment', 'amount' => '75.00'];
    $url = $this->site.'/markets/'.$this->first->id.'/vendors';
    $this->withSession(['marketplace_identity' => $this->saturday->id])->postJson($url.'/'.$original->id, $payment)->assertConflict();
    $this->withSession(['marketplace_identity' => $this->helper->id])->get($original->privateUrl())->assertOk()->assertSee(BoothCancellation::TEMPLATES['credit']);
    $accept = ['action' => 'accept', 'revision' => 1, 'agreement' => '1'];
    $this->postJson($original->privateUrl(), [...$accept, 'agreement' => false])->assertUnprocessable();
    $this->post($original->privateUrl(), $accept)->assertRedirect()->assertSessionHasNoErrors();
    $this->desk->update($this->first->id, $original->id, $this->saturday, [...$payment, 'revision' => 2]);
    ($this->setPolicy)('booth_policy', BoothCancellation::TEMPLATES['refund']);
    ($this->cancel)($this->first);
    $this->cancellations->record($this->first);
    $credit = Operation::where('kind', BoothCancellation::KIND)->sole();
    expect($credit->status)->toBe('credit')->and($credit->payload['remaining'])->toBe(7500)
        ->and($credit->payload['agreement']['revision'])->toBe(1);
    $this->get($original->privateUrl())->assertOk()->assertSee('Booth credit')->assertSee('$75.00');
    $this->withSession(['marketplace_identity' => $this->director->id])->get($original->privateUrl())->assertNotFound();
    $this->withSession(['marketplace_identity' => $this->saturday->id])->get($url)->assertOk()->assertSee('Booth credit');
    $otherOffer = ($this->offer)($this->other, '50', $maker);
    $next = ($this->offer)($this->second, '50', $maker);
    $this->withSession(['marketplace_identity' => $this->helper->id])->post($otherOffer->privateUrl(), $accept)->assertRedirect();
    $this->post($next->privateUrl(), $accept)->assertRedirect();
    $apply = ['action' => 'credit', 'credit' => $credit->id, 'amount' => 5000, 'revision' => 2];
    $this->postJson($otherOffer->privateUrl(), $apply)->assertForbidden();
    $this->get($next->privateUrl())->assertOk()->assertSee('Apply $50.00 credit');
    $this->post($next->privateUrl(), $apply)->assertRedirect()->assertSessionHasNoErrors();
    $this->postJson($next->privateUrl(), $apply)->assertConflict();
    expect($credit->fresh()->payload['remaining'])->toBe(2500)->and($credit->fresh()->payload['used'])->toBe(5000)
        ->and($next->fresh()->status)->toBe('confirmed')->and($next->fresh()->paid_cents)->toBe(0)
        ->and($next->fresh()->balanceCents())->toBe(0)->and($next->fresh()->paymentStatus())->toBe('Credited');
    ($this->cancel)($this->second);
    $this->cancellations->record($this->second);
    expect($credit->fresh()->payload['remaining'])->toBe(7500)->and($credit->fresh()->payload['used'])->toBe(0);
});

it('keeps external refunds separate from credits and requires an explicit original-method record', function () {
    $this->access->assign($this->admin, $this->saturday->id, 'date:'.$this->first->id, false);
    ($this->setPolicy)('booth_policy', BoothCancellation::TEMPLATES['refund'], false);
    $vendor = $this->desk->invite($this->first->id, $this->saturday, ['name' => 'Soap stand', 'contact_email' => 'guest@example.test', 'fee' => '75.00', 'revision' => 0]);
    $this->post($vendor->privateUrl(), ['action' => 'accept', 'revision' => 1, 'agreement' => '1'])->assertRedirect();
    $this->desk->update($this->first->id, $vendor->id, $this->saturday, ['revision' => 2, 'method' => 'cash', 'action' => 'payment', 'amount' => '75.00']);
    ($this->cancel)($this->first);
    $balance = Operation::where('kind', BoothCancellation::KIND)->sole();
    $this->get($vendor->privateUrl())->assertOk()->assertSee('Refund owed')->assertSee('$75.00');
    $this->get(strtok($vendor->privateUrl(), '?'))->assertNotFound();
    $url = $this->site.'/markets/'.$this->first->id.'/vendors/'.$vendor->id.'/refunded';
    $form = ['method' => 'cash', 'revision' => 3, 'reference' => 'R-123', 'confirmed' => '1'];
    $this->withSession(['marketplace_identity' => $this->helper->id])->postJson($url, $form)->assertNotFound();
    $this->withSession(['marketplace_identity' => $this->saturday->id])->postJson($url, [...$form, 'confirmed' => false])->assertUnprocessable();
    $this->postJson($url, [...$form, 'method' => 'check'])->assertConflict();
    $this->post($url, $form)->assertRedirect()->assertSessionHasNoErrors();
    $this->postJson($url, $form)->assertConflict();
    expect($balance->fresh()->status)->toBe('settled')->and($balance->fresh()->payload['remaining'])->toBe(0)
        ->and($balance->fresh()->payload['refunded'])->toBe(7500)->and($vendor->fresh()->paid_cents)->toBe(0);
    $this->get($vendor->privateUrl())->assertOk()->assertSee('Refund recorded');
});
