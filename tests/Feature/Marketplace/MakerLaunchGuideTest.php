<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\PickupLocation;
use App\Models\Marketplace\Store;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Marketplace\ImportChecks;
use App\Services\Marketplace\MakerLaunchGuide;
use App\Services\Marketplace\MakerSetupReminder;
use App\Services\Marketplace\MarketplaceEventAlerts;
use App\Services\Marketplace\SellerLaunch;
use App\Services\Marketplace\ShopIntake;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    config(['marketplace.enabled' => true, 'marketplace.host' => 'marketsandmakers.test', 'marketplace.checkout_provider' => 'everbranch',
        'app.url' => 'https://app.theeverbranch.test', 'marketplace_watch.test_maker_ids' => [],
        'marketplace_alerts.email_enabled' => true, 'marketplace_alerts.from' => 'hello@example.test',
        'marketplace_alerts.reply_to' => 'hello@example.test', 'services.sendgrid.api_key' => 'fixture']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $sorted = new Illuminate\Routing\RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => str_starts_with((string) $route->getName(), 'marketplace.public.') ? 0 : 1) as $route) {
        $sorted->add($route);
    }
    Route::setRoutes($sorted);
    $this->withoutVite();
    Http::preventStrayRequests();
    $tenant = Tenant::create(['name' => 'Markets and Makers', 'slug' => 'markets-and-makers']);
    Store::create(['tenant_id' => $tenant->id, 'name' => $tenant->name, 'host' => 'marketsandmakers.test', 'verified_at' => now()]);
    $this->shop = Maker::create(['name' => 'Garden Studio', 'slug' => 'garden-studio', 'city' => 'Easley', 'story' => 'Local pottery.', 'status' => 'pending']);
    $this->member = Identity::create(['email' => 'owner@example.test', 'active' => true]);
    $this->membership = Membership::create(['maker_id' => $this->shop->id, 'identity_id' => $this->member->id, 'active' => true, 'role' => 'owner']);
    $this->asOwner = ['marketplace_identity' => $this->member->id];
    $this->base = 'https://marketsandmakers.test/maker/'.$this->shop->id;
    $this->guide = $this->base.'/start';
    $this->publicShop = 'https://marketsandmakers.test/makers/garden-studio';
    $this->item = ['maker_id' => $this->shop->id, 'slug' => 'breakfast-bowl', 'title' => 'Breakfast bowl', 'description' => 'Handmade pottery.', 'category' => 'Ceramics',
        'images' => ['/images/marketplace/bowl-private.webp'], 'price_cents' => 2600, 'stock_quantity' => 3, 'status' => 'draft'];
});

it('returns to a private launch guide after sign-in and excludes non-owners', function () {
    $this->get($this->guide)->assertRedirect()->assertSessionHas('mm_import_review.guide', true);
    $other = Identity::create(['email' => 'visitor@example.test', 'active' => true]);
    $this->withSession(['marketplace_identity' => $other->id])->get($this->guide)->assertForbidden();
    $this->post($this->guide.'/reminder', ['remind' => 1])->assertForbidden();
    $this->withSession($this->asOwner)->get($this->guide)->assertOk()->assertSee('Add products')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertDontSee('Clip drafts');
    expect(Operation::where('kind', 'mm_setup_reminder')->exists())->toBeFalse();
    Http::assertNothingSent();
});

it('distinguishes selection, saved drafts, public listings and confirmed inventory', function () {
    $guide = app(MakerLaunchGuide::class);
    $selection = app(ShopIntake::class)->draft($this->shop);
    $selection->fill(['status' => 'draft', 'payload' => ['type' => 'website'], 'result' => ['selected' => ['bowl', 'mug']]])->save();
    $this->withSession($this->asOwner)->get($this->guide)->assertOk()->assertSee('Review 2 selected options')->assertSee('review=1');
    $this->get($this->base.'/launch')->assertOk()->assertSee('Review 2 selected options')->assertSee('review=1')->assertDontSeeText('Start with a product');
    expect($guide->report($this->shop, $this->member)['saved'])->toBe(0);
    $selection->delete();
    $product = Listing::create($this->item);
    $this->get($this->guide)->assertOk()->assertSee('Clip drafts')->assertSee('bowl-private.webp')->assertSee('Preview shop');
    $this->shop->update(['status' => 'approved']);
    $this->get($this->publicShop)->assertOk()->assertDontSee('bowl-private.webp')->assertDontSee('Clip drafts');
    expect($guide->report($this->shop, $this->member))->toMatchArray(['saved' => 1, 'published' => 0, 'stocked' => 0]);
    $product->update(['status' => 'approved', 'stock_quantity' => 0]);
    expect($guide->report($this->shop, $this->member))->toMatchArray(['saved' => 1, 'published' => 1, 'stocked' => 0]);
    $product->update(['stock_quantity' => 3]);
    expect($guide->report($this->shop, $this->member))->toMatchArray(['saved' => 1, 'published' => 1, 'stocked' => 1]);
    $this->get($this->publicShop)->assertOk()->assertSee('Browse products')->assertSee('bowl-private.webp');
    Http::assertNothingSent();
});

