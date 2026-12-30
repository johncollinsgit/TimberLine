<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\LoginLink;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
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

test('the public Maker Plus badge follows the shop’s current access without replacing its name or controls', function () {
    $shop = $this->host.'/makers/river';
    $this->get($shop)->assertOk()->assertDontSee('mm-plus-badge');
    $trial = DB::table('maker_plus_trials')->where('maker_id', $this->maker->id);
    $trial->insert(['maker_id' => $this->maker->id, 'started_at' => now()->addDay(), 'ends_at' => now()->addDays(31)]);
    $this->get($shop)->assertOk()->assertDontSee('mm-plus-badge');
    $trial->update(['started_at' => now(), 'ends_at' => now()->addDays(30)]);
    $this->get($shop.'?visitor=1')->assertOk()
        ->assertSeeInOrder(['<h1>River Maker</h1>', 'class="mm-plus-badge"', 'aria-label="Sign in to follow River Maker"'], false)
        ->assertDontSee('Private supplier record')->assertDontSee('trial ends')->assertDontSee($this->owner->email);
    $this->maker->update(['status' => 'paused']);
    $this->get($shop)->assertNotFound();
    $this->maker->update(['status' => 'approved']);
    $trial->update(['ends_at' => now()]);
    $this->get($shop)->assertOk()->assertDontSee('mm-plus-badge');
});

test('verified Maker and Organizer roles remain free and only selected active Plus shops get a badge', function () {
    config(['marketplace.basket_design_preview' => true]);
    $membership = Membership::sole();
    $free = ($this->grant)(Maker::create(['slug' => 'paper', 'name' => 'Paper Mill', 'city' => 'Easley', 'story' => 'Cards', 'status' => 'approved']));
    $hidden = ($this->grant)(Maker::create(['slug' => 'pottery', 'name' => 'Hidden Pottery', 'city' => 'Easley', 'story' => 'Mugs', 'status' => 'approved']));
    $market = Market::create(['name' => 'Kiln Fair', 'slug' => 'kiln-fair', 'status' => 'published',
        'address' => 'Market Square', 'starts_at' => now()->addWeek(), 'ends_at' => now()->addWeek()->addHours(3),
        'created_by' => $this->staff->id, 'timezone' => 'America/New_York']);
    $organizer = MarketOrganizer::create(['market_id' => $market->id, 'identity_id' => $this->owner->id,
        'requested_name' => 'Private contact', 'status' => 'approved', 'reviewed_by' => $this->staff->id]);
    $profile = $this->host.'/community/network/profiles/person/'.$this->owner->id;
    DB::table('marketplace_social_people')->insert(['identity_id' => $this->owner->id, 'public_name' => 'River Potter', 'discoverable' => true,
        'showcase' => json_encode(['affiliations' => ['maker:'.$membership->id, 'maker:'.$free->id, 'market:'.$organizer->id]])]);
    foreach ([$this->maker->id, $hidden->maker_id] as $id) {
        DB::table('maker_plus_trials')->insert(['maker_id' => $id, 'started_at' => now(), 'ends_at' => now()->addDays(30)]);
    }

    DB::enableQueryLog();
    $page = $this->get($profile)->assertOk()->assertSee('Verified Maker · View shop')->assertSee('Verified Organizer · View markets')
        ->assertSee('Paper Mill')->assertSee('Kiln Fair')->assertDontSee('Hidden Pottery')->assertDontSee('Private contact');
    $queries = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'maker_plus_trials'));
    DB::disableQueryLog();
    expect($queries)->toHaveCount(1);
    $document = new DOMDocument;
    $document->loadHTML($page->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    expect($xpath->query('//div[@class="sp-roles"]//span[@class="mm-plus-badge"]')->length)->toBeGreaterThan(0)
        ->and($xpath->query('//a[@class="sp-shop-name"]//span[@class="mm-plus-badge"]')->length)->toBe(1);
    foreach ($xpath->query('//span[@class="mm-plus-badge"]') as $badge) {
        expect($xpath->evaluate('string(ancestor::a/@href)', $badge))->toBe($this->host.'/makers/river');
    }

    $membership->update(['active' => false]);
    $this->get($profile)->assertOk()->assertDontSee('mm-plus-badge')->assertDontSee('River Maker')
        ->assertSee('Verified Maker · View shop')->assertSee('Verified Organizer · View markets');
});

