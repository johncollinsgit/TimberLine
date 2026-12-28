<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Services\Marketplace\ShopperShowcase;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

beforeEach(function (): void {
    config(['marketplace.enabled' => true, 'marketplace.host' => 'following.test', 'marketplace.checkout_provider' => 'shopify',
        'marketplace.basket_design_preview' => true]);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => ! str_starts_with((string) $route->getName(), 'marketplace.public.')) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->withoutVite();
    $this->member = Identity::create(['email' => 'shopper@following.test', 'active' => true]);
    $this->owner = Identity::create(['email' => 'owner@following.test', 'active' => true]);
    $this->shop = Maker::create(['slug' => 'oak', 'name' => 'Oak Studio', 'status' => 'approved', 'city' => 'Greer', 'story' => 'Woodcraft']);
    $this->shop->memberships()->create(['identity_id' => $this->owner->id, 'role' => 'owner', 'active' => true]);
    $this->profile = 'https://following.test/community/network/profiles/person/'.$this->member->id;
    $this->settings = 'https://following.test/community/network/preferences';
    $this->preferences = ['edit_showcase' => 1, 'public_name' => 'River Finch', 'public_town' => 'Greer', 'discoverable' => 1];
    $this->follow = 'https://following.test/makers/oak/follow';
    $this->privacy = 'https://following.test/account/makers/'.$this->shop->id.'/messages';
    $this->current = fn () => DB::table('marketplace_social_people')->where('identity_id', $this->member->id)->first();
    $this->withSession(['marketplace_identity' => $this->member->id]);
});

