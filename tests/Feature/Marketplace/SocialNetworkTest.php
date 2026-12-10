<?php

use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;
use App\Services\Marketplace\MakerSupporters;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function (): void {
    config(['marketplace.enabled' => true, 'marketplace.host' => 'circle.test', 'marketplace.checkout_provider' => 'shopify']);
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
    $this->network = 'https://circle.test/community/network';
    $this->owner = Identity::create(['email' => 'owner@social.test', 'active' => true]);
    $this->fan = Identity::create(['email' => 'buyer@social.test', 'active' => true]);
    $this->maker = Maker::create(['slug' => 'local-clay', 'name' => 'Local clay', 'city' => 'Greenville', 'story' => 'Stoneware', 'status' => 'approved']);
    Membership::create(['maker_id' => $this->maker->id, 'identity_id' => $this->owner->id, 'active' => true, 'role' => 'owner']);
});

test('accepted friendships are private, blocking clears them and prohibits new requests', function (): void {
    $prefs = DB::table('marketplace_social_people');
    foreach ([$this->fan, $this->owner] as $person) {
        $prefs->insert(['identity_id' => $person->id, 'public_name' => 'Public '.$person->id, 'discoverable' => true]);
    }
    $a = 'person:'.$this->owner->id;
    $b = 'person:'.$this->fan->id;
    $url = $this->network.'/profiles/person/';
    $this->withSession(['marketplace_identity' => $this->owner->id])->post($url.$this->fan->id.'/friend', ['actor' => $b, 'action' => 'request'])->assertForbidden();
    $this->post($url.$this->fan->id.'/friend', ['actor' => $a, 'action' => 'request'])->assertRedirect();
    $this->post($url.$this->fan->id.'/friend', ['actor' => $a, 'action' => 'accept'])->assertConflict();
    $this->withSession(['marketplace_identity' => $this->fan->id])->get($this->network)->assertOk()->assertSee('Accept request');
    $this->post($url.$this->owner->id.'/friend', ['actor' => $b, 'action' => 'accept'])->assertRedirect();
    $this->get($url.$this->owner->id)->assertSee('Remove friend');
    $this->withSession(['marketplace_identity' => null])->get($url.$this->owner->id)->assertDontSee('Remove friend')->assertDontSee($this->owner->email);
    $this->withSession(['marketplace_identity' => $this->owner->id])->post($url.$this->fan->id.'/friend', ['actor' => $a, 'action' => 'block'])->assertRedirect();
    $this->withSession(['marketplace_identity' => $this->fan->id])->post($url.$this->owner->id.'/friend', ['actor' => $b, 'action' => 'request'])->assertForbidden();
    $this->get($url.$this->owner->id)->assertNotFound();
    expect(DB::table('marketplace_customer_notifications')->where('kind', 'social_friend')->count())->toBe(1);
});

