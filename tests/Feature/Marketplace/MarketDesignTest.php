<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\MarketSource;
use App\Models\User;
use App\Services\Marketplace\TravelersRest;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->staff = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    config(['marketplace.enabled' => true, 'marketplace.checkout_provider' => 'shopify', 'marketplace.host' => 'marketsandmakers.test', 'app.url' => 'https://app.theeverbranch.test', 'marketplace.operator_user_ids' => [$this->staff->id]]);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($r) => str_starts_with((string) $r->getName(), 'marketplace.public.') ? 0 : 1) as $r) {
        $routes->add($r);
    }
    Route::setRoutes($routes);
    $this->withoutVite();
    $this->site = 'https://marketsandmakers.test';
    $this->hq = 'https://app.theeverbranch.test/marketplace/operations';
    $this->person = Identity::create(['email' => 'organizer@example.test', 'active' => true]);
    $this->event = Market::create(['name' => 'Cedar Grove Market', 'slug' => 'cedar-grove-market', 'status' => 'published',
        'address' => 'Cedar Grove Park, Greenville, SC', 'timezone' => 'America/New_York',
        'starts_at' => now()->addDays(4)->setTime(14, 0), 'ends_at' => now()->addDays(4)->setTime(18, 0), 'created_by' => $this->staff->id]);
    $this->assignment = MarketOrganizer::create(['market_id' => $this->event->id, 'identity_id' => $this->person->id,
        'requested_name' => $this->event->name, 'status' => 'approved']);
    $this->design = $this->site.'/organizer/markets/'.$this->event->id.'/design';
    $this->page = $this->site.'/markets/'.$this->event->slug;
    $this->sessionUser = ['marketplace_identity' => $this->person->id];
    $this->attachTR = fn () => MarketSource::create(['market_id' => $this->event->id, 'source_key' => 'test:pop-up',
        'source_url' => 'https://example.test/fair', 'venue_slug' => TravelersRest::VENUE, 'verified_on' => today(), 'content_hash' => hash('sha256', 'example')]);
});

it('opens the shared guide for approved claims and protects logo, colors and content by date', function () {
    $maker = Maker::create(['name' => 'Juniper Clay', 'slug' => 'juniper-clay', 'status' => 'approved', 'city' => 'Greer', 'story' => 'Mugs and bowls']);
    $this->event->makers()->attach($maker->id, ['status' => 'approved', 'booth' => 'A2', 'notes' => 'Staff-only details']);
    $this->get($this->page)->assertOk()->assertSee('<h1 class="mobiletitle">Cedar Grove Market</h1>', false)->assertSeeText('Meet the makers')->assertSeeText('Juniper Clay')->assertSeeText('Booth A2')
        ->assertDontSee('Staff-only details')->assertSee('data-directory="market"', false)->assertDontSee('Trailblazer Park')
        ->assertSeeText('Attend')->assertSeeText('Follow market')->assertSee($this->page.'/media');
    $this->get($this->design)->assertForbidden();
    $other = Identity::create(['email' => 'other@example.test', 'active' => true]);
    $this->withSession(['marketplace_identity' => $other->id])->post($this->design, ['color' => '#111111'])->assertNotFound();
    $this->withSession($this->sessionUser)->get($this->design)->assertOk()->assertSee('Upload logo');
    $this->postJson($this->design, ['color' => 'red; display:none'])->assertUnprocessable();
    $this->post($this->design, ['color' => '#a84533', 'logo' => UploadedFile::fake()->image('logo.png', 80, 70),
        'display_name' => 'Cedar Grove Makers', 'about' => 'Find us by the old oak.', 'venue' => TravelersRest::VENUE])->assertSessionHasNoErrors()->assertRedirect();
    $this->get($this->page)->assertSee('--brand:#a84533', false)->assertSee('data:image/png;base64,', false)->assertSeeText('Find us by the old oak.')->assertSeeText('Cedar Grove Makers');
    $this->get($this->page.'/media')->assertSeeText('Cedar Grove Makers');
    expect($this->event->fresh()->name)->toBe('Cedar Grove Market');
    $this->get($this->site.'/Tr')->assertDontSee('Find us by the old oak.')->assertDontSee('--brand:#a84533', false);
    $this->post($this->design, ['reset' => 1])->assertRedirect();
    $this->get($this->page)->assertDontSee('Find us by the old oak.');
    $this->assignment->update(['status' => 'revoked']);
    $this->post($this->design, ['color' => '#123456'])->assertNotFound();
});

