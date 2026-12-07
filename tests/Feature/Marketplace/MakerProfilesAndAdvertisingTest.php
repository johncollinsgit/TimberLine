<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\LoginLink;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->staff = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    config(['marketplace.enabled' => true, 'marketplace.checkout_provider' => 'shopify', 'marketplace.host' => 'marketsandmakers.test',
        'app.url' => 'https://app.theeverbranch.test', 'marketplace.operator_user_ids' => [$this->staff->id]]);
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
    $this->host = 'https://marketsandmakers.test';
    $this->ops = 'https://app.theeverbranch.test/marketplace/operations';
    $this->owner = Identity::create(['email' => 'maker@example.test', 'active' => true]);
    $this->maker = Maker::create(['name' => 'River Maker', 'slug' => 'river', 'city' => 'Greenville', 'story' => 'The workbench', 'status' => 'approved',
        'private_details' => ['notes' => 'Private supplier record']]);
    $this->grant = fn ($maker) => Membership::create(['maker_id' => $maker->id, 'identity_id' => $this->owner->id, 'active' => true, 'role' => 'owner']);
    ($this->grant)($this->maker);
});

test('profiles publish chosen owned shops and their products without exposing unrelated businesses', function () {
    $shop = Maker::create(['name' => 'Clay Creek', 'slug' => 'clay-creek', 'status' => 'approved', 'city' => 'Easley', 'story' => 'Studio pottery']);
    $other = Maker::create(['name' => 'Private mill', 'slug' => 'other-shop', 'status' => 'approved', 'city' => 'Easley', 'story' => 'Milling timber']);
    $link = ($this->grant)($shop);
    $item = Listing::create(['maker_id' => $shop->id, 'slug' => 'clay-bowl', 'title' => 'Hand thrown clay bowl', 'category' => 'Ceramics', 'description' => 'From the kiln',
        'images' => ['https://example.test/pot.jpg'], 'price_cents' => 3400, 'status' => 'approved']);
    $endpoint = $this->host.'/maker/'.$this->maker->id.'/profile';
    $url = $this->host.'/makers/river';
    $this->post($endpoint, ['location' => 'New town'])->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->owner->id]);
    $this->get($endpoint)->assertOk()->assertSeeText('Clay Creek')->assertDontSeeText('Private mill');
    $this->post($endpoint, ['edit_businesses' => 1, 'business_ids' => [$other->id]])->assertSessionHasErrors('business_ids');
    $this->post($endpoint, ['location' => 'The Upstate', 'practice' => 'Wheel-thrown pottery', 'edit_businesses' => 1, 'business_ids' => [$shop->id]])->assertRedirect($endpoint);
    $this->get($url)->assertOk()->assertSeeText('Wheel-thrown pottery')->assertSeeText('Businesses & projects')->assertSeeText($item->title)
        ->assertSee('https://example.test/pot.jpg')->assertDontSeeText('Private supplier record')->assertDontSeeText('Private mill');
    $shop->update(['status' => 'paused']);
    $this->get($url)->assertDontSeeText('Clay Creek')->assertDontSeeText($item->title);
    $shop->update(['status' => 'approved']);
    $link->update(['active' => false]);
    $this->get($url)->assertDontSeeText('Clay Creek')->assertDontSeeText($item->title);
    expect($this->maker->fresh()->private_details['notes'])->toBe('Private supplier record');
});

test('photo uploads generate a public gallery for approved makers and removal revokes access', function () {
    Storage::fake('local');
    $endpoint = $this->host.'/maker/'.$this->maker->id.'/photos';
    $this->withSession(['marketplace_identity' => $this->owner->id])->post($endpoint, ['caption' => 'Trimming a new bowl', 'photo' => UploadedFile::fake()->image('bowl.png', 120, 80)])->assertRedirect();
    $id = array_key_first($this->maker->fresh()->private_details['public_profile']['photos']);
    $image = $this->host.'/makers/river/photos/'.$id;
    $this->get($this->host.'/makers/river')->assertSeeText('Trimming a new bowl')->assertSee($image);
    $this->get($image)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $this->maker->update(['status' => 'paused']);
    $this->get($image)->assertNotFound();
    $this->delete($endpoint.'/'.$id)->assertRedirect();
    $this->maker->update(['status' => 'approved']);
    $this->get($image)->assertNotFound();
    $this->get($this->host.'/makers/river')->assertDontSeeText('Trimming a new bowl');
});