test('circle members approve public membership before posting a moderated photo recommendation', function (): void {
    $makerActor = 'maker:'.$this->maker->id;
    $fanActor = 'person:'.$this->fan->id;
    $this->withSession(['marketplace_identity' => $this->owner->id])->post($this->network.'/circles', ['actor' => $makerActor, 'name' => 'Upstate artisans', 'introduction' => 'Meet local artists.'])->assertRedirect();
    $circle = DB::table('marketplace_circles')->first();
    $url = $this->network.'/circles/'.$circle->id;
    $this->get($url)->assertOk()->assertSee('Upstate artisans')->assertSee('Manage circle members');
    $this->withSession(['marketplace_identity' => $this->fan->id])->post($this->network.'/preferences', ['public_name' => 'Clay friend', 'discoverable' => 1])->assertRedirect();
    $this->post($url.'/members', ['actor' => $fanActor, 'action' => 'join'])->assertRedirect();
    $form = ['circle_id' => $circle->id, 'actor' => 'customer', 'request_key' => (string) Str::uuid(), 'body' => 'Hand thrown mugs.', 'recommended_maker_id' => $this->maker->id,
        'photo' => UploadedFile::fake()->image('mug.jpg'), 'alt' => 'A blue glazed mug'];
    $this->post('https://circle.test/community/posts', $form)->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->owner->id])->post($url.'/members', ['actor' => $makerActor, 'action' => 'approve', 'target' => $fanActor])->assertRedirect();
    $this->withSession(['marketplace_identity' => $this->fan->id])->post('https://circle.test/community/posts', $form)->assertRedirect();
    $entry = CommunityEntry::sole();
    expect($entry->status)->toBe('pending')->and($entry->public_name)->toBe('Clay friend');
    $entry->update(['status' => 'published', 'published_at' => now()]);
    $this->withSession(['marketplace_identity' => null])->get($url)->assertOk()->assertSee('Clay friend recommends')->assertSee('Hand thrown mugs.');
    $this->withSession(['marketplace_identity' => $this->fan->id])->post($url.'/moderation', ['actor' => $fanActor, 'entry' => $entry->id])->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->owner->id])->post($url.'/moderation', ['actor' => $makerActor, 'entry' => $entry->id])->assertRedirect();
    $this->get($url)->assertDontSee('Hand thrown mugs.');
});

test('supporter recognition respects opted in names, refund removal, test mode and self activity', function (): void {
    $supporters = app(MakerSupporters::class);
    $order = Order::create(['checkout_id' => 1, 'connection_id' => 1, 'identity_id' => $this->fan->id, 'provider_order_gid' => 'fixture-oid', 'number' => 'MM-1', 'status' => 'paid', 'test_mode' => false,
        'customer' => ['email' => $this->fan->email], 'email_hash' => hash('sha256', $this->fan->email), 'group_key' => 'shipping', 'merchandise_cents' => 1500, 'total_cents' => 1500]);
    $line = OrderLine::create(['order_id' => $order->id, 'maker_id' => $this->maker->id, 'listing_id' => 1, 'provider_line_gid' => 'fixture-line', 'title' => 'Mug', 'quantity' => 1, 'unit_price_cents' => 1500, 'maker_unit_cents' => 1300, 'rate_id' => 1]);
    expect($supporters->forMaker($this->maker))->toBeEmpty();
    DB::table('marketplace_social_people')->insert(['identity_id' => $this->fan->id, 'public_name' => 'Peach friend', 'recognition' => true]);
    $url = $this->network.'/profiles/maker/'.$this->maker->id;
    $this->get($url)->assertOk()->assertSee('Peach friend')->assertDontSee($this->fan->email)->assertDontSee('1500')
        ->assertSee('Sign in to manage recognition')->assertDontSee('#preferences');
    $this->withSession(['marketplace_identity' => $this->fan->id])->get($url)
        ->assertOk()->assertSee('Manage recognition')->assertSee('#preferences');
    $order->update(['test_mode' => true]);
    expect($supporters->forMaker($this->maker))->toBeEmpty();
    $order->update(['test_mode' => false]);
    $line->update(['refunded_quantity' => 1]);
    expect($supporters->forMaker($this->maker))->toBeEmpty();
    $line->update(['refunded_quantity' => 0]);
    $this->withSession(['marketplace_identity' => $this->fan->id])->post($this->network.'/preferences', ['public_name' => 'Peach friend'])->assertRedirect();
    expect($supporters->forMaker($this->maker))->toBeEmpty();
});