it('lets the owner manage TR, delegate to an approved TR organizer and revoke independent of date access', function () {
    $roster = $this->site.'/Tr/admin/makers';
    $design = $this->site.'/Tr/admin/design';
    $ownerList = $this->hq.'/tr-makers';
    $ownerTheme = $this->hq.'/venues/'.TravelersRest::VENUE.'/design';
    $params = ['assignment' => $this->assignment->id, 'enabled' => '1'];
    $this->withSession($this->sessionUser)->get($roster)->assertForbidden();
    $this->actingAs($this->staff)->post($ownerList.'/access', $params)->assertNotFound();
    ($this->attachTR)();
    $this->get($design)->assertForbidden();
    $this->get($ownerList)->assertOk()->assertSeeText('Manage makers')->assertSeeText($this->person->email);
    $this->withSession(['status' => 'Unrelated import'])->get($ownerTheme)->assertOk()->assertSeeText('Customize page')->assertDontSeeText('Unrelated import')->assertSeeText('Upcoming events')->assertSeeText('Cedar Grove Market');
    $this->post($ownerTheme, ['color' => '#186144'])->assertRedirect()->assertSessionHasNoErrors();
    $this->get($ownerTheme)->assertSeeText('Market design saved.');
    $this->get($this->site.'/Tr')->assertDontSee('@else')->assertSee('--brand:#186144', false);
    $this->post($ownerList.'/access', $params)->assertRedirect();
    $this->withSession($this->sessionUser)->get($this->site.'/Tr/admin')->assertOk()->assertSee($roster);
    $this->get($design)->assertOk()->assertDontSee($this->person->email);
    $this->post($design, ['color' => '#943449'])->assertRedirect()->assertSessionHasNoErrors();
    $this->get($this->site.'/Tr/media')->assertSee('--brand:#943449', false);
    $this->get($roster)->assertOk()->assertDontSee($this->person->email)->assertDontSee('Grant access');
    $this->post($roster, ['action' => 'add', 'name' => 'Buttercup Farm', 'cat' => 'Farm & garden'])->assertSessionHasNoErrors()->assertRedirect();
    $maker = Maker::where('name', 'Buttercup Farm')->sole();
    $this->post($roster, ['action' => 'edit', 'maker_id' => $maker->id, 'sub' => 'Local blueberries'])->assertSessionHasNoErrors();
    $this->get($this->site.'/Tr')->assertSee('Local blueberries');
    $this->post($roster, ['action' => 'remove', 'maker_id' => $maker->id, 'confirmed' => 1])->assertSessionHasNoErrors();
    $this->get($this->site.'/Tr')->assertDontSee('Local blueberries');
    $this->get($this->site.'/Tr/claim/'.$maker->id)->assertNotFound();
    $this->post($roster, ['action' => 'restore', 'maker_id' => $maker->id])->assertSessionHasNoErrors();
    $this->get($this->site.'/Tr/claim/'.$maker->id)->assertOk();
    $this->post($ownerList.'/access', ['assignment' => $this->assignment->id, 'enabled' => 0])->assertRedirect();
    $this->post($roster, ['action' => 'remove', 'maker_id' => $maker->id, 'confirmed' => 1])->assertForbidden();
    $this->post($design, ['color' => '#333333'])->assertForbidden();
    $this->get($this->design)->assertOk();
    $this->get($this->site.'/Tr')->assertSee('Local blueberries');
});