test('an owner can explicitly publish a separate introduction without exposing their account or creating another business', function () {
    $this->owner->update(['name' => 'Private legal name']);
    DB::table('marketplace_customer_profiles')->insert(['identity_id' => $this->owner->id, 'town' => 'Private town', 'bio' => 'Private biography', 'photo' => base64_encode('Private photo')]);
    $business = $this->host.'/makers/'.$this->maker->slug;
    $edit = $this->host.'/maker/'.$this->maker->id.'/profile';
    $save = $edit.'/person';
    $listing = Listing::create(['maker_id' => $this->maker->id, 'slug' => 'cup', 'title' => 'Handmade cup', 'category' => 'Ceramics', 'description' => 'Little cup',
        'price_cents' => 999, 'images' => [], 'shipping' => true, 'status' => 'approved']);
    $goods = $this->host.'/products/'.$listing->slug;
    $this->get($edit)->assertForbidden();
    $this->post($save, ['mode' => 'card', 'public_name' => 'Unverified'])->assertForbidden();
    $this->get($business)->assertDontSee('Behind the business')->assertDontSee('Private legal name');
    $this->withSession(['marketplace_identity' => $this->owner->id])->get($edit)->assertOk()->assertSee('Create a personal introduction')->assertDontSee('Private legal name');
    $this->post($save, ['mode' => 'card', 'public_name' => 'Clay Artist', 'introduction' => 'I throw cups.'])->assertRedirect();
    $key = $this->maker->fresh()->private_details['public_profile']['person_attachment']['key'];
    $card = $business.'/person/'.$key;
    foreach ([$business, $goods] as $path) {
        $this->get($path)->assertOk()->assertSee($card)->assertSee('Clay Artist')->assertDontSee($this->owner->email);
    }
    $this->get($card)->assertOk()->assertSee('I throw cups.')->assertDontSee('Private legal name')->assertDontSee('Private biography')->assertDontSee('Private town');
    $this->get($card.'/photo')->assertNotFound();
    $this->post($save, ['mode' => 'card', 'public_name' => 'Clay Artist', 'photo' => UploadedFile::fake()->image('portrait.jpg', 100, 95)])->assertRedirect();
    $this->get($card)->assertOk()->assertSee($card.'/photo');
    $this->get($card.'/photo')->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $membership = Membership::where(['maker_id' => $this->maker->id, 'identity_id' => $this->owner->id])->sole();
    $membership->update(['active' => false]);
    $this->get($card)->assertNotFound();
    $this->get($card.'/photo')->assertNotFound();
    $this->get($goods)->assertDontSee('Clay Artist');
    $this->post($save, ['mode' => 'off'])->assertForbidden();
    $membership->update(['active' => true]);
    $this->post($save, ['mode' => 'card', 'public_name' => 'Clay Artist', 'remove_photo' => 1])->assertRedirect();
    $this->get($card.'/photo')->assertNotFound();
    $this->post($save, ['mode' => 'off'])->assertRedirect();
    $this->get($card)->assertNotFound();
    $this->get($business)->assertDontSee('Behind the business');
    $this->post($save, ['mode' => 'card', 'public_name' => 'New intro'])->assertRedirect();
    $this->get($card)->assertNotFound();
    expect(Maker::count())->toBe(1)->and($this->maker->fresh()->private_details['notes'])->toBe('Private supplier record');
});