test('maker recruitment uses the approved invitation and first party editorial starting points', function () {
    foreach (['/', '/sell'] as $path) {
        $this->get($this->host.$path)->assertOk()->assertSeeText('Sell your products, find new customers, find great markets, find your maker friends.')
            ->assertSeeText('by Evergrove Software')->assertDontSeeText('Keep your website');
    }
    $this->maker->update(['slug' => 'free-range-humanity-d8xcnj']);
    $this->get($this->host.'/makers/free-range-humanity-d8xcnj')->assertOk()->assertSeeText('Started as a podcast around 2017');
});

test('advertising inquiries stay with the owner and operators can review then replace a verified daily report', function () {
    $campaign = ['placement' => 'maker_feed', 'title' => 'Spring mugs', 'brief' => 'Studio photo from kiln day', 'budget' => 60, 'desired_start' => today()->toDateString()];
    $endpoint = $this->host.'/maker/'.$this->maker->id.'/advertising';
    $this->post($endpoint, $campaign)->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->owner->id])->post($endpoint, $campaign)->assertRedirect();
    $inquiry = DB::table('marketplace_ad_requests')->sole();
    expect($inquiry->budget_cents)->toBe(6000)->and($inquiry->status)->toBe('requested');
    $this->get($this->host.'/advertising')->assertOk()->assertSeeText('Spring mugs')->assertSeeText('Local Ad');
    $this->withSession(['marketplace_identity' => null])->get($this->host.'/advertising?maker='.$this->maker->id)->assertDontSeeText('Spring mugs');
    $review = $this->ops.'/advertising/'.$inquiry->id;
    $this->actingAs(User::factory()->create())->post($review, ['status' => 'reviewing', 'response' => 'Planning placement'])->assertForbidden();
    $this->actingAs($this->staff)->post($review, ['status' => 'reviewing', 'response' => 'Planning placement'])->assertRedirect();
    $this->get($this->ops.'/advertising')->assertOk()->assertSeeText('Spring mugs');
    $data = ['report_date' => today()->toDateString(), 'evidence' => 'Verified impression report', 'impressions' => 31];
    $this->post($review.'/report', $data)->assertRedirect();
    $this->post($review.'/report', array_replace($data, ['impressions' => 37]))->assertRedirect();
    $report = DB::table('marketplace_ad_reports')->sole();
    expect($report->impressions)->toBe(37)->and($report->spend_cents)->toBeNull();
});

test('only an operator can verify and revoke a retailer and unrelated private data survives', function () {
    $endpoint = $this->ops.'/makers/'.$this->maker->id.'/retail-benefit';
    $grant = ['action' => 'grant', 'expires_on' => now()->addMonth()->toDateString(), 'reference' => 'Verified membership reference'];
    $this->actingAs(User::factory()->create())->post($endpoint, $grant)->assertForbidden();
    $this->actingAs($this->staff)->post($endpoint, $grant)->assertRedirect();
    expect($this->maker->fresh()->hasRetailFeeBenefit())->toBeTrue();
    $this->travel(40)->days();
    expect($this->maker->fresh()->hasRetailFeeBenefit())->toBeFalse();
    $this->travelBack();
    $this->post($endpoint, ['action' => 'revoke', 'reference' => 'Ended membership'])->assertRedirect();
    $maker = $this->maker->fresh();
    expect($maker->hasRetailFeeBenefit())->toBeFalse()->and($maker->private_details['notes'])->toBe('Private supplier record');
});