it('keeps earlier follows private when enabling public following, including retries and maker name sharing', function (): void {
    $this->postJson($this->follow, ['following' => 1])->assertOk();
    expect(($this->current)())->toBeNull();
    $this->post($this->settings, ['profile_revision' => 0, 'share_following' => 1,
        'public_follow_ids' => [$this->shop->id]] + $this->preferences)->assertSessionHasNoErrors();
    $this->postJson($this->follow, ['following' => 1])->assertOk();
    $this->post($this->privacy, ['action' => 'privacy', 'share_name' => 1])->assertSessionHasNoErrors();
    $this->get($this->profile)->assertOk()->assertSee('Oak Studio');
    $this->get($this->profile.'?visitor=1')->assertOk()->assertDontSee('Oak Studio');
    expect(ShopperShowcase::choices(($this->current)())['public_follow_ids'])->toBeEmpty()
        ->and(($this->current)()->profile_revision)->toBe(1);
    $this->withSession(['marketplace_identity' => $this->owner->id])->get('https://following.test/maker/'.$this->shop->id.'/audience')
        ->assertOk()->assertSee('River Finch');
    // The viewer's own Home controls name their shop even on someone else's profile.
    $profile = $this->get($this->profile)->assertOk()->assertSeeText('Oak Studio');
    expect($profile->viewData('profileFollowing'))->toBeEmpty();
    $document = new DOMDocument;
    $document->loadHTML($profile->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $home = 'https://following.test/maker/'.$this->shop->id;
    foreach ($xpath->query('//a[(@data-member-home and @href="'.$home.'") or (@data-home-switch and @href="https://following.test/account/home")]') as $control) {
        $control->parentNode->removeChild($control);
    }
    expect($document->saveHTML())->not->toContain('Oak Studio', '/makers/oak');

    $visitor = Identity::create(['email' => 'visitor@following.test', 'active' => true]);
    $this->withSession(['marketplace_identity' => $visitor->id])->get($this->profile)->assertOk()->assertDontSee('Oak Studio');
    $this->withSession(['marketplace_identity' => null])->get($this->profile)->assertOk()->assertDontSee('Oak Studio');
});

it('publishes only new follows under opt-in without exposing the shopper in maker messages or changing other choices', function (): void {
    $this->post($this->settings, ['profile_revision' => 0, 'share_following' => 1] + $this->preferences)->assertSessionHasNoErrors();
    $this->postJson($this->follow, ['following' => 1])->assertOk();
    $this->postJson($this->follow, ['following' => 1])->assertOk();
    $this->assertDatabaseHas('marketplace_maker_follows', ['identity_id' => $this->member->id, 'maker_id' => $this->shop->id, 'share_name' => false]);
    $profile = ($this->current)();
    expect(ShopperShowcase::choices($profile))->toMatchArray(['public_follow_ids' => [$this->shop->id], 'town' => 'Greer'])
        ->and($profile->profile_revision)->toBe(2);
    $this->post($this->settings, ['profile_revision' => 1] + $this->preferences)->assertSessionHasErrors('profile_revision');
    $this->withSession(['marketplace_identity' => $this->owner->id])->get('https://following.test/maker/'.$this->shop->id.'/audience')
        ->assertOk()->assertDontSee('River Finch')->assertDontSee($this->member->email);
    $this->withSession(['marketplace_identity' => $this->member->id]);
    foreach ([1, 0] as $name) {
        $this->post($this->privacy, ['action' => 'privacy', 'share_name' => $name])->assertSessionHasNoErrors();
        $this->get($this->profile.'?visitor=1')->assertOk()->assertSee('Oak Studio');
    }
    $this->withSession(['marketplace_identity' => null])->get($this->profile)->assertOk()->assertSee('Oak Studio')
        ->assertDontSee($this->member->email);
});

it('forgets an unfollow even while sharing is off and keeps a private refollow private when sharing resumes', function (): void {
    $second = Maker::create(['slug' => 'ink', 'name' => 'Ink House', 'status' => 'approved', 'city' => 'Greer', 'story' => 'Prints']);
    $this->post($this->settings, ['profile_revision' => 0, 'share_following' => 1] + $this->preferences)->assertSessionHasNoErrors();
    $this->postJson($this->follow, ['following' => 1])->assertOk();
    $this->postJson('https://following.test/makers/ink/follow', ['following' => 1])->assertOk();
    $this->post($this->settings, ['profile_revision' => 3] + $this->preferences)->assertSessionHasNoErrors();
    $this->get($this->profile.'?visitor=1')->assertOk()->assertDontSee('Oak Studio')->assertDontSee('Ink House');
    $this->postJson($this->follow, ['following' => 0])->assertOk();
    $this->postJson($this->follow, ['following' => 0])->assertOk();
    $this->postJson($this->follow, ['following' => 1])->assertOk();
    $profile = ($this->current)();
    expect($profile->profile_revision)->toBe(5)
        ->and(ShopperShowcase::choices($profile)['public_follow_ids'])->toBe([$second->id]);
    $this->post($this->settings, ['profile_revision' => 5, 'share_following' => 1] + $this->preferences)->assertSessionHasNoErrors();
    $this->get($this->profile)->assertOk()->assertSee('Oak Studio')->assertSee('Ink House');
    $this->get($this->profile.'?visitor=1')->assertOk()->assertDontSee('Oak Studio')->assertSee('Ink House');
    $this->postJson('https://following.test/makers/ink/follow', ['following' => 0])->assertOk();
    $this->get($this->profile.'?visitor=1')->assertOk()->assertDontSee('Ink House');
});

it('does not publish follows made while a profile is hidden or accept a stale public ID without an active follow', function (): void {
    DB::table('marketplace_social_people')->insert(['identity_id' => $this->member->id, 'public_name' => 'River Finch',
        'discoverable' => false, 'showcase' => json_encode(['share_following' => true], JSON_THROW_ON_ERROR)]);
    $this->postJson($this->follow, ['following' => 1])->assertOk();
    expect(ShopperShowcase::choices(($this->current)()))->not->toHaveKey('public_follow_ids');
    $stale = Maker::create(['slug' => 'firm', 'name' => 'Firm Press', 'status' => 'approved', 'city' => 'Greer', 'story' => 'Printing']);
    DB::table('marketplace_social_people')->where('identity_id', $this->member->id)->update(['discoverable' => true,
        'showcase' => json_encode(['share_following' => true, 'public_follow_ids' => [$stale->id, (string) $this->shop->id]], JSON_THROW_ON_ERROR)]);
    $this->withSession(['marketplace_identity' => null])->get($this->profile)->assertOk()->assertDontSee('Firm Press')->assertDontSee('Oak Studio');
});
