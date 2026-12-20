<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketCall;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Membership;
use App\Models\User;
use App\Services\Marketplace\MakerProfile;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->withoutVite();
    Http::preventStrayRequests();
    config(['marketplace.enabled' => true, 'marketplace.host' => 'marketsandmakers.test',
        'marketplace.checkout_provider' => 'shopify', 'app.url' => 'https://app.theeverbranch.test']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => str_starts_with((string) $route->getName(), 'marketplace.public.') ? 0 : 1) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->owner = Identity::create(['email' => 'plan@example.test', 'active' => true]);
    $this->shop = Maker::create(['name' => 'Maple Studio', 'slug' => 'maple-studio', 'status' => 'approved', 'city' => 'Easley',
        'story' => 'Prints', 'private_details' => ['bring_category' => 'Engravings']]);
    $this->membership = Membership::create(['identity_id' => $this->owner->id, 'maker_id' => $this->shop->id, 'role' => 'owner', 'active' => true]);
    $this->path = 'https://marketsandmakers.test/maker/'.$this->shop->id.'/markets/plan';
    $staff = User::factory()->create();
    $this->event = fn ($day, $changes = []) => Market::create([
        'name' => 'Saturday Market '.$day, 'slug' => 'market-'.$day, 'status' => 'published',
        'created_by' => $staff->id, 'address' => 'Main Street, Easley', 'timezone' => 'America/New_York',
        'starts_at' => now()->addDays($day), 'ends_at' => now()->addDays($day)->addHours(5), ...$changes,
    ]);
    $this->later = ($this->event)(12);
    $this->first = ($this->event)(5);
    $this->start = function () {
        return $this->withSession(['marketplace_identity' => $this->owner->id])->get($this->path)->assertOk();
    };
    $this->review = function (array $ids) {
        $form = ($this->start)();
        $data = ['revision' => $form->viewData('revision'), 'choices' => array_map(fn ($id) => $form->viewData('choices')[$id], $ids)];
        $review = $this->post($this->path, ['action' => 'review', ...$data])->assertOk()->assertViewHas('review', true);

        return ['action' => 'save', 'receipt' => $review->viewData('receipt'), ...$data];
    };
});

it('shows only future published dates and only the current shop participation', function () {
    ($this->event)(0);
    ($this->event)(1, ['status' => 'cancelled']);
    ($this->event)(2, ['status' => 'draft']);
    ($this->event)(3, ['superseded_by_market_id' => $this->first->id]);
    ($this->event)(4, ['ends_at' => now()->addDays(3)]);
    $other = Maker::create(['name' => 'Other', 'slug' => 'other', 'status' => 'approved', 'city' => 'Easley', 'story' => 'Clocks']);
    $this->first->makers()->attach($other->id, ['status' => 'approved', 'booth' => 'Secret booth']);
    $this->later->makers()->attach($this->shop->id, ['status' => 'approved', 'notes' => 'Staff only']);
    $form = ($this->start)()->assertDontSee('Secret booth')->assertDontSee('Staff only');
    expect($form->headers->get('Cache-Control'))->toContain('private', 'no-store');
    expect($form->viewData('markets')->first()->relationLoaded('sharedCover'))->toBeTrue();
    expect($form->viewData('markets')->modelKeys())->toBe([$this->first->id, $this->later->id])
        ->and($form->viewData('confirmed')->has($this->later->id))->toBeTrue()
        ->and($form->viewData('participation')->all())->toBe([$this->later->id => 'approved'])
        ->and($form->viewData('selected'))->toBe([]);
    $this->post($this->path, ['action' => 'review', 'revision' => $form->viewData('revision'),
        'choices' => [$form->viewData('choices')[$this->later->id]]])->assertSessionHasErrors('choices');
});

it('reviews, edits and privately saves exact dates without joining a roster or submitting an application', function (string $status) {
    $this->shop->update(['status' => $status]);
    $this->later->makers()->attach($this->shop->id, ['status' => 'invited', 'booth' => 'B4', 'notes' => 'Internal']);
    $before = DB::table('marketplace_market_makers')->sole();
    $save = ($this->review)([$this->later->id, $this->first->id]);
    $back = $this->post($this->path, [...$save, 'action' => 'edit'])->assertOk()->assertViewHas('review', false);
    expect($back->viewData('selected'))->toBe([$this->first->id, $this->later->id])
        ->and($this->shop->refresh()->private_details)->not->toHaveKey('market_plan');

    $this->post($this->path, $save)->assertRedirect($this->path)->assertSessionHas('plan_saved', true);
    $saved = $this->get($this->path)->assertOk();
    expect($saved->viewData('selected'))->toBe([$this->first->id, $this->later->id])
        ->and($this->shop->refresh()->private_details['bring_category'])->toBe('Engravings')
        ->and($this->shop->getRawOriginal('private_details'))->not->toContain('market_plan')
        ->and((array) DB::table('marketplace_market_makers')->sole())->toEqual((array) $before)
        ->and(app(MakerProfile::class)->markets($this->shop))->toBeEmpty();
    $this->assertDatabaseCount('marketplace_maker_applications', 0);
    Http::assertNothingSent();
})->with(['approved', 'pending']);