test('role sign in lands the verified owner in their workspace and checks organizer access', function () {
    $consume = function (string $role) {
        $token = Str::random(64);
        LoginLink::create(['email' => $this->owner->email, 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addMinutes(15)]);

        return $this->post($this->host.'/account/verify/'.$token, ['role' => $role]);
    };
    $consume('maker')->assertRedirect($this->host.'/maker/'.$this->maker->id);
    $consume('market')->assertRedirect($this->host.'/organizer');
    $this->get($this->host.'/organizer')->assertRedirect($this->host.'/organizer/setup');
});

test('no-charge Local Ad needs independent review and exact maker approval, expires, and counts bounded first-party visits', function (): void {
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-07 16:00:00', 'UTC'));
    $listing = Listing::create(['maker_id' => $this->maker->id, 'slug' => 'pilot-bowl', 'title' => 'Kiln bowl', 'category' => 'Ceramics', 'description' => 'Clay bowl', 'price_cents' => 3200,
        'images' => ['https://example.test/original-bowl.jpg'], 'status' => 'approved']);
    $foreign = Maker::create(['name' => 'Other shop', 'slug' => 'other', 'story' => 'A studio', 'city' => 'Easley', 'status' => 'approved']);
    $otherListing = Listing::create(['maker_id' => $foreign->id, 'slug' => 'foreign', 'title' => 'Other item', 'description' => 'Other studio', 'category' => 'Art', 'images' => [], 'price_cents' => 2200, 'status' => 'approved']);
    $campaign = DB::table('marketplace_ad_requests')->insertGetId(['maker_id' => $this->maker->id, 'placement' => 'maker_feed', 'title' => 'Studio open house', 'brief' => 'Bowl launch', 'budget_cents' => 9000, 'desired_start' => '2026-12-07', 'status' => 'reviewing', 'created_at' => now(), 'updated_at' => now()]);
    $proposal = ['listing_id' => $listing->id, 'headline' => 'A bowl for broth', 'copy' => 'Visit River Maker’s winter selection.', 'starts_on' => '2026-12-07', 'ends_on' => '2026-12-09'];
    $ops = $this->ops.'/advertising/'.$campaign.'/proposal';
    $decide = $this->host.'/maker/'.$this->maker->id.'/advertising/'.$campaign.'/decision';
    $this->withHeader('User-Agent', 'Mozilla/5.0 LocalTest')->actingAs($this->staff);
    $this->post($ops, [...$proposal, 'listing_id' => $otherListing->id])->assertNotFound();
    $this->post($ops, $proposal)->assertRedirect();
    $ad = \App\Models\Marketplace\LocalAd::findOrFail($campaign);
    $owner = \App\Models\User::factory()->create();
    $this->actingAs($owner)->get($this->host.'/')->assertDontSee('A bowl for broth');
    $this->withSession(['marketplace_identity' => $this->owner->id])->get($this->host.'/advertising?maker='.$this->maker->id)->assertSee('Approve Local Ad')->assertSee('maximum charge');
    $this->post($decide, ['decision' => 'approve', 'revision' => (string) Str::uuid(), 'consent' => '1'])->assertConflict();
    $this->post($decide, ['decision' => 'approve', 'revision' => $ad->revision])->assertSessionHasErrors('consent');
    $this->post($decide, ['decision' => 'approve', 'revision' => $ad->revision, 'consent' => '1'])->assertRedirect();
    $this->get($this->host.'/')->assertDontSee('A bowl for broth');
    $this->withSession(['marketplace_identity' => null])->get($this->host.'/?feed=following')->assertDontSee('A bowl for broth');
    $this->withHeader('User-Agent', 'PreviewBot')->get($this->host.'/')->assertDontSee('A bowl for broth');
    $home = $this->withHeader('User-Agent', 'Mozilla/5.0 LocalTest')->get($this->host.'/')->assertOk()->assertSeeInOrder(['Local Ad', 'River Maker', 'A bowl for broth'])->assertSee('/products/pilot-bowl');
    $ticket = $home->viewData('localAd');
    $this->withCookie(config('session.cookie'), session()->getId());
    $measure = $this->host.'/local-ads/'.$campaign.'/measure';
    $event = ['kind' => 'view', 'issued' => $ticket['issued'], 'token' => $ticket['token']];
    $visit = $this->host.'/local-ads/'.$campaign.'/visit';
    $click = ['listing_id' => $listing->id, 'issued' => $ticket['issued'], 'token' => $ticket['token']];
    $this->post($measure, $event)->assertNoContent();
    expect(DB::table('marketplace_local_ad_days')->count())->toBe(0);
    $this->travel(2)->seconds();
    $this->post($measure, [...$event, 'token' => str_repeat('x', 64)])->assertNoContent();
    $this->post($visit, $click)->assertRedirect($this->host.'/products/pilot-bowl');
    expect(DB::table('marketplace_local_ad_days')->count())->toBe(0);
    $this->post($measure, $event)->assertNoContent();
    $this->post($measure, $event)->assertNoContent();
    $this->post($visit, $click)->assertRedirect($this->host.'/products/pilot-bowl');
    $this->post($visit, $click)->assertRedirect($this->host.'/products/pilot-bowl');
    expect((int) DB::table('marketplace_local_ad_days')->value('views'))->toBe(1)->and((int) DB::table('marketplace_local_ad_days')->value('clicks'))->toBe(1);
    $this->get($this->host.'/')->assertDontSee('A bowl for broth');
    $this->defaultCookies = [];
    $this->withSession(['marketplace_identity' => $this->owner->id])->get($this->host.'/advertising?maker='.$this->maker->id)->assertSee('1 measured view')->assertDontSee('viewer_key');
    $this->actingAs($this->staff)->post($ops, [...$proposal, 'copy' => 'New review needed'])->assertRedirect();
    expect($ad->fresh()->status)->toBe('proposed')->and($ad->fresh()->approved_by)->toBeNull();
    $this->actingAs($owner)->post($decide, ['decision' => 'approve', 'revision' => $ad->revision, 'consent' => '1'])->assertConflict();
    $this->post($decide, ['decision' => 'approve', 'revision' => $ad->fresh()->revision, 'consent' => '1'])->assertRedirect();
    $this->travel(1)->day();
    $this->withSession(['marketplace_identity' => null])->get($this->host.'/')->assertSee('A bowl for broth');
    $listing->update(['images' => ['https://example.test/different.jpg']]);
    $this->get($this->host.'/')->assertDontSee('A bowl for broth');
    $listing->update(['images' => ['https://example.test/original-bowl.jpg']]);
    $other = DB::table('marketplace_ad_requests')->insertGetId(['maker_id' => $this->maker->id, 'placement' => 'maker_feed', 'title' => 'Second placement', 'brief' => 'Alternate booking', 'budget_cents' => 0, 'desired_start' => '2026-12-08', 'status' => 'reviewing', 'created_at' => now(), 'updated_at' => now()]);
    $this->actingAs($this->staff)->post($this->ops.'/advertising/'.$other.'/proposal', [...$proposal, 'starts_on' => '2026-12-08'])->assertRedirect();
    $otherAd = \App\Models\Marketplace\LocalAd::findOrFail($other);
    $otherDecision = $this->host.'/maker/'.$this->maker->id.'/advertising/'.$other.'/decision';
    $this->actingAs($owner)->withSession(['marketplace_identity' => $this->owner->id])->post($otherDecision, ['decision' => 'approve', 'revision' => $otherAd->revision, 'consent' => '1'])->assertConflict();
    $this->post($decide, ['decision' => 'withdraw', 'revision' => $ad->fresh()->revision])->assertRedirect();
    $this->withSession(['marketplace_identity' => null])->get($this->host.'/')->assertDontSee('A bowl for broth');
    $this->withSession(['marketplace_identity' => $this->owner->id])->post($otherDecision, ['decision' => 'approve', 'revision' => $otherAd->revision, 'consent' => '1'])->assertRedirect();
    $this->withSession(['marketplace_identity' => null])->get($this->host.'/')->assertSee('A bowl for broth');
    $this->travel(2)->days();
    $this->get($this->host.'/')->assertDontSee('A bowl for broth');
    expect(DB::table('marketplace_ad_reports')->count())->toBe(0)->and(\App\Models\Marketplace\Order::count())->toBe(0);
});