test('a shop, its goods and a market date link back only to selected and currently approved public roles', function () {
    config(['marketplace.basket_design_preview' => true]);
    $market = Market::create(['name' => 'Kiln Fair', 'slug' => 'kiln-fair', 'status' => 'published',
        'address' => 'Market Square', 'starts_at' => now()->addWeek(), 'ends_at' => now()->addWeek()->addHours(3),
        'created_by' => $this->staff->id, 'timezone' => 'America/New_York']);
    $assignment = MarketOrganizer::create(['market_id' => $market->id, 'identity_id' => $this->owner->id,
        'requested_name' => 'Private contact', 'status' => 'approved', 'reviewed_by' => $this->staff->id]);
    $membership = Membership::sole();
    $listing = Listing::create(['maker_id' => $this->maker->id, 'slug' => 'bowl', 'title' => 'Clay bowl', 'category' => 'Ceramics',
        'description' => 'From the kiln', 'price_cents' => 3400, 'images' => [], 'shipping' => true, 'status' => 'approved']);
    $shop = $this->host.'/makers/'.$this->maker->slug;
    $goods = $this->host.'/products/'.$listing->slug;
    $date = $this->host.'/markets/'.$market->slug;
    $profile = $this->host.'/community/network/profiles/person/'.$this->owner->id;
    $prefs = DB::table('marketplace_social_people')->where('identity_id', $this->owner->id);
    $prefs->insert(['identity_id' => $this->owner->id, 'public_name' => 'River Potter', 'discoverable' => true]);
    $this->withSession(['marketplace_identity' => $this->owner->id])->post($this->host.'/maker/'.$this->maker->id.'/profile/person',
        ['mode' => 'card', 'public_name' => 'The artist'])->assertRedirect();
    $card = $shop.'/person/'.$this->maker->fresh()->private_details['public_profile']['person_attachment']['key'];
    $this->withSession(['marketplace_identity' => null])->get($card)->assertOk()->assertDontSee($profile);
    $this->get($shop)->assertOk()->assertDontSee($profile);
    $this->get($date)->assertOk()->assertDontSee($profile);
    $prefs->update(['showcase' => json_encode(['affiliations' => ['maker:'.$membership->id]])]);
    $this->get($shop)->assertSee($profile);
    $this->get($card)->assertOk()->assertSee($profile);
    $this->get($date)->assertDontSee($profile);
    $prefs->update(['showcase' => json_encode(['affiliations' => ['maker:'.$membership->id, 'market:'.$assignment->id]])]);
    foreach ([$shop, $goods, $date] as $url) {
        $this->get($url)->assertOk()->assertSee($profile)->assertSeeText('River Potter')
            ->assertDontSee('Private contact')->assertDontSee($this->owner->email);
    }
    $viewer = Identity::create(['email' => 'spectator@example.test', 'active' => true]);
    DB::table('marketplace_friendships')->insert(['actor_kind' => 'person', 'low_id' => $this->owner->id,
        'high_id' => $viewer->id, 'low_blocked' => true]);
    $this->withSession(['marketplace_identity' => $viewer->id]);
    $this->get($card)->assertNotFound();
    foreach ([$shop, $shop.'?visitor=1', $goods, $date] as $url) {
        $this->get($url)->assertOk()->assertDontSee($profile)->assertDontSeeText('River Potter');
    }
    $this->withSession(['marketplace_identity' => null]);
    $prefs->update(['discoverable' => false]);
    $this->get($shop)->assertDontSee($profile);
    $this->get($date)->assertDontSee($profile);
    $prefs->update(['discoverable' => true]);
    $membership->update(['active' => false]);
    $assignment->update(['status' => 'revoked']);
    $this->get($shop)->assertOk()->assertDontSee($profile);
    $this->get($date)->assertOk()->assertDontSee($profile);
});

test('shared ownership and a featured business never attach a person without the business owner choosing it', function () {
    $page = Maker::create(['name' => 'River Person', 'slug' => 'river-person', 'city' => '', 'story' => 'Already public', 'status' => 'approved']);
    $other = Maker::create(['name' => 'Other Page', 'slug' => 'other-page', 'city' => '', 'story' => 'Other maker', 'status' => 'approved']);
    $member = Membership::create(['maker_id' => $page->id, 'identity_id' => $this->owner->id, 'role' => 'owner', 'active' => true]);
    $business = $this->host.'/makers/'.$this->maker->slug;
    $save = $this->host.'/maker/'.$this->maker->id.'/profile/person';
    $this->withSession(['marketplace_identity' => $this->owner->id])->post($this->host.'/maker/'.$page->id.'/profile', ['edit_businesses' => 1, 'business_ids' => [$this->maker->id]])->assertRedirect();
    $this->get($business)->assertDontSee($page->name);
    $this->post($save, ['mode' => 'page', 'page_id' => $other->id])->assertSessionHasErrors('page_id');
    $this->post($save, ['mode' => 'page', 'page_id' => $this->maker->id])->assertSessionHasErrors('page_id');
    $this->post($save, ['mode' => 'page', 'page_id' => $page->id])->assertRedirect();
    $this->get($business)->assertSee($page->name)->assertSee($this->host.'/makers/'.$page->slug);
    $member->update(['active' => false]);
    $this->get($business)->assertDontSee($page->name);
    $member->update(['active' => true]);
    $page->update(['status' => 'suspended']);
    $this->get($business)->assertDontSee($page->name);
});

