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
    $this->get($this->host.'/')->assertOk()->assertSeeText('Start your maker page')
        ->assertDontSee('data-maker-invitation')->assertSeeText('by Evergrove Software')->assertDontSeeText('Keep your website');
    $this->get($this->host.'/sell')->assertOk()->assertSeeText('Become a Maker')->assertSeeText('Watch the makers')
        ->assertSeeText('by Evergrove Software')->assertDontSeeText('Keep your website');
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
