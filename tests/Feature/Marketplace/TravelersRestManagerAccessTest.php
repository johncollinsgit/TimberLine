<?php

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerApplication;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\MarketSource;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\VendorAccount;
use App\Models\User;
use App\Services\Marketplace\TravelersRest;
use App\Services\Marketplace\TravelersRestManagers;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->staff = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    config(['marketplace.enabled' => true, 'marketplace.host' => 'marketsandmakers.test', 'marketplace.checkout_provider' => 'shopify',
        'app.url' => 'https://app.theeverbranch.test', 'marketplace.operator_user_ids' => [$this->staff->id]]);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($r) => ! str_starts_with((string) $r->getName(), 'marketplace.public.')) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->withoutVite();
    $this->public = 'https://marketsandmakers.test';
    $this->ops = 'https://app.theeverbranch.test/marketplace/operations';
    $this->member = Identity::create(['email' => 'coordinator@example.test', 'active' => true]);
    $this->market = Market::create(['name' => 'Winter Market', 'slug' => 'winter-date', 'status' => 'published', 'address' => 'Test park',
        'starts_at' => now()->addWeek(), 'ends_at' => now()->addWeek()->addHours(3), 'created_by' => $this->staff->id]);
    MarketSource::create(['market_id' => $this->market->id, 'source_key' => 'tr:test', 'source_url' => 'https://example.test',
        'verified_on' => now()->toDateString(), 'venue_slug' => TravelersRest::VENUE, 'content_hash' => hash('sha256', 'fixture')]);
    $this->assignment = MarketOrganizer::create(['identity_id' => $this->member->id, 'market_id' => $this->market->id,
        'requested_name' => $this->market->name, 'status' => 'approved', 'reviewed_by' => $this->staff->id]);
    $this->grant = $this->ops.'/tr-makers/access';
    $this->approval = $this->ops.'/market-organizers/'.$this->assignment->id;
    $this->actingAs($this->staff)->withSession(['marketplace_identity' => $this->member->id]);
    $this->post($this->grant, ['assignment' => $this->assignment->id, 'enabled' => '1'])->assertRedirect();
});

it('requires a new TR grant after the same organizer assignment is revoked and approved again', function (bool $unlisted) {
    $managers = app(TravelersRestManagers::class);
    expect($managers->allowed($this->member))->toBeTrue();
    $this->post($this->approval, ['decision' => 'revoke'])->assertRedirect();
    expect($managers->allowed($this->member))->toBeFalse();
    $this->assertDatabaseHas('marketplace_operations', ['kind' => 'tr_roster_manager', 'subject_id' => $this->assignment->id, 'status' => 'revoked']);
    $this->assertDatabaseHas('marketplace_audits', ['action' => 'tr.manager_revoked', 'subject_id' => $this->assignment->id, 'actor_user_id' => $this->staff->id]);

    $request = $unlisted ? ['requested_name' => 'New request'] : ['market_id' => $this->market->id];
    $this->post($this->public.'/organizer/setup', $request + ['context' => 'Reapplying to manage a single date.'])->assertRedirect();
    $requestId = MarketOrganizer::where('status', 'requested')->sole()->id;
    $this->post($this->ops.'/market-organizers/'.$requestId, ['decision' => 'approve', 'market_id' => $this->market->id])->assertRedirect();
    expect($this->assignment->fresh()->status)->toBe('approved')
        ->and($managers->choices()->sole()['active'])->toBeFalse()
        ->and($managers->allowed($this->member))->toBeFalse();
    foreach (['makers', 'design'] as $screen) {
        $this->get($this->public.'/Tr/admin/'.$screen)->assertForbidden();
        $this->post($this->public.'/Tr/admin/'.$screen, ['action' => 'add', 'name' => 'No access', 'cat' => 'Handmade', 'color' => '#111111'])->assertForbidden();
    }
    $this->assertDatabaseCount('marketplace_makers', 0);
    $this->post($this->grant, ['assignment' => $this->assignment->id, 'enabled' => 1])->assertRedirect();
    expect($managers->allowed($this->member))->toBeTrue();
    $this->get($this->public.'/Tr/admin/makers')->assertOk();
})->with(['same date' => false, 'matched request' => true]);