test('only mutual friends whose friendship disclosures are shared on both sides are shown', function (): void {
    $network = app(\App\Services\Marketplace\MakerCommunity::class);
    $third = Identity::create(['email' => 'third@social.test', 'active' => true]);
    $stranger = Identity::create(['email' => 'outsider@social.test', 'active' => true]);
    foreach ([$this->owner, $this->fan, $third, $stranger] as $person) {
        DB::table('marketplace_social_people')->insert(['identity_id' => $person->id, 'public_name' => 'Friend '.$person->id, 'discoverable' => true]);
    }
    foreach ([[$this->owner, $this->fan], [$this->owner, $third], [$third, $this->fan]] as [$a,$b]) {
        $network->friendship($a, 'person:'.$a->id, $b->id, 'request');
        $network->friendship($b, 'person:'.$b->id, $a->id, 'accept');
    }
    expect($network->mutuals('person', $this->owner->id, $this->fan->id))->toBeEmpty();
    foreach ([[$this->owner, $third], [$third, $this->fan]] as [$a,$b]) {
        $network->friendship($a, 'person:'.$a->id, $b->id, 'share');
        $network->friendship($b, 'person:'.$b->id, $a->id, 'share');
    }
    expect($network->mutuals('person', $this->owner->id, $this->fan->id)->keys()->all())->toBe([$third->id])
        ->and($network->mutuals('person', $stranger->id, $this->owner->id))->toBeEmpty();
    $network->friendship($third, 'person:'.$third->id, $this->fan->id, 'private');
    expect($network->mutuals('person', $this->owner->id, $this->fan->id))->toBeEmpty();
});

test('published support counts only for active opted-in contributors outside the maker ownership', function (): void {
    $names = app(MakerSupporters::class);
    DB::table('marketplace_social_people')->insert([
        ['identity_id' => $this->fan->id, 'public_name' => 'Fan', 'recognition' => true],
        ['identity_id' => $this->owner->id, 'public_name' => 'Owner', 'recognition' => true],
    ]);
    $post = CommunityEntry::create(['identity_id' => $this->owner->id, 'request_key' => (string) Str::uuid(), 'actor_kind' => 'maker', 'maker_id' => $this->maker->id,
        'public_name' => $this->maker->name, 'body' => 'Kiln opening', 'status' => 'published', 'published_at' => now()]);
    foreach ([$this->owner, $this->fan] as $person) {
        $reply = CommunityEntry::create(['identity_id' => $person->id, 'request_key' => (string) Str::uuid(), 'actor_kind' => 'customer', 'parent_id' => $post->id, 'public_name' => 'Guest',
            'body' => 'Congratulations!', 'status' => 'published', 'published_at' => now()]);
    }
    expect($names->forMaker($this->maker)->all())->toBe(['Fan']);
    $post->update(['status' => 'hidden']);
    expect($names->forMaker($this->maker))->toBeEmpty();
    $post->update(['status' => 'published']);
    $reply->update(['published_at' => now()->subDays(91)]);
    expect($names->forMaker($this->maker))->toBeEmpty();
});

test('supporter recognition includes verified channel purchases while protecting order details', function (): void {
    DB::table('marketplace_social_people')->insert(['identity_id' => $this->fan->id, 'public_name' => 'Local supporter', 'recognition' => true]);
    $receipt = ['test' => false, 'units' => 1, 'merchandise_cents' => 2000, 'fee_cents' => 150];
    $sale = Checkout::create(['uuid' => (string) Str::uuid(), 'session_hash' => 'guest', 'identity_id' => $this->fan->id,
        'group_key' => 'shop:'.$this->maker->id, 'provider' => 'shopify_channel', 'status' => 'paid', 'paid_at' => now(),
        'provider_order_gid' => 'gid://shopify/Order/42', 'snapshot' => [], 'expires_at' => now()->addDay(), 'provider_cart' => ['receipt' => $receipt]]);
    $names = app(MakerSupporters::class);
    expect($names->forMaker($this->maker)->all())->toBe(['Local supporter']);
    foreach ([['test' => true], ['units' => 0], ['merchandise_cents' => 0], ['fee_cents' => null]] as $adjustment) {
        $sale->update(['provider_cart' => ['receipt' => [...$receipt, ...$adjustment]]]);
        expect($names->forMaker($this->maker))->toBeEmpty();
    }
    $sale->update(['status' => 'refunded', 'provider_cart' => ['receipt' => $receipt]]);
    expect($names->forMaker($this->maker))->toBeEmpty();
});