it('uses owner framing without replacing gallery, story or other profile fields', function () {
    $this->shop->update(['status' => 'approved', 'private_details' => ['public_profile' => ['practice' => 'Wood-fired pots.']]]);
    Listing::create(array_replace($this->item, ['status' => 'approved']));
    $crop = ['line' => 'Stoneware for Saturday mornings', 'side' => 'right', 'focus' => 74, 'height' => 26];
    $this->withSession($this->asOwner)->post($this->base.'/profile', ['banner' => $crop])->assertRedirect()->assertSessionHasNoErrors();
    expect($this->shop->refresh()->private_details['public_profile']['practice'])->toBe('Wood-fired pots.');
    $this->post($this->base.'/profile', ['practice' => 'Bowls and mugs.'])->assertRedirect();
    $this->get($this->publicShop)->assertOk()->assertSee($crop['line'])->assertSee('data-side="right"', false)->assertSee('--focus:74%', false);
    $this->post($this->base.'/profile', ['banner' => array_replace($crop, ['focus' => 101, 'src' => 'another maker'])])
        ->assertSessionHasErrors(['banner', 'banner.focus']);
    expect($this->shop->refresh()->private_details['public_profile']['banner'])->toEqual($crop);
});

it('flags import issues without rewriting source data', function () {
    $row = ['product' => 'bowl', 'title' => 'Stoneware bowl', 'option' => '12oz', 'price' => 0, 'photo' => '', 'reference' => ['quantity' => 0]];
    $notes = app(ImportChecks::class)->inspect([$row, array_replace($row, ['price' => 1800])]);
    expect($notes['bowl'])->toContain('A product photo is missing.', 'Check the price before listing.',
        'Sold out on your website. Confirm stock before selling here.', 'The same option has different prices.');
});

it('keeps spelling comparisons across the site but only flags the selected options at review', function () {
    $items = [];
    foreach (['soap' => 'Lavendr', 'lotion' => 'Lavender'] as $product => $scent) {
        foreach ([$scent, 'Rose', 'Mint', 'Orange', 'Honey'] as $option) {
            $items[] = compact('product', 'option') + ['title' => ucfirst($product), 'price' => 900, 'photo' => 'product.jpg'];
        }
    }
    $items[2]['price'] = 0;
    $items[2]['photo'] = '';
    $items[2]['reference'] = ['quantity' => 0];
    $checks = app(ImportChecks::class);
    expect($checks->inspect([$items[1]], $items))->toBe([])
        ->and($checks->inspect([$items[0]], $items))->toBe(['soap' => ['Did you mean “Lavender” instead of “Lavendr”?']])
        ->and($checks->inspect([$items[1], $items[2]], $items)['soap'])->toContain(
            'Check the price before listing.', 'A product photo is missing.', 'Mint is sold out on your website.'
        );
});

it('shows a stall only after a day and omits private draft data and non-selling shops', function () {
    $guide = app(MakerLaunchGuide::class);
    $draft = app(ShopIntake::class)->draft($this->shop);
    $draft->fill(['status' => 'draft', 'payload' => ['type' => 'website'], 'result' => ['selected' => ['private-option']]])->save();
    expect($guide->attention())->toBeEmpty();
    $this->travel(25)->hours();
    expect($guide->attention()[0]['step'])->toBe('Selection awaiting confirmation');
    expect(json_encode($guide->attention()))->not->toContain('private-option', 'owner@example.test');
    $draft->delete();
    $this->shop->update(['status' => 'approved']);
    $launch = app(SellerLaunch::class);
    $launch->save($this->shop, $launch->revision([]), $this->member->id, 'choose', fn () => ['path' => 'community']);
    $this->travel(25)->hours();
    expect($guide->attention())->toBeEmpty();
});

it('dispatches one explicitly requested email to the owner after 24 hours', function () {
    Http::fake(['api.sendgrid.com/*' => Http::response('', 202)]);
    $this->withSession($this->asOwner);
    for ($i = 0; $i < 2; $i++) {
        $this->post($this->guide.'/reminder', ['remind' => 1])->assertRedirect($this->guide);
    }
    $deliver = fn () => app(MakerSetupReminder::class)->deliver(app(MarketplaceEventAlerts::class));
    $this->travel(23)->hours();
    $deliver();
    Http::assertNothingSent();
    $this->travel(2)->hours();
    $deliver();
    $deliver();
    Http::assertSentCount(1);
    Http::assertSent(fn ($r) => $r['personalizations'][0]['to'][0]['email'] === 'owner@example.test' &&
        str_contains($r['content'][1]['value'], $this->guide) && str_contains($r['content'][1]['value'], 'Add products'));
});