it('shows only the next three published dates and keeps each date title separate from the venue', function () {
    ($this->attachTR)();
    $theme = $this->hq.'/venues/'.TravelersRest::VENUE.'/design';
    $this->actingAs($this->staff)->post($theme, ['display_name' => 'TR Saturday Market', 'color' => '#aa5522'])->assertRedirect();
    $this->get($this->site.'/Tr')->assertSeeText('TR Saturday Market');
    $this->get($this->site.'/Tr/media')->assertSeeText('TR Saturday Market');
    $this->assignment->update(['status' => 'revoked']);
    $this->get($this->page)->assertSee('--brand:#aa5522', false)->assertSee('<h1>Cedar Grove Market</h1>', false)->assertDontSeeText('TR Saturday Market');
    foreach ([-2, 1, 2, 3, 5] as $days) {
        $date = $this->event->replicate()->fill([
            'name' => 'Pop-up day '.$days, 'slug' => 'pop-up-day-'.$days, 'status' => $days === 1 ? 'draft' : 'published',
            'starts_at' => now()->addDays($days), 'ends_at' => now()->addDays($days)->addHour(),
        ]);
        $date->save();
        $date->source()->create(['source_key' => 'test:pop-up-'.$days, 'source_url' => 'https://example.test/fair',
            'venue_slug' => TravelersRest::VENUE, 'verified_on' => today(), 'content_hash' => hash('sha256', 'example'.$days)]);
    }
    $this->post($this->hq.'/markets/'.$this->event->id.'/design', ['color' => '#a3421a'])->assertRedirect();
    $page = $this->get($theme)->assertOk()->assertDontSeeText('Pop-up day -2')->assertDontSeeText('Pop-up day 1');
    // The announcement picker includes all upcoming dates. The preview shows the next three.
    $page->assertSeeText('Pop-up day 5');
    $preview = Str::after($page->getContent(), '<section class="sample-events">');
    expect(substr_count($preview, 'class="sample-date"'))->toBe(3)
        ->and($preview)->toContain('Pop-up day 2', 'Pop-up day 3', 'Cedar Grove Market', 'Custom design')->not->toContain('Pop-up day 5');
});

it('shows only populated visit notes and expires a weather announcement in the correct time zone', function () {
    $this->get($this->page)->assertOk()->assertDontSee('id="visit-plan"', false)->assertDontSee('class="announcement"', false);
    $this->withSession($this->sessionUser)->post($this->design, [
        'visit' => ['parking' => 'Use the west lot.', 'access' => 'Ramp at entrance B.', 'pets' => ''],
        'notice_type' => 'weather', 'notice_text' => 'Rain or shine, meet under cover.',
        'notice_until' => now('America/New_York')->toDateString(),
    ])->assertRedirect()->assertSessionHasNoErrors();
    $this->get($this->page)->assertOk()->assertSee('id="visit-plan"', false)
        ->assertSeeText('Use the west lot.')->assertSeeText('Ramp at entrance B.')->assertDontSeeText('Pet policy')
        ->assertSeeText('Rain or shine, meet under cover.');
    $this->get($this->site.'/Tr')->assertSeeText('Both lots have accessible parking.')->assertDontSeeText('Rain or shine, meet under cover.');
    $this->travelTo(now('America/New_York')->addDay()->startOfDay()->addMinute());
    $this->get($this->page)->assertDontSee('Rain or shine, meet under cover.')->assertSeeText('Use the west lot.');
    $this->post($this->design, ['visit' => ['parking' => '', 'access' => '']])->assertSessionHasNoErrors();
    $this->get($this->page)->assertDontSee('id="visit-plan"', false);
});