test('photo uploads generate a public gallery for approved makers and removal revokes access', function () {
    Storage::fake('local');
    $endpoint = $this->host.'/maker/'.$this->maker->id.'/photos';
    $this->withSession(['marketplace_identity' => $this->owner->id])->post($endpoint, ['caption' => 'Trimming a new bowl', 'photo' => UploadedFile::fake()->image('bowl.png', 120, 80)])->assertRedirect();
    $id = array_key_first($this->maker->fresh()->private_details['public_profile']['photos']);
    $image = $this->host.'/makers/river/photos/'.$id;
    $this->get($this->host.'/makers/river')->assertSeeText('Trimming a new bowl')->assertSee($image);
    $this->get($image)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $preview = $endpoint.'/'.$id;
    $this->maker->update(['status' => 'paused']);
    $this->get($image)->assertNotFound();
    $this->get($this->host.'/maker/'.$this->maker->id.'/profile')->assertSee($preview);
    $this->get($preview)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $this->withSession(['marketplace_identity' => null])->get($preview)->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->owner->id]);
    $this->delete($endpoint.'/'.$id)->assertRedirect();
    $this->maker->update(['status' => 'approved']);
    $this->get($image)->assertNotFound();
    $this->get($this->host.'/makers/river')->assertDontSeeText('Trimming a new bowl');
});

test('maker recruitment uses the approved invitation and first party editorial starting points', function () {
    $this->get($this->host.'/')->assertOk()->assertSeeText('Become a Maker')
        ->assertDontSee('data-maker-invitation')->assertSeeText('Add Your Market')->assertDontSeeText('Keep your website');
    $this->get($this->host.'/sell')->assertOk()->assertSeeText('Become a Maker')->assertSeeText('Watch the makers')
        ->assertSeeText('by Evergrove Software')->assertDontSeeText('Keep your website');
    $this->maker->update(['slug' => 'free-range-humanity-d8xcnj']);
    $this->get($this->host.'/makers/free-range-humanity-d8xcnj')->assertOk()->assertSeeText('Started as a podcast around 2017');
});

test('paid video packages stay hidden by default for visitors and makers without hiding advertising', function () {
    expect(config('marketplace.promo_video_packages'))->toBeFalse();
    $withoutPackages = fn ($page) => $page->assertOk()->assertDontSee('promo-video')
        ->assertDontSee('evergrovesoftware.com/services/media')->assertDontSeeText('Evergrove promotional videos')
        ->assertDontSeeText('View packages')->assertDontSeeText('$199')->assertDontSeeText('$499');
    $withoutPackages($this->get($this->host.'/advertising?promo_video_packages=1')->assertSeeText('Reach local shoppers'));
    $withoutPackages($this->withSession(['marketplace_identity' => $this->owner->id])
        ->get($this->host.'/advertising?maker='.$this->maker->id)->assertSeeText('Advertising'));
    $this->assertDatabaseCount('marketplace_ad_requests', 0);
    $this->assertDatabaseCount('service_inquiries', 0);
});