it('shows privately planned dates only for the selected shop and keeps application actions available', function () {
    $other = Maker::create(['name' => 'River Press', 'slug' => 'river-press', 'status' => 'approved', 'city' => 'Easley', 'story' => 'Prints']);
    Membership::create(['identity_id' => $this->owner->id, 'maker_id' => $other->id, 'role' => 'owner', 'active' => true]);
    $organizer = Identity::create(['email' => 'organizer@example.test', 'active' => true]);
    MarketOrganizer::create(['market_id' => $this->later->id, 'identity_id' => $organizer->id,
        'requested_name' => $this->later->name, 'status' => 'approved', 'reviewed_by' => $this->later->created_by]);
    MarketCall::create(['market_id' => $this->later->id, 'owner_id' => $organizer->id,
        'mode' => 'hosted', 'revision' => 1, 'details' => []]);
    $save = ($this->review)([$this->first->id, $this->later->id]);
    $this->post($this->path, $save)->assertRedirect($this->path);

    $finder = fn (Maker $maker) => route('marketplace.public.maker.dashboard', ['id' => $maker->id, 'tab' => 'markets']);
    $page = $this->get($finder($this->shop))->assertOk()->assertSeeText('Saved privately')->assertSee('data-mine', false)
        ->assertSee('/markets/'.$this->later->id.'/apply?maker='.$this->shop->id);
    $events = $page->viewData('events')->keyBy(fn ($event) => $event['market']->id);
    foreach ([$this->first, $this->later] as $market) {
        expect($events[$market->id]['planned'])->toBeTrue()->and($events[$market->id]['mine'])->toBeFalse()
            ->and($events[$market->id]['series'])->toBeNull();
    }
    $this->get($finder($other))->assertOk()->assertDontSeeText('Saved privately')->assertDontSee('data-mine', false);
    expect(app(MakerProfile::class)->markets($this->shop->fresh()))->toBeEmpty();
    $this->assertDatabaseCount('marketplace_maker_applications', 0);
    $this->assertDatabaseCount('marketplace_market_makers', 0);

    $this->first->update(['address' => 'Another venue']);
    $this->later->update(['starts_at' => $this->later->starts_at->copy()->addHour()]);
    $this->get($finder($this->shop))->assertOk()->assertDontSeeText('Saved privately')->assertDontSee('data-mine', false);
    expect(($this->start)()->viewData('changed'))->toBe([$this->first->id, $this->later->id]);
    Http::assertNothingSent();
});

it('rejects a forged, incomplete or cross-shop review', function () {
    $first = ($this->review)([$this->first->id]);
    $later = ($this->review)([$this->later->id]);
    $this->post($this->path, array_diff_key($first, ['receipt' => true]))->assertSessionHasErrors('receipt');
    $this->post($this->path, [...$first, 'choices' => []])->assertSessionHasErrors('receipt');
    $this->post($this->path, [...$first, 'choices' => $later['choices']])->assertSessionHasErrors('receipt');
    $this->post($this->path, [...$first, 'choices' => [$this->first->id.':'.str_repeat('0', 64)]])->assertSessionHasErrors('choices');
    $this->post($this->path, [...$first, 'choices' => [...$first['choices'], ...$first['choices']]])->assertSessionHasErrors('choices.0');
    $second = Maker::create(['name' => 'Other', 'slug' => 'other', 'status' => 'approved', 'city' => 'Easley', 'story' => 'Clocks']);
    Membership::create(['identity_id' => $this->owner->id, 'maker_id' => $second->id, 'role' => 'owner', 'active' => true]);
    $this->post('https://marketsandmakers.test/maker/'.$second->id.'/markets/plan', $first)->assertSessionHasErrors('revision');
    expect($second->refresh()->private_details)->toBeNull()
        ->and($this->shop->refresh()->private_details)->not->toHaveKey('market_plan');
});

it('rechecks owner access and shop status on every write', function () {
    $this->get($this->path)->assertForbidden();
    $save = ($this->review)([$this->first->id]);
    $this->membership->update(['role' => 'staff']);
    $this->get($this->path)->assertForbidden();
    $this->post($this->path, $save)->assertForbidden();
    $this->membership->update(['role' => 'owner', 'active' => false]);
    $this->post($this->path, $save)->assertForbidden();
    $this->membership->update(['active' => true]);
    $this->shop->update(['status' => 'suspended']);
    $this->get($this->path)->assertForbidden();
    $this->post($this->path, $save)->assertForbidden();
    expect($this->shop->refresh()->private_details)->not->toHaveKey('market_plan');
});

it('does not overwrite a newer plan or silently keep a rescheduled appearance', function () {
    $save = ($this->review)([$this->first->id]);
    $stale = ($this->review)([$this->later->id]);
    $this->post($this->path, $save)->assertSessionHasNoErrors();
    $this->post($this->path, $stale)->assertSessionHasErrors('revision');
    expect(($this->start)()->viewData('selected'))->toBe([$this->first->id]);
    $this->first->update(['starts_at' => $this->first->starts_at->addHour()]);
    $form = ($this->start)();
    expect($form->viewData('selected'))->toBe([])->and($form->viewData('changed'))->toBe([$this->first->id]);
    $clear = ($this->review)([]);
    unset($clear['choices']);
    $this->post($this->path, $clear)->assertSessionHasNoErrors();
    expect($this->shop->refresh()->private_details['market_plan']['dates'])->toBe([]);
});

it('rechecks every selected date under lock and never stores a partial plan', function () {
    $save = ($this->review)([$this->first->id, $this->later->id]);
    $this->first->update(['address' => 'New address']);
    $this->post($this->path, $save)->assertSessionHasErrors('choices');
    $save = ($this->review)([$this->first->id, $this->later->id]);
    $this->later->makers()->attach($this->shop->id, ['status' => 'approved']);
    $this->post($this->path, $save)->assertSessionHasErrors('choices');
    $save = ($this->review)([$this->first->id]);
    $this->first->update(['status' => 'cancelled']);
    $this->post($this->path, $save)->assertSessionHasErrors('choices');
    expect($this->shop->refresh()->private_details)->not->toHaveKey('market_plan')
        ->and(DB::table('marketplace_market_makers')->sole()->status)->toBe('approved');
});