it('rejects cross-market targets, draft targets, stale revisions and unsafe notes', function () {
    $this->withSession($this->sessionUser)->postJson($this->design, ['notice_type' => 'update', 'notice_text' => 'Too old', 'notice_until' => '2020-01-01'])->assertUnprocessable();
    $this->postJson($this->design, ['visit' => ['parking' => '<script>bad</script>']])->assertUnprocessable();
    $this->postJson($this->design, ['visit' => ['unrelated' => 'x']])->assertUnprocessable();
    $this->postJson($this->design, ['notice_type' => 'update', 'notice_text' => 'fake', 'notice_for' => 9000])->assertForbidden();
    $venue = $this->hq.'/venues/'.TravelersRest::VENUE.'/design';
    $change = ['notice_type' => 'cancelled', 'notice_text' => 'Road closed today.'];
    $this->actingAs($this->staff)->postJson($venue, $change)->assertUnprocessable();
    $this->postJson($venue, $change + ['notice_for' => $this->event->id])->assertUnprocessable();
    ($this->attachTR)();
    $this->event->update(['status' => 'draft']);
    $this->postJson($venue, $change + ['notice_for' => $this->event->id])->assertUnprocessable();
    $this->event->update(['status' => 'published']);
    $this->post($venue, $change + ['notice_for' => $this->event->id])->assertSessionHasNoErrors();
    $this->postJson($venue, ['revision' => null, 'notice_text' => ''])->assertUnprocessable();
    $this->get($this->site.'/Tr')->assertSeeText('Road closed today.')->assertDontSee('name="going"', false);
    $this->get($this->page)->assertSeeText('Road closed today.')->assertDontSee('Add to Google Calendar');
    expect($this->event->fresh()->status)->toBe('published');
    $this->post($venue, ['notice_text' => ''])->assertSessionHasNoErrors();
    $this->get($this->site.'/Tr')->assertDontSee('Road closed today.')->assertSee('name="going"', false);
});

it('inherits visitor information and venue photos while a claimed date can override and restore its own', function () {
    ($this->attachTR)();
    $venue = $this->hq.'/venues/'.TravelersRest::VENUE.'/design';
    $banner = fn ($name) => ['file' => UploadedFile::fake()->image('photo.jpg', 750, 310), 'alt' => $name, 'x' => 35, 'y' => 74];
    $this->actingAs($this->staff)->post($venue, [
        'visit' => ['parking' => 'Park by the museum.', 'pets' => ''],
        'notice_type' => 'schedule', 'notice_text' => 'Special winter hours.', 'notice_until' => now()->addDay()->toDateString(),
        'banner_count' => 2, 'banners' => [$banner('Blue tent'), $banner('Flower stall')],
    ])->assertSessionHasNoErrors();
    $this->get($this->site.'/Tr')->assertSeeInOrder(['Blue tent', 'Flower stall'])->assertSeeText('Park by the museum.')->assertDontSeeText('Pet policy');
    $this->get($this->page)->assertSee('Flower stall')->assertSeeText('Special winter hours.')->assertSeeText('Park by the museum.');
    $this->withSession($this->sessionUser)->post($this->design, [
        'banner_count' => 1, 'banners' => [$banner('Orchard')], 'visit' => ['parking' => 'Use the gravel lot.'],
        'notice_type' => 'weather', 'notice_text' => 'Bring an umbrella.',
    ])->assertSessionHasNoErrors();
    $this->get($this->page)->assertSee('Orchard')->assertDontSee('Flower stall')->assertSeeText('Use the gravel lot.')
        ->assertSeeText('Special winter hours.')->assertSeeText('Bring an umbrella.');
    $this->get($this->site.'/Tr')->assertSee('Flower stall')->assertDontSee('Orchard')->assertSeeText('Park by the museum.')->assertSeeText('Bring an umbrella.');
    $this->post($this->design, ['reset' => 1])->assertSessionHasNoErrors();
    $this->get($this->page)->assertSee('Flower stall')->assertSeeText('Park by the museum.')->assertDontSee('Bring an umbrella.');
    $this->post($venue, ['reset' => 1])->assertSessionHasNoErrors();
    $this->get($this->site.'/Tr')->assertSee('pavilion.webp')->assertDontSee('Flower stall')->assertDontSee('Special winter hours.');
});