test('the video package link displays the current public prices without forwarding shop data', function () {
    config(['marketplace.promo_video_packages' => true]);
    $link = 'href="https://evergrovesoftware.com/services/media?via=maker-and-basket#cost-media" rel="noreferrer"';
    $this->get($this->host.'/advertising')->assertOk()->assertSee($link, false)->assertSeeText('One short for $199 or three for $499');
    $this->withSession(['marketplace_identity' => $this->owner->id])
        ->get($this->host.'/advertising?maker='.$this->maker->id)->assertOk()->assertSee($link, false);
    $this->assertDatabaseCount('marketplace_ad_requests', 0);
    $this->assertDatabaseCount('service_inquiries', 0);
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
    $this->post($this->ops.'/advertising/'.$campaign.'/report', ['report_date' => '2026-12-07',
        'evidence' => 'Example invoice', 'spend_cents' => 1])->assertSessionHasErrors('spend_cents');
    $ad = \App\Models\Marketplace\LocalAd::findOrFail($campaign);
    $owner = \App\Models\User::factory()->create();
    $this->actingAs($owner)->get($this->host.'/stories')->assertDontSee('A bowl for broth');
    $this->withSession(['marketplace_identity' => $this->owner->id])->get($this->host.'/advertising?maker='.$this->maker->id)->assertSee('Approve Local Ad')->assertSee('maximum charge');
    $this->post($decide, ['decision' => 'approve', 'revision' => (string) Str::uuid(), 'consent' => '1'])->assertConflict();
    $this->post($decide, ['decision' => 'approve', 'revision' => $ad->revision])->assertSessionHasErrors('consent');
    $this->post($decide, ['decision' => 'approve', 'revision' => $ad->revision, 'consent' => '1'])->assertRedirect();
    $this->get($this->host.'/stories')->assertDontSee('A bowl for broth');
    $this->withSession(['marketplace_identity' => null])->get($this->host.'/?feed=following')->assertDontSee('A bowl for broth');
    $this->withHeader('User-Agent', 'PreviewBot')->get($this->host.'/stories')->assertDontSee('A bowl for broth');
    foreach (range(1, 8) as $number) {
        $otherListing->replicate()->fill(['slug' => 'extra-'.$number])->save();
    }
    $this->withHeader('User-Agent', 'Mozilla/5.0 LocalTest')->get($this->host.'/?posts=2')->assertOk()->assertDontSee('A bowl for broth');
    $this->getJson($this->host.'/?posts=2')->assertOk()->assertJsonPath('page', 2)->assertDontSee('A bowl for broth');
    $home = $this->get($this->host.'/stories')->assertOk()->assertSeeInOrder(['Local Ad', 'River Maker', 'A bowl for broth'])->assertSee('/products/pilot-bowl');
    expect(substr_count($home->getContent(), 'data-local-ad-link'))->toBe(1);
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
    $this->get($this->host.'/stories')->assertDontSee('A bowl for broth');
    $this->defaultCookies = [];
    $this->withSession(['marketplace_identity' => $this->owner->id])->get($this->host.'/advertising?maker='.$this->maker->id)->assertSee('1 measured view')->assertSee('Click-through rate (CTR)')->assertSee('100.00%')->assertDontSee('viewer_key');
    $this->actingAs($this->staff)->post($ops, [...$proposal, 'copy' => 'New review needed'])->assertRedirect();
    expect($ad->fresh()->status)->toBe('proposed')->and($ad->fresh()->approved_by)->toBeNull();
    $this->actingAs($owner)->post($decide, ['decision' => 'approve', 'revision' => $ad->revision, 'consent' => '1'])->assertConflict();
    $this->post($decide, ['decision' => 'approve', 'revision' => $ad->fresh()->revision, 'consent' => '1'])->assertRedirect();
    $this->travel(1)->day();
    $this->withSession(['marketplace_identity' => null])->get($this->host.'/stories')->assertSee('A bowl for broth');
    $listing->update(['images' => ['https://example.test/different.jpg']]);
    $this->get($this->host.'/stories')->assertDontSee('A bowl for broth');
    $listing->update(['images' => ['https://example.test/original-bowl.jpg']]);
    $other = DB::table('marketplace_ad_requests')->insertGetId(['maker_id' => $this->maker->id, 'placement' => 'maker_feed', 'title' => 'Second placement', 'brief' => 'Alternate booking', 'budget_cents' => 0, 'desired_start' => '2026-12-08', 'status' => 'reviewing', 'created_at' => now(), 'updated_at' => now()]);
    $this->actingAs($this->staff)->post($this->ops.'/advertising/'.$other.'/proposal', [...$proposal, 'starts_on' => '2026-12-08'])->assertRedirect();
    $otherAd = \App\Models\Marketplace\LocalAd::findOrFail($other);
    $otherDecision = $this->host.'/maker/'.$this->maker->id.'/advertising/'.$other.'/decision';
    $this->actingAs($owner)->withSession(['marketplace_identity' => $this->owner->id])->post($otherDecision, ['decision' => 'approve', 'revision' => $otherAd->revision, 'consent' => '1'])->assertConflict();
    $this->post($decide, ['decision' => 'withdraw', 'revision' => $ad->fresh()->revision])->assertRedirect();
    $this->withSession(['marketplace_identity' => null])->get($this->host.'/stories')->assertDontSee('A bowl for broth');
    $this->withSession(['marketplace_identity' => $this->owner->id])->post($otherDecision, ['decision' => 'approve', 'revision' => $otherAd->revision, 'consent' => '1'])->assertRedirect();
    $this->withSession(['marketplace_identity' => null])->get($this->host.'/stories')->assertSee('A bowl for broth');
    $this->travel(2)->days();
    $this->get($this->host.'/stories')->assertDontSee('A bowl for broth');
    expect(DB::table('marketplace_ad_reports')->count())->toBe(0)->and(\App\Models\Marketplace\Order::count())->toBe(0);
});