test('customer community navigation exposes only opted in profile and friend links', function () {
    $url = $this->network.'/profiles/person/';
    $this->get($this->network)->assertOk()->assertSee('Join the community');
    $this->withSession(['marketplace_identity' => $this->fan->id])->get($this->network)->assertOk()
        ->assertSee('Set up my community profile')->assertDontSee('View my community profile');
    foreach ([$this->fan, $this->owner] as $person) {
        DB::table('marketplace_social_people')->insert(['identity_id' => $person->id, 'public_name' => 'Fixture '.$person->id, 'discoverable' => true]);
    }
    $this->get($this->network)->assertSee('View my community profile')->assertSee($url.$this->fan->id);
    $this->get($url.$this->fan->id)->assertSee('Edit my community profile')->assertDontSee('Report profile');
    $this->post($url.$this->owner->id.'/friend', ['actor' => 'person:'.$this->fan->id, 'action' => 'request'])->assertRedirect();
    $this->get($this->network)->assertSee($url.$this->owner->id);
    $this->withSession(['marketplace_identity' => $this->owner->id])->post($url.$this->fan->id.'/friend', ['actor' => 'person:'.$this->owner->id, 'action' => 'block'])->assertRedirect();
    DB::table('marketplace_social_people')->where('identity_id', $this->fan->id)->update(['discoverable' => false]);
    $this->withSession(['marketplace_identity' => $this->fan->id])->get($url.$this->owner->id)->assertNotFound();
});

test('circle covers use the approved founding maker gallery and person profiles keep account details private', function (): void {
    $photo = (string) Str::uuid();
    $this->maker->update(['private_details' => ['public_profile' => ['photos' => [$photo => 'Cups drying on the kiln shelf']]]]);
    $circle = app(\App\Services\Marketplace\MakerCircles::class)->create($this->maker->id, 'Pottery circle', 'Share what is on your wheel.');
    DB::table('marketplace_social_people')->insert(['identity_id' => $this->fan->id, 'public_name' => 'The Potter', 'discoverable' => true]);
    $this->fan->update(['name' => 'Private customer identity']);

    $this->get($this->network)->assertOk()->assertSee($photo)->assertSee('Cups drying on the kiln shelf');
    $this->get($this->network.'/circles/'.$circle)->assertOk()->assertSee($photo)->assertSee($this->maker->name);
    $this->get($this->network.'/profiles/maker/'.$this->maker->id)->assertOk()->assertSee($photo);
    $this->get($this->network.'/profiles/person/'.$this->fan->id)->assertOk()->assertSee('The Potter')
        ->assertDontSee($photo)->assertDontSee($this->fan->email)->assertDontSee('Private customer identity');

    $entry = CommunityEntry::create(['identity_id' => $this->fan->id, 'request_key' => (string) Str::uuid(), 'actor_kind' => 'customer',
        'public_name' => 'The Potter', 'body' => 'An afternoon in the studio', 'status' => 'published', 'published_at' => now()]);
    DB::table('marketplace_circle_posts')->insert(['circle_id' => $circle, 'entry_id' => $entry->id]);
    $thread = 'https://circle.test/community/posts/'.$entry->id;
    $this->get($thread)->assertOk()->assertSee('An afternoon in the studio');
    $this->maker->update(['status' => 'suspended']);
    $this->get($thread)->assertNotFound();
    $this->get($this->network)->assertOk()->assertDontSee($photo)->assertDontSee('Pottery circle');
    $this->get($this->network.'/circles/'.$circle)->assertNotFound();
    DB::table('marketplace_social_people')->where('identity_id', $this->fan->id)->update(['discoverable' => false]);
    $this->get($this->network.'/profiles/person/'.$this->fan->id)->assertNotFound();
});