it('drops stale, withdrawn, completed or unauthorized requests', function (string $reason) {
    $this->withSession($this->asOwner)->post($this->guide.'/reminder', ['remind' => 1])->assertRedirect();
    $this->travel($reason === 'old' ? 50 : 25)->hours();
    match ($reason) {
        'cancel' => $this->post($this->guide.'/reminder', ['remind' => 0])->assertRedirect(),
        'revoked' => $this->membership->update(['active' => false]),
        'address' => $this->member->update(['email' => 'new@example.test']),
        'done' => app(SellerLaunch::class)->save($this->shop, app(SellerLaunch::class)->revision([]), $this->member->id, 'choose', fn () => ['path' => 'community']),
        default => null,
    };
    app(MakerSetupReminder::class)->deliver(app(MarketplaceEventAlerts::class));
    Http::assertNothingSent();
    expect(MakerSetupReminder::pending($this->shop, $this->member))->toBeFalse();
})->with(['cancel', 'revoked', 'address', 'done', 'old']);

it('retries an explicit rate limit once and never resends on uncertain delivery', function (int $code, int $count) {
    Http::fake(['api.sendgrid.com/*' => Http::response('', $code)]);
    MakerSetupReminder::change($this->shop, $this->member, true);
    $this->travel(25)->hours();
    for ($i = 0; $i < 3; $i++) {
        app(MakerSetupReminder::class)->deliver(app(MarketplaceEventAlerts::class));
    }
    Http::assertSentCount($count);
})->with([[429, 2], [500, 1]]);

it('checks the maker agreement without creating or signing a rate during a preview', function () {
    $this->shop->update(['status' => 'approved']);
    $launch = app(SellerLaunch::class);
    $launch->save($this->shop, $launch->revision([]), $this->member->id, 'choose', fn () => ['path' => 'marketplace', 'rights' => true]);
    $this->withSession($this->asOwner)->get($this->guide)->assertOk()->assertSee('Review maker agreement');
    expect(\App\Models\Marketplace\RateAgreement::count())->toBe(0);
    Http::assertNothingSent();
});

it('keeps framing tied to a gallery photo this maker owns and falls back when removed', function () {
    $a = (string) \Illuminate\Support\Str::uuid();
    $b = (string) \Illuminate\Support\Str::uuid();
    $crop = ['side' => 'left', 'focus' => 35, 'height' => 72, 'photo' => $b];
    $this->shop->update(['status' => 'approved', 'private_details' => ['public_profile' => ['photos' => [$a => 'Kiln', $b => 'Workshop']]]]);
    $this->withSession($this->asOwner)->post($this->base.'/profile', ['banner' => $crop])->assertSessionHasNoErrors();
    $this->get($this->base.'/profile')->assertOk()->assertSee('Cover photo');
    $profile = app(\App\Services\Marketplace\MakerProfile::class);
    expect($profile->coverImage($this->shop->refresh()))->toEndWith($b);
    $this->post($this->base.'/profile', ['banner' => array_replace($crop, ['photo' => (string) \Illuminate\Support\Str::uuid()])])->assertSessionHasErrors('banner.photo');
    $this->shop->update(['private_details' => ['public_profile' => ['photos' => [$a => 'Kiln'], 'banner' => $crop]]]);
    expect($profile->coverImage($this->shop->refresh()))->toEndWith($a);
});

it('keeps the introduction editable and never posts it by opening the guide', function () {
    $this->shop->update(['status' => 'approved']);
    $this->withSession($this->asOwner)->get($this->guide)->assertOk()->assertSee('Hello, Easley! Welcome to Garden Studio.')->assertSee('Edit post');
    $url = route('marketplace.public.maker.update', $this->shop->id);
    $this->get($url.'?welcome=1')->assertOk()->assertSee('Hello, Easley! Welcome to Garden Studio.');
    $this->get($url)->assertOk()->assertDontSee('Hello, Easley! Welcome to Garden Studio.');
    Http::assertNothingSent();
});

it('shows the last failed import immediately and clears it on the next successful preview', function () {
    $log = ['subject_id' => $this->shop->id, 'details' => ['source' => 'website', 'category' => 'catalog']];
    \App\Models\Marketplace\Audit::create($log + ['action' => \App\Services\Marketplace\PilotReviews::IMPORT_FAILURE]);
    $guide = app(MakerLaunchGuide::class);
    expect($guide->attention()[0])->toMatchArray(['who' => 'Support', 'step' => 'Import failed']);
    \App\Models\Marketplace\Audit::create($log + ['action' => \App\Services\Marketplace\PilotReviews::IMPORT_SUCCESS]);
    expect($guide->attention())->toBeEmpty();
});