test('a corrected campaign day preserves prior measurements and cannot overspend across days', function () {
    $id = DB::table('marketplace_ad_requests')->insertGetId(['maker_id' => $this->maker->id, 'placement' => 'market', 'title' => 'Opening week', 'brief' => 'Spring market', 'budget_cents' => 7500,
        'desired_start' => today()->subDays(2)->toDateString(), 'status' => 'reviewing', 'created_at' => now(), 'updated_at' => now()]);
    $url = $this->ops.'/advertising/'.$id.'/report';
    $day = ['report_date' => today()->subDay()->toDateString(), 'evidence' => 'Internal report 1'];
    $next = ['report_date' => today()->toDateString(), 'evidence' => 'Internal report 2'];
    $this->actingAs($this->staff)->post($url, $day + ['spend_cents' => 6000, 'impressions' => 12])->assertSessionHasNoErrors();
    $this->post($url, $day + ['clicks' => 3, 'spend_cents' => ''])->assertSessionHasNoErrors();
    $this->post($url, $next + ['spend_cents' => 1501])->assertSessionHasErrors('spend_cents');
    $this->post($url, $next + ['impressions' => 9])->assertSessionHasNoErrors();
    $this->get($this->ops.'/advertising')->assertOk()->assertSeeText('60.00 reported spend')->assertSeeText('1 day awaiting verification');
    $this->post($url, $next + ['spend_cents' => 1500])->assertSessionHasNoErrors();
    $this->post($url, $day + ['spend_cents' => 6001])->assertSessionHasErrors('spend_cents');
    foreach ([1, 2] as $attempt) {
        $this->post($url, $day + ['spend_cents' => 5500])->assertSessionHasNoErrors();
    }
    $reports = DB::table('marketplace_ad_reports')->orderBy('report_date')->get();
    expect($reports)->toHaveCount(2)->and($reports->sum('spend_cents'))->toBe(7000)
        ->and($reports->first()->impressions)->toBe(12)->and($reports->first()->clicks)->toBe(3);
    $this->withSession(['marketplace_identity' => $this->owner->id])->get($this->host.'/advertising')
        ->assertOk()->assertSeeText('70.00 reported spend')->assertDontSeeText('Internal report')->assertDontSeeText('awaiting verification');
});

test('operators can rehearse four rates and proportional credits without booking, billing or changing reports', function () {
    $endpoint = $this->ops.'/advertising/rehearse';
    $data = ['version' => 1, 'promised' => 100, 'delivered' => 80, 'elapsed' => 7, 'duration' => 7];
    $this->actingAs(User::factory()->create())->post($endpoint, $data + ['placement' => 'shop'])->assertForbidden();
    $this->actingAs($this->staff);
    foreach (['shop' => 2500, 'mondays' => 5000, 'market' => 7500, 'region' => 20000] as $key => $price) {
        $this->post($endpoint, $data + ['placement' => $key, 'price' => 1])->assertRedirect()
            ->assertSessionHas('ad_preview.price', $price)->assertSessionHas('ad_preview.credit', intdiv($price, 5))
            ->assertSessionHas('ad_preview.net', $price - intdiv($price, 5));
        $this->get($this->ops.'/advertising')->assertOk()->assertSeeText('Suggested credit')->assertSeeText('80 views');
    }
    $form = $data + ['placement' => 'market'];
    $this->post($endpoint, ['version' => 99] + $form)->assertConflict();
    $this->post($endpoint, ['elapsed' => 8] + $form)->assertSessionHasErrors('elapsed');
    $this->post($endpoint, ['elapsed' => 3, 'delivered' => 40] + $form)
        ->assertSessionHas('ad_preview', fn ($preview) => $preview['behind'] === 3 && $preview['credit'] === null);
    $this->post($endpoint, ['delivered' => 200] + $form)->assertSessionHas('ad_preview.credit', 0);
    $this->post($endpoint, ['delivered' => 0] + $form)->assertSessionHas('ad_preview.net', 0);
    expect(DB::table('marketplace_ad_reports')->count())->toBe(0)->and(DB::table('marketplace_ad_requests')->count())->toBe(0)
        ->and(\App\Models\Marketplace\Order::count())->toBe(0);
});