it('revokes only the chosen assignment and does not double-count a previously removed grant', function () {
    $other = Identity::create(['email' => 'second@example.test', 'active' => true]);
    $second = MarketOrganizer::create(['identity_id' => $other->id, 'market_id' => $this->market->id,
        'requested_name' => $this->market->name, 'status' => 'approved', 'reviewed_by' => $this->staff->id]);
    $this->post($this->grant, ['assignment' => $second->id, 'enabled' => 1])->assertRedirect();
    $this->post($this->grant, ['assignment' => $this->assignment->id, 'enabled' => 0])->assertRedirect();
    $this->post($this->approval, ['decision' => 'revoke'])->assertRedirect();
    expect(Audit::where('action', 'tr.manager_revoked')->count())->toBe(1)
        ->and(Operation::where('kind', 'tr_roster_manager')->where('status', 'active')->sole()->subject_id)->toBe($second->id)
        ->and(app(TravelersRestManagers::class)->allowed($other))->toBeTrue();
});

it('keeps the selected TR market date when moving among organizer tools', function () {
    $id = $this->market->id;
    $dashboard = $this->public.'/organizer?date='.$id;
    $desk = $this->public.'/Tr/admin?date='.$id;
    $tools = $this->public.'/organizer/markets/'.$id;
    $this->get($desk)->assertOk()->assertSee($dashboard);
    $this->get($dashboard)->assertOk()->assertSee($desk);
    $this->get($tools.'/messages')->assertOk()->assertSee($dashboard)->assertSeeText($this->market->fresh()->dateLabel());
    $this->get($tools.'/closeout')->assertOk()->assertSee($dashboard);
    // The initial Home visit offers a role. Choosing Organizer keeps event tools scoped to their date.
    $this->get($tools.'/vendors')->assertOk()->assertSee('href="'.$this->public.'/account/home?first=1"', false);
    $this->get($this->public.'/account/home?first=1')->assertOk()->assertSee('data-home-choice="market"', false);
    $selection = $this->post($this->public.'/account/home', ['role' => 'market'])->assertRedirect($this->public.'/organizer');
    $homeCookie = collect($selection->headers->getCookies())->sole(fn ($cookie) => str_starts_with($cookie->getName(), 'mm_home_'));
    $this->withUnencryptedCookie($homeCookie->getName(), $homeCookie->getValue());

    // Global Home combines all dates. Only the event tools must retain the selected date.
    $vendors = $this->get($tools.'/vendors')->assertOk()->assertSee($dashboard);
    $document = new DOMDocument;
    $document->loadHTML($vendors->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    expect($xpath->query('//a[@data-desk="dashboard" and @href="'.$dashboard.'"]')->length)->toBeGreaterThan(0)
        ->and($xpath->query('//a[@data-member-home and @href="'.$this->public.'/organizer"]')->length)->toBeGreaterThan(0);
    foreach ($xpath->query('//a[@href and not(@data-member-home)]') as $link) {
        $href = $link->getAttribute('href');
        if (parse_url($href, PHP_URL_PATH) === '/organizer') {
            expect($href)->toBe($dashboard);
        }
    }
    $this->travel(9)->days();
    $this->get($tools.'/messages')->assertOk()->assertSee($dashboard.'&when=past');
    $this->get($tools.'/closeout')->assertOk()->assertSee($dashboard.'&when=past');
});

it('counts booth places, application offers and the TR waitlist once per business', function () {
    $id = $this->market->id;
    $makers = collect(range(1, 5))->map(fn ($i) => Maker::create(['slug' => 'qa-'.$i,
        'name' => 'Studio '.$i, 'status' => 'approved', 'city' => 'Easley', 'story' => 'Clay']));
    $this->market->makers()->attach($makers[0]->id, ['status' => 'approved', 'booth' => 'A1']);
    $this->market->makers()->attach($makers[1]->id, ['status' => 'invited']);
    foreach ([2 => 'offered', 3 => 'waitlisted', 4 => 'waitlisted'] as $index => $status) {
        MakerApplication::create(['id' => MakerApplication::keyFor($id, $makers[$index]->id),
            'market_id' => $id, 'maker_id' => $makers[$index]->id, 'status' => $status,
            'revision' => 1, 'submission' => []]);
    }
    $this->get($this->public.'/Tr/admin')->assertOk()
        ->assertViewHas('counts', ['confirmed' => 1, 'invited' => 2, 'waitlisted' => 2]);
    foreach ([1 => 'invited', 2 => 'invited', 3 => 'waitlisted'] as $index => $status) {
        VendorAccount::create(['market_id' => $id, 'maker_id' => $makers[$index]->id,
            'name' => $makers[$index]->name, 'status' => $status]);
    }
    VendorAccount::create(['market_id' => $id, 'status' => 'waitlisted', 'name' => 'Private booth']);
    $this->get($this->public.'/Tr/admin')->assertOk()
        ->assertViewHas('counts', ['confirmed' => 1, 'invited' => 2, 'waitlisted' => 3]);
});