it('resumes a saved selection from either setup page without creating products or offering a blocked pickup test', function (string $source, int $count) {
    $this->shop->update(['status' => 'approved', 'private_details' => ['delivery' => ['pickup' => true, 'processing_days' => 5]]]);
    $launch = app(SellerLaunch::class);
    $launch->save($this->shop, $launch->revision([]), $this->member->id, 'choose', fn () => ['path' => 'marketplace']);
    $draft = app(ShopIntake::class)->draft($this->shop);
    $draft->fill(['status' => 'draft', 'payload' => ['type' => $source], 'result' => ['selected' => range(1, $count)]])->save();

    $this->withSession($this->asOwner);
    foreach ([$this->guide, $this->base.'/launch'] as $url) {
        $this->get($url)->assertOk()->assertSeeText('Review '.$count.' selected '.($count === 1 ? 'option' : 'options'))
            ->assertSee('/bring?review=1')->assertSeeText($url === $this->guide ? 'Find a pickup market' : 'Find a market')->assertSee('?tab=markets')
            ->assertSee('/delivery')->assertDontSeeText('Test pickup')->assertDontSeeText('Set offers');
    }
    $this->get($this->base.'?tab=markets')->assertOk()->assertSeeText('Find an event');
    $this->get($this->base.'/delivery')->assertOk();
    expect($draft->fresh()->result['selected'])->toHaveCount($count)
        ->and($this->shop->listings()->exists())->toBeFalse()
        ->and($launch->plan($this->shop))->toBe(['path' => 'marketplace']);
    $draft->delete();
    $this->get($this->base.'/launch')->assertOk()->assertSeeText('Open products')->assertDontSeeText('Your saved import');
    Http::assertNothingSent();
})->with([['website', 55], ['csv', 1]]);

it('distinguishes requested, confirmed, unverified and expired pickup locations for the current maker', function () {
    $this->shop->update(['status' => 'approved', 'private_details' => ['delivery' => ['pickup' => true]]]);
    $launch = app(SellerLaunch::class);
    $launch->save($this->shop, $launch->revision([]), $this->member->id, 'choose', fn () => ['path' => 'marketplace']);
    $product = Listing::create(['status' => 'pending', 'stock_quantity' => 0] + $this->item);
    $place = PickupLocation::create(['name' => 'Town square', 'address' => 'Main Street', 'instructions' => 'Walk up',
        'shopify_location_gid' => 'gid://shopify/Location/556', 'active' => true]);
    $market = Market::create(['name' => 'Saturday Market', 'slug' => 'saturday', 'status' => 'published', 'kind' => 'market',
        'created_by' => User::factory()->create()->id, 'starts_at' => now()->addWeek(), 'ends_at' => now()->addWeek()->addHours(4),
        'address' => 'Main Street', 'timezone' => 'America/New_York', 'pickup_location_id' => $place->id]);
    $other = Maker::create(['name' => 'Next door', 'slug' => 'next-door', 'city' => 'Easley', 'story' => 'Bowls', 'status' => 'approved']);
    $market->makers()->attach($other->id, ['status' => 'approved']);
    $market->makers()->attach($this->shop->id, ['status' => 'applied']);
    $this->withSession($this->asOwner)->get($this->guide)->assertOk()->assertSeeText('Find a pickup market')->assertDontSeeText('Review pickup');
    $this->get($this->base.'?tab=products')->assertOk()->assertSeeText('Set up pickup or shipping')
        ->assertSee('/delivery?step=items&listing='.$product->id)->assertDontSee('operator will assign');
    $this->get($this->base.'/delivery?step=items&listing='.$product->id)->assertOk()->assertSeeText('Find a market');
    $market->makers()->updateExistingPivot($this->shop->id, ['status' => 'approved']);
    $this->get($this->guide)->assertOk()->assertSeeText('Pickup address review')->assertDontSeeText('Find a pickup market');
    $place->update(['tax_address' => ['line1' => '1 Main St', 'city' => 'Easley', 'state' => 'SC', 'postal_code' => '29640', 'country' => 'US']]);
    $this->get($this->guide)->assertOk()->assertSeeText('Review pickup')->assertDontSeeText('Find a pickup market')->assertSee('/delivery?step=items');
    $market->update(['pickup_cutoff_at' => now()->subMinute()]);
    $this->get($this->guide)->assertOk()->assertSeeText('Find a pickup market')->assertDontSeeText('Review pickup');
    Http::assertNothingSent();
});