test('Shop, Home and Maker Feed spotlights require separate approvals, dates and view counts', function () {
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-07 16:00:00', 'UTC'));
    $listing = Listing::create(['maker_id' => $this->maker->id, 'slug' => 'stoneware', 'title' => 'Stoneware bowl',
        'category' => 'Ceramics', 'description' => 'Stoneware', 'price_cents' => 2000,
        'images' => ['https://example.test/bowl.jpg'], 'status' => 'approved']);
    $service = app(\App\Services\Marketplace\MarketplaceLocalAds::class);
    $visitor = \Illuminate\Http\Request::create($this->host, 'GET', [], [], [], ['HTTP_USER_AGENT' => 'Mozilla/5.0']);
    $visitor->setLaravelSession(new \Illuminate\Session\Store('visitor', new \Illuminate\Session\ArraySessionHandler(60)));
    $prices = \App\Services\Marketplace\MarketplaceAdvertising::prices();
    expect($prices['home'])->toBe($prices['maker_feed']);
    $inquiry = $this->host.'/maker/'.$this->maker->id.'/advertising';
    $owner = ['marketplace_identity' => $this->owner->id];
    $campaigns = [];
    foreach (['maker_feed', 'home', 'home', 'shop'] as $index => $placement) {
        $this->withSession($owner)->post($inquiry, ['placement' => $placement, 'title' => 'Bowl '.$index, 'brief' => 'New stoneware',
            'budget' => $prices[$placement] / 100, 'desired_start' => '2026-12-07'])->assertRedirect()->assertSessionHasNoErrors();
        $id = DB::table('marketplace_ad_requests')->where('title', 'Bowl '.$index)->value('id');
        $campaigns[] = $id;
        $review = $this->ops.'/advertising/'.$id;
        $proposal = ['listing_id' => $listing->id, 'headline' => 'Bowl promotion '.$index, 'copy' => 'Small batch.',
            'starts_on' => '2026-12-07', 'ends_on' => '2026-12-08'];
        $this->actingAs($this->staff)->post($review.'/proposal', $proposal)->assertConflict();
        $this->post($review, ['status' => 'reviewing', 'response' => 'Review proposed dates.'])->assertRedirect();
        $this->post($review.'/proposal', $proposal)->assertRedirect();
        $ad = \App\Models\Marketplace\LocalAd::findOrFail($id);
        $decision = $inquiry.'/'.$id.'/decision';
        $approval = ['revision' => $ad->revision, 'consent' => 1, 'decision' => 'approve'];
        if ($index === 1) {
            $this->get($this->ops.'/advertising')->assertOk()->assertSeeText('No-charge Local Ad · Markets & Makers home page');
            $this->withSession($owner)->get($this->host.'/advertising')->assertOk()
                ->assertSeeText('Home page spotlight')->assertSeeText('Markets & Makers home page')->assertSeeText('Public Maker Feed');
            $this->post($review.'/report', ['report_date' => '2026-12-07', 'evidence' => 'Test', 'spend_cents' => 1])
                ->assertSessionHasErrors('spend_cents');
            $this->withSession($owner)->post($decision, [...$approval, 'consent' => '0'])->assertSessionHasErrors('consent');
            expect($service->placement($visitor, 'home'))->toBeNull();
        }
        if ($index === 2) {
            $this->withSession($owner)->post($decision, $approval)->assertConflict();
        } else {
            $this->withSession($owner)->post($decision, $approval)->assertRedirect()->assertSessionHasNoErrors();
        }
        if ($index === 0) {
            expect($service->placement($visitor, 'home'))->toBeNull();
        }
    }

    [$feed, $home, , $shop] = $campaigns;
    expect($service->placement($visitor, 'shop')['ad']->request_id)->toBe($shop);
    $ticket = $service->placement($visitor, 'home');
    expect($ticket['ad']->request_id)->toBe($home)
        ->and($service->placement($visitor)['ad']->request_id)->toBe($feed)
        ->and($service->placement($visitor, 'invalid'))->toBeNull();
    $listing->update(['images' => ['https://example.test/edited.jpg']]);
    expect($service->placement($visitor, 'home'))->toBeNull();
    $listing->update(['images' => ['https://example.test/bowl.jpg']]);
    $this->travel(2)->seconds();
    foreach (['view', 'view', 'click', 'click'] as $kind) {
        $service->measure($visitor, $home, $kind, $ticket['issued'], $ticket['token']);
    }
    expect($service->placement($visitor, 'home'))->toBeNull()
        ->and($service->placement($visitor)['ad']->request_id)->toBe($feed);
    $this->assertDatabaseHas('marketplace_local_ad_days', ['request_id' => $home, 'views' => 1, 'clicks' => 1]);
    $this->assertDatabaseCount('marketplace_ad_reports', 0);
    config(['marketplace.basket_design_preview' => true, 'marketplace.profile' => 'markets']);
    $this->app['auth']->forgetGuards();
    $this->flushSession();
    $this->withHeader('User-Agent', 'Mozilla/5.0');
    $listing->update(['stock_quantity' => 3]);
    $this->get($this->host.'/shop')->assertOk()->assertSee('Bowl promotion 3')->assertSee('Sponsored')
        ->assertSee('rel="sponsored"', false)->assertDontSee('Bowl promotion 1');
    $listing->update(['stock_quantity' => 0]);
    $this->get($this->host.'/shop')->assertOk()->assertDontSee('Bowl promotion 3');
    $this->actingAs($this->staff);
    $this->travel(1)->day();
    expect($service->placement($visitor, 'home')['ad']->request_id)->toBe($home);
    $this->post($this->ops.'/advertising/'.$home, ['status' => 'closed', 'response' => 'Closed.'])->assertRedirect();
    expect($service->placement($visitor, 'home'))->toBeNull()
        ->and($service->placement($visitor)['ad']->request_id)->toBe($feed);
});

test('campaign CTR uses matching totals and keeps missing observations distinct from no clicks', function () {
    $day = now(config('marketplace.timezone'))->subDays(2)->startOfDay()->toImmutable();
    $reports = app(\App\Services\Marketplace\MarketplaceAdvertising::class);
    $id = DB::table('marketplace_ad_requests')->insertGetId(['maker_id' => $this->maker->id, 'placement' => 'market', 'title' => 'Open studio', 'brief' => 'Ceramics', 'budget_cents' => 7500,
        'desired_start' => $day->toDateString(), 'status' => 'reviewing', 'created_at' => $day, 'updated_at' => $day]);
    $rows = DB::table('marketplace_ad_reports');
    $entry = ['request_id' => $id, 'evidence' => 'Verified fixture', 'reviewer_id' => $this->staff->id, 'created_at' => $day, 'updated_at' => $day];
    $read = fn () => $reports->summary($this->maker->id, $day, $day->addDays(2))['ctr'];
    expect($read())->toBeNull();
    $rows->insert($entry + ['report_date' => $day->toDateString(), 'impressions' => 0, 'clicks' => 0]);
    expect($read())->toBeNull();
    $rows->where('request_id', $id)->update(['impressions' => 50]);
    expect($read())->toBe(0.0);
    $rows->insert($entry + ['report_date' => $day->addDay()->toDateString(), 'impressions' => 1450, 'clicks' => 30]);
    expect($read())->toBe(2.0);
    $rows->insert($entry + ['report_date' => $day->addDays(2)->toDateString(), 'impressions' => 200, 'clicks' => null]);
    expect($read())->toBeNull();
});

test('the shop owner can send one free inquiry at the displayed placement price without subscribing', function () {
    $me = ['marketplace_identity' => $this->owner->id];
    $version = \App\Services\Marketplace\PilotPolicy::current()['version'];
    $quote = \App\Services\Marketplace\MarketplaceAdvertising::prices()['home'];
    $form = $this->withSession($me)->get($this->host.'/advertising?maker='.$this->maker->id)
        ->assertOk()->assertSee('Send free inquiry')->assertSee('No payment or subscription')
        ->assertSeeText('Example · Local Ad')->assertSeeText('One region · One month');
    expect(substr_count($form->getContent(), 'form="placement-request" name="placement"'))->toBe(6);
    $url = $this->host.'/maker/'.$this->maker->id.'/advertising';
    $inquiry = ['placement' => 'home', 'title' => 'Spring stoneware', 'brief' => 'A new bowl glaze', 'desired_start' => today()->addDay()->toDateString(), 'budget' => '', 'use_listed_price' => '1'];
    $this->post($url, $inquiry)->assertSessionHasErrors('version');
    $this->post($url, $inquiry + ['version' => $version + 1])->assertConflict();
    expect(DB::table('marketplace_ad_requests')->count())->toBe(0);
    $this->post($url, $inquiry + ['version' => $version])->assertSessionHasNoErrors()->assertRedirect();
    $request = DB::table('marketplace_ad_requests')->sole();
    expect($request->maker_id)->toBe($this->maker->id)->and($request->placement)->toBe('home')
        ->and($request->budget_cents)->toBe($quote)->and($request->status)->toBe('requested');
    $this->get($this->host.'/advertising?maker='.$this->maker->id)->assertSeeInOrder(['Spring stoneware', 'Send free inquiry']);
    expect(DB::table('marketplace_local_ads')->count())->toBe(0)
        ->and(DB::table('marketplace_ad_reports')->count())->toBe(0);
});
