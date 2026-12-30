<?php

use App\Mail\MarketplaceSignInMail;
use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\IdentityFactor;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;
use App\Services\Marketplace\MakerSupporters;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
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

test('another shopper can find a discoverable member without seeing private profile fields', function (): void {
    $url = $this->network.'/profiles/person/'.$this->fan->id;
    $viewer = Identity::create(['email' => 'visitor@social.test', 'active' => true]);
    DB::table('marketplace_social_people')->insert(['identity_id' => $viewer->id, 'public_name' => 'Alex', 'discoverable' => true]);
    DB::table('marketplace_customer_profiles')->insert(['identity_id' => $this->fan->id, 'bio' => 'Private shopping notes', 'town' => 'Private hometown']);
    $this->withSession(['marketplace_identity' => $viewer->id])->get($url)->assertNotFound();
    $name = 'John Collins';
    DB::table('marketplace_social_people')->insert(['identity_id' => $this->fan->id, 'public_name' => $name, 'discoverable' => true]);
    $this->get($this->network.'?q=John%20Collins')->assertOk()->assertSee($url);
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withVite();
    }
    foreach (['current', 'basket'] as $variant) {
        config(['marketplace.basket_design_preview' => $variant === 'basket']);
        $page = $this->get($url)->assertOk()->assertSeeText($name)->assertSeeText('Add friend')
            ->assertDontSeeText('Edit my community profile')->assertDontSee('Private shopping notes')
            ->assertDontSee('Private hometown')->assertDontSee($this->fan->email);
        if (getenv('BASKET_PREVIEW_FIXTURES')) {
            $directory = storage_path('framework/testing/basket-review');
            \Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
            file_put_contents($directory.'/shopper-profile-'.$variant.'.html', $page->getContent());
        }
    }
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

test('legacy maker circles retain approval before posting a moderated photo recommendation', function (): void {
    $makerActor = 'maker:'.$this->maker->id;
    $fanActor = 'person:'.$this->fan->id;
    app(\App\Services\Marketplace\MakerCircles::class)->create($this->maker->id, 'Upstate artisans', 'Meet local artists.');
    $this->withSession(['marketplace_identity' => $this->owner->id]);
    $circle = DB::table('marketplace_circles')->first();
    $url = $this->network.'/circles/'.$circle->id;
    $this->get($url)->assertOk()->assertSee('Upstate artisans')->assertSee('Manage circle members');
    $this->withSession(['marketplace_identity' => $this->fan->id])->post($this->network.'/preferences', ['public_name' => 'Clay friend', 'discoverable' => 1, 'notify_circle' => 1])->assertRedirect();
    $this->post($url.'/members', ['actor' => $fanActor, 'action' => 'join'])->assertRedirect();
    $this->post($url.'/members', ['actor' => $fanActor, 'action' => 'join'])->assertRedirect();
    $this->get($this->network)->assertOk()->assertSeeInOrder(['Your circles', 'Upstate artisans', 'Request pending', 'Browse circles'])
        ->assertDontSeeText('1 request');
    $this->get($url)->assertOk()->assertSeeText('Request pending')->assertDontSeeText('Membership requests');
    $form = ['circle_id' => $circle->id, 'actor' => 'customer', 'request_key' => (string) Str::uuid(), 'body' => 'Hand thrown mugs.', 'recommended_maker_id' => $this->maker->id,
        'photo' => UploadedFile::fake()->image('mug.jpg'), 'alt' => 'A blue glazed mug'];
    $this->post('https://circle.test/community/posts', $form)->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->owner->id])->get($this->network)
        ->assertOk()->assertSeeInOrder(['Your circles', 'Upstate artisans', '1 request', 'Browse circles']);
    $this->get($url)->assertOk()->assertSeeInOrder(['Membership requests', 'Clay friend', 'Approve', 'Circle discussion']);
    $approval = ['actor' => $makerActor, 'action' => 'approve', 'target' => $fanActor];
    $this->post($url.'/members', $approval)->assertRedirect();
    $this->post($url.'/members', $approval)->assertRedirect();
    $notice = DB::table('marketplace_customer_notifications')->where(['identity_id' => $this->fan->id, 'kind' => 'social_circle', 'subject_id' => $circle->id])->sole();
    $open = 'https://circle.test/account/notifications/'.$notice->event_key.'/circle';
    $this->withSession(['marketplace_identity' => $this->fan->id])->get('https://circle.test/account/notifications')
        ->assertOk()->assertSeeText('Open discussion')->assertSee($open);
    $this->post($open)->assertStatus(303)->assertRedirect($url.'?alerts_page=1#discussion');
    $this->get($this->network)->assertOk()->assertSeeInOrder(['Your circles', 'Upstate artisans', 'Member', 'Browse circles'])
        ->assertDontSeeText('Request pending');
    $this->withSession(['marketplace_identity' => $this->fan->id])->post('https://circle.test/community/posts', $form)->assertRedirect();
    $entry = CommunityEntry::sole();
    expect($entry->status)->toBe('pending')->and($entry->public_name)->toBe('Clay friend');
    $entry->update(['status' => 'published', 'published_at' => now()]);
    $profile = $this->network.'/profiles/person/'.$this->fan->id;
    $this->withSession(['marketplace_identity' => null])->get($url)->assertOk()->assertSee('Clay friend recommends')->assertSee('Hand thrown mugs.')
        ->assertSee('href="'.$profile.'">Clay friend</a>', false);
    DB::table('marketplace_friendships')->insert(['actor_kind' => 'person', 'low_id' => $this->owner->id,
        'high_id' => $this->fan->id, 'high_blocked' => true]);
    $this->withSession(['marketplace_identity' => $this->owner->id])->get($url)->assertOk()
        ->assertDontSee($profile)->assertDontSee('Clay friend')->assertDontSee('Hand thrown mugs.');
    DB::table('marketplace_friendships')->where('low_id', $this->owner->id)->update(['high_blocked' => false]);
    $this->withSession(['marketplace_identity' => $this->fan->id])->post($url.'/moderation', ['actor' => $fanActor, 'entry' => $entry->id])->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->owner->id])->post($url.'/moderation', ['actor' => $makerActor, 'entry' => $entry->id])->assertRedirect();
    $this->get($url)->assertDontSee('Hand thrown mugs.');
});

test('circle request details stay with moderators while members can turn off approval alerts', function (): void {
    $circles = app(\App\Services\Marketplace\MakerCircles::class);
    $circle = $circles->create($this->maker->id, 'Market ceramics', 'A spot for local potters.');
    $url = $this->network.'/circles/'.$circle;
    $other = Identity::create(['email' => 'other@social.test', 'active' => true]);
    foreach ([$this->fan, $other] as $identity) {
        DB::table('marketplace_social_people')->insert(['identity_id' => $identity->id, 'discoverable' => true,
            'public_name' => 'Potter '.$identity->id, 'notify_circle' => false]);
    }
    $actor = 'person:'.$this->fan->id;
    $makerActor = 'maker:'.$this->maker->id;
    $this->withSession(['marketplace_identity' => $this->fan->id])->post($url.'/members', ['actor' => $actor, 'action' => 'join'])->assertRedirect();
    $this->withSession(['marketplace_identity' => $other->id])->get($this->network)
        ->assertOk()->assertDontSeeText('Your circles')->assertDontSeeText('Request pending');
    $this->get($url)->assertOk()->assertDontSee('Potter '.$this->fan->id)->assertDontSeeText('Membership requests');
    $this->post($url.'/members', ['actor' => 'person:'.$other->id, 'action' => 'approve', 'target' => $actor])->assertForbidden();
    $this->post($url.'/members', ['actor' => 'person:'.$other->id, 'action' => 'join'])->assertRedirect();
    $this->withSession(['marketplace_identity' => $this->owner->id])
        ->post($url.'/members', ['actor' => $makerActor, 'action' => 'approve', 'target' => $actor])->assertRedirect();
    $this->post($url.'/members', ['actor' => $makerActor, 'action' => 'remove', 'target' => 'person:'.$other->id])->assertRedirect();
    $this->assertDatabaseHas('marketplace_circle_members', ['circle_id' => $circle, 'actor_kind' => 'person', 'actor_id' => $other->id, 'status' => 'removed']);
    $this->assertDatabaseHas('marketplace_circle_members', ['circle_id' => $circle, 'actor_kind' => 'person', 'actor_id' => $this->fan->id, 'status' => 'member']);
    $this->assertDatabaseMissing('marketplace_customer_notifications', ['identity_id' => $this->fan->id, 'kind' => 'social_circle']);
    $this->withSession(['marketplace_identity' => $this->fan->id])
        ->post($url.'/members', ['actor' => $actor, 'action' => 'leave'])->assertRedirect();
    $this->get($this->network)->assertOk()->assertDontSeeText('Your circles');
});

test('supporter recognition respects opted in names, refund removal, test mode and self activity', function (): void {
    $supporters = app(MakerSupporters::class);
    $order = Order::create(['checkout_id' => 1, 'connection_id' => 1, 'identity_id' => $this->fan->id, 'provider_order_gid' => 'fixture-oid', 'number' => 'MM-1', 'status' => 'paid', 'test_mode' => false,
        'customer' => ['email' => $this->fan->email], 'email_hash' => hash('sha256', $this->fan->email), 'group_key' => 'shipping', 'merchandise_cents' => 1500, 'total_cents' => 1500]);
    $line = OrderLine::create(['order_id' => $order->id, 'maker_id' => $this->maker->id, 'listing_id' => 1, 'provider_line_gid' => 'fixture-line', 'title' => 'Mug', 'quantity' => 1, 'unit_price_cents' => 1500, 'maker_unit_cents' => 1300, 'rate_id' => 1]);
    expect($supporters->forMaker($this->maker))->toBeEmpty();
    DB::table('marketplace_social_people')->insert(['identity_id' => $this->fan->id, 'public_name' => 'Peach friend', 'recognition' => true]);
    $url = $this->network.'/profiles/maker/'.$this->maker->id;
    $profile = $this->network.'/profiles/person/'.$this->fan->id;
    $this->get($url)->assertOk()->assertSee('Peach friend')->assertDontSee($profile)->assertDontSee($this->fan->email)->assertDontSee('1500')
        ->assertSee('Sign in to manage recognition')->assertDontSee('#preferences');
    DB::table('marketplace_social_people')->where('identity_id', $this->fan->id)->update(['discoverable' => true]);
    foreach ([$url, 'https://circle.test/makers/'.$this->maker->slug] as $page) {
        $this->get($page)->assertOk()->assertSee('href="'.$profile.'">Peach friend</a>', false);
    }
    DB::table('marketplace_friendships')->insert(['actor_kind' => 'person', 'low_id' => $this->owner->id,
        'high_id' => $this->fan->id, 'low_blocked' => true]);
    $this->withSession(['marketplace_identity' => $this->owner->id])->get($url)->assertDontSee($profile)->assertDontSee('Peach friend');
    $this->get('https://circle.test/makers/'.$this->maker->slug.'?visitor=1')->assertDontSee($profile)->assertDontSee('Peach friend');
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

test('a circle invitation opens only its recipient’s current seat and returns to the notification page', function (): void {
    config(['marketplace.basket_design_preview' => true]);
    $fixtures = getenv('CIRCLE_ALERT_FIXTURES');
    if ($fixtures) {
        $this->withVite();
    }
    $capture = function (string $name, $page) use ($fixtures) {
        if ($fixtures) {
            $dir = storage_path('framework/testing/basket-review');
            File::ensureDirectoryExists($dir);
            file_put_contents($dir.'/circle-alert-'.$name.'.html', $page->getContent());
        }

        return $page;
    };
    $this->maker->update(['image_url' => '/images/marketplace/categories/ceramics.jpg']);
    $circle = app(\App\Services\Marketplace\MakerCircles::class)->create($this->maker->id, 'Upstate potters', 'Share work from your studio.');
    $otherCircle = app(\App\Services\Marketplace\MakerCircles::class)->create($this->maker->id, 'Saturday makers', 'Meet at the next market.');
    $url = $this->network.'/circles/'.$circle;
    $inbox = 'https://circle.test/account/notifications';
    $as = 'person:'.$this->fan->id;
    $maker = 'maker:'.$this->maker->id;
    $signin = 'https://circle.test/account?role=customer&return_to=circle-'.$circle;
    $capture('guest', $this->get($url)->assertOk()->assertSee($signin)->assertSeeText('Sign in to join'));
    $capture('signin', $this->get($signin)->assertOk()->assertSeeText('Sign in to return to the circle.'));
    IdentityFactor::create(['identity_id' => $this->fan->id, 'version' => 1, 'password_hash' => Hash::make('circle-fixture-password')]);
    $this->post('https://circle.test/account/password', ['role' => 'customer', 'return_to' => 'circle-'.$circle,
        'email' => $this->fan->email, 'password' => 'circle-fixture-password'])->assertRedirect($url.'#circle-membership');
    $this->get($signin)->assertRedirect($url.'#circle-membership');
    $setup = $this->network.'?return_circle='.$circle.'#preferences';
    $capture('setup', $this->get($url)->assertOk()->assertSee($setup)->assertSeeText('Set up your community profile'));
    $capture('profile', $this->get($setup)->assertOk()->assertSee('name="return_circle" value="'.$circle.'"', false));
    $this->post($this->network.'/preferences', ['return_circle' => $circle, 'public_name' => 'Clay friend',
        'discoverable' => 1, 'notify_circle' => 1])->assertRedirect($url.'#circle-membership');
    $capture('eligible', $this->get($url)->assertOk()->assertSee('value="join"', false));
    $this->assertDatabaseMissing('marketplace_circle_members', ['circle_id' => $circle, 'actor_kind' => 'person', 'actor_id' => $this->fan->id]);

    $this->withSession(['marketplace_identity' => $this->owner->id, 'marketplace_factor_version' => $this->owner->factor_version]);
    foreach ([$circle, $otherCircle] as $id) {
        $this->post($this->network.'/circles/'.$id.'/members', ['actor' => $maker, 'target' => $as, 'action' => 'invite'])->assertRedirect();
    }
    $notices = DB::table('marketplace_customer_notifications')->where('identity_id', $this->fan->id)->where('kind', 'social_circle');
    $key = (clone $notices)->where('subject_id', $circle)->sole()->event_key;
    $action = $inbox.'/'.$key.'/circle';
    DB::table('marketplace_customer_notifications')->insert(array_map(fn ($n) => [
        'identity_id' => $this->fan->id, 'event_key' => hash('sha256', 'circle-inbox-padding:'.$n),
        'kind' => 'social_friend', 'subject_id' => $this->owner->id, 'message' => 'Friendship update.', 'created_at' => now()->addMinute(),
    ], range(1, 20)));
    $this->post($action, ['page' => 2])->assertNotFound();
    $this->withSession(['marketplace_identity' => null])->post($action)->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->fan->id, 'marketplace_factor_version' => 1]);
    $notifications = $this->get($inbox.'?page=2')->assertOk()->assertSeeText('Membership invitation')->assertSee($action);
    $capture('notice', $notifications);
    if ($fixtures && ($baseline = getenv('CIRCLE_ALERT_BASELINE_VIEW'))) {
        $dir = storage_path('framework/testing/basket-review');
        file_put_contents($dir.'/circle-alert-before.html', view()->file($baseline, $notifications->baseResponse->original->getData())->render());
    }
    $this->post($action, ['page' => 2])->assertStatus(303)->assertRedirect($url.'?alerts_page=2#circle-seat-person-'.$this->fan->id);
    expect((clone $notices)->where('subject_id', $circle)->sole()->read_at)->not->toBeNull()
        ->and((clone $notices)->where('subject_id', $otherCircle)->sole()->read_at)->toBeNull();
    $capture('invitation', $this->get($url.'?alerts_page=2')->assertOk()->assertSee($inbox.'?page=2')
        ->assertSee('id="circle-seat-person-'.$this->fan->id.'"', false)->assertSee('value="accept"', false));
    $this->assertDatabaseHas('marketplace_circle_members', ['circle_id' => $circle, 'actor_kind' => 'person', 'actor_id' => $this->fan->id, 'status' => 'invited']);
    $this->from($url.'?alerts_page=2')->post($url.'/members', ['actor' => $as, 'action' => 'accept'])->assertRedirect($url.'?alerts_page=2');
    $capture('accepted', $this->get($url.'?alerts_page=2')->assertOk()->assertSeeText('Share with the circle'));
    $capture('member-notice', $this->get($inbox.'?page=2')->assertOk()->assertSeeText('Open discussion'));
    $this->post($action, ['page' => 2])->assertStatus(303)->assertRedirect($url.'?alerts_page=2#discussion');

    $this->post($url.'/members', ['actor' => $as, 'action' => 'leave'])->assertRedirect();
    $this->get($inbox.'?page=2')->assertOk()->assertSeeText('This circle invitation or membership is no longer available.')
        ->assertDontSee($action);
    $this->post($action, ['page' => 2])->assertStatus(303)->assertRedirect($inbox.'?page=2');
    $this->withSession(['marketplace_identity' => $this->owner->id, 'marketplace_factor_version' => $this->owner->factor_version]);
    foreach ([1, 2] as $attempt) {
        $this->post($url.'/members', ['actor' => $maker, 'target' => $as, 'action' => 'invite'])->assertRedirect();
    }
    $circleNotices = (clone $notices)->where('subject_id', $circle);
    $fresh = (clone $circleNotices)->whereNull('read_at')->sole();
    expect($circleNotices->count())->toBe(2)->and($fresh->event_key)->not->toBe($key);
    $this->withSession(['marketplace_identity' => $this->fan->id, 'marketplace_factor_version' => 1]);
    $this->post($inbox.'/'.$fresh->event_key.'/circle', ['page' => 1])->assertStatus(303)
        ->assertRedirect($url.'?alerts_page=1#circle-seat-person-'.$this->fan->id);
    $this->maker->update(['status' => 'suspended']);
    $this->get($signin)->assertRedirect($this->network);
});

test('a maker invitation follows the active shop owner and honors circle notification preferences', function (): void {
    $circle = app(\App\Services\Marketplace\MakerCircles::class)->create($this->maker->id, 'Local studio circle', 'Meet the artists.');
    $recipientShop = Maker::create(['slug' => 'thread-studio', 'name' => 'Thread Studio', 'city' => 'Easley', 'story' => 'Handwoven goods.', 'status' => 'approved']);
    $recipient = Membership::create(['maker_id' => $recipientShop->id, 'identity_id' => $this->fan->id, 'active' => true, 'role' => 'owner']);
    $muted = Identity::create(['email' => 'muted-circle@example.test', 'active' => true]);
    Membership::create(['maker_id' => $recipientShop->id, 'identity_id' => $muted->id, 'active' => true, 'role' => 'owner']);
    DB::table('marketplace_social_people')->insert(['identity_id' => $muted->id, 'public_name' => 'Textile fan', 'discoverable' => true, 'notify_circle' => false]);
    $url = $this->network.'/circles/'.$circle;
    $this->withSession(['marketplace_identity' => $this->owner->id])->post($url.'/members', [
        'actor' => 'maker:'.$this->maker->id, 'target' => 'maker:'.$recipientShop->id, 'action' => 'invite',
    ])->assertRedirect();
    $notice = DB::table('marketplace_customer_notifications')->where('kind', 'social_circle')->sole();
    expect((int) $notice->identity_id)->toBe($this->fan->id);
    $inbox = 'https://circle.test/account/notifications';
    $read = $inbox.'/'.$notice->event_key.'/circle';
    $this->withSession(['marketplace_identity' => $this->fan->id])->get($inbox)->assertOk()
        ->assertSeeText('Membership invitation · Thread Studio')->assertSee($read);
    $recipient->update(['active' => false]);
    $this->get($inbox)->assertOk()->assertDontSee($read);
    $this->post($read)->assertNotFound();
    expect(DB::table('marketplace_customer_notifications')->where('event_key', $notice->event_key)->sole()->read_at)->toBeNull();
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
    $this->get($this->network)->assertOk()->assertSee('Join the community')
        ->assertSeeText('Join free')->assertSee('/join/shopper')->assertSeeText('Find your local crowd')
        ->assertSeeText('Explore market updates')->assertDontSee('data-start-circle');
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

test('public showcase never copies a private bio or portrait and follows an approved pinned story', function (): void {
    $url = $this->network.'/profiles/person/'.$this->fan->id;
    DB::table('marketplace_customer_profiles')->insert(['identity_id' => $this->fan->id, 'bio' => 'Private diary', 'photo' => 'PRIVATE_BASE64']);
    $post = CommunityEntry::create(['identity_id' => $this->fan->id, 'request_key' => (string) Str::uuid(), 'actor_kind' => 'customer',
        'public_name' => 'Pottery fan', 'body' => 'A weekend finding stoneware', 'status' => 'published', 'published_at' => now()]);
    $data = ['public_name' => 'Pottery fan', 'public_intro' => 'Looking for espresso cups', 'cover_subject' => 'ceramics',
        'spotlight_id' => $post->id, 'public_portrait' => UploadedFile::fake()->image('portrait.jpg', 340, 300)];
    $this->withSession(['marketplace_identity' => $this->fan->id])->post($this->network.'/preferences', $data)->assertRedirect()->assertSessionHasNoErrors();
    $this->get($url)->assertNotFound();
    $this->get($this->network)->assertOk()->assertSee('Choose your cover')->assertSee('Looking for espresso cups');
    unset($data['public_portrait']);
    $this->post($this->network.'/preferences', $data + ['discoverable' => 1, 'after' => 'preview'])->assertRedirect($url.'?visitor=1');
    if (getenv('MARKETPLACE_CONSOLE_FIXTURES')) {
        $this->withVite();
        $directory = storage_path('framework/testing/marketplace-console');
        \Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
        file_put_contents($directory.'/social-settings.html', $this->get($this->network)->assertOk()->getContent());
        file_put_contents($directory.'/social-profile.html', $this->get($url)->assertOk()->getContent());
        $this->withoutVite();
    }
    $this->get($url.'?visitor=1')->assertOk()->assertSee('Public view of your profile')->assertDontSee('Edit my community profile');
    $this->withSession(['marketplace_identity' => null])->get($url)->assertOk()->assertSee('A weekend finding stoneware')
        ->assertSee('data:image/jpeg;base64,')->assertSee('Looking for espresso cups')->assertSee('ceramics.jpg')
        ->assertDontSee('Private diary')->assertDontSee('PRIVATE_BASE64')->assertDontSee($this->fan->email);
    $post->update(['status' => 'hidden']);
    $this->get($url)->assertOk()->assertDontSee('A weekend finding stoneware');
    $this->withSession(['marketplace_identity' => $this->fan->id])->post($this->network.'/preferences', $data)->assertSessionHasErrors('spotlight_id');
    $post->update(['status' => 'published', 'identity_id' => $this->owner->id]);
    $this->post($this->network.'/preferences', $data)->assertSessionHasErrors('spotlight_id');
    $this->post($this->network.'/preferences', ['cover_subject' => 'https://bad.invalid'])->assertSessionHasErrors('cover_subject');
    $this->post($this->network.'/preferences', ['public_name' => 'Pottery fan', 'discoverable' => 1, 'remove_portrait' => 1, 'spotlight_id' => null])->assertRedirect();
    $this->get($url)->assertOk()->assertDontSee('data:image/jpeg;base64,');
});

test('operators can hide only the reported version of a community profile', function (): void {
    $reports = app(\App\Services\Marketplace\CommunityReports::class);
    $operator = \App\Models\User::factory()->create();
    $prefs = ['discoverable' => 1, 'public_name' => 'Pottery fan', 'share_passport' => 1, 'recognition' => 1];
    $this->withSession(['marketplace_identity' => $this->fan->id])->post($this->network.'/preferences', $prefs)->assertRedirect();
    $reports->submit($this->owner, 'person', $this->fan->id, 'Please check the photo');
    $reported = DB::table('marketplace_social_reports')->sole();
    $this->post($this->network.'/preferences', $prefs + ['public_intro' => 'A new introduction'])->assertRedirect();
    expect(fn () => $reports->resolve($reported->id, $operator->id, 'hide_profile', 'Old revision'))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $reports->submit($this->owner, 'person', $this->fan->id, 'Review the new version');
    $reports->resolve(DB::table('marketplace_social_reports')->max('id'), $operator->id, 'hide_profile', 'Repeated advertising');
    $this->get($this->network.'/profiles/person/'.$this->fan->id)->assertNotFound();
    $this->assertDatabaseHas('marketplace_social_people', ['identity_id' => $this->fan->id, 'discoverable' => 0, 'share_passport' => 0, 'recognition' => 0]);
    $this->assertDatabaseHas('marketplace_audits', ['action' => 'community.profile_hidden', 'actor_user_id' => $operator->id]);
});

test('friend choices survive a new session without revealing a private list or sending muted alerts', function (): void {
    $prefs = ['public_name' => 'Clay friend', 'discoverable' => 1, 'notify_circle' => 1, 'share_activity' => 0];
    $this->withSession(['marketplace_identity' => $this->fan->id])->post($this->network.'/preferences', $prefs)->assertSessionHasNoErrors()->assertRedirect();
    $this->withSession(['marketplace_identity' => $this->owner->id])->post($this->network.'/preferences', ['public_name' => 'Owner', 'discoverable' => 1])->assertRedirect();
    $person = $this->network.'/profiles/person/';
    $this->withSession(['marketplace_identity' => $this->fan->id])->post($person.$this->owner->id.'/friend', ['actor' => 'person:'.$this->fan->id, 'action' => 'request'])->assertRedirect();
    $this->withSession(['marketplace_identity' => $this->owner->id])->get($this->network.'?as=person:'.$this->owner->id)
        ->assertOk()->assertSee('data-network-switch="connections"', false)->assertSeeText('Friend request');
    $this->post($person.$this->fan->id.'/friend', ['actor' => 'person:'.$this->owner->id, 'action' => 'accept'])->assertRedirect();
    $this->flushSession();
    $this->withSession(['marketplace_identity' => $this->fan->id])->get($this->network)
        ->assertOk()->assertSeeText('This friendship is private.')->assertSee('/account/favorites?view=makers')->assertSeeText('Privacy & alerts');
    $profile = DB::table('marketplace_social_people')->where('identity_id', $this->fan->id)->sole();
    expect((bool) $profile->notify_friend)->toBeFalse()->and((bool) $profile->notify_circle)->toBeTrue()
        ->and((bool) $profile->share_passport)->toBeFalse()->and((bool) $profile->recognition)->toBeFalse()
        ->and(DB::table('marketplace_customer_notifications')->where('kind', 'social_friend')->count())->toBe(0);
});

test('connects a shopper to their circles, friends and ranked makers', function (): void {
    config(['marketplace.basket_design_preview' => true]);
    if (getenv('SOCIAL_HUB_FIXTURES')) {
        $this->withVite();
    }
    $capture = function (string $name, $response): void {
        if (getenv('SOCIAL_HUB_FIXTURES')) {
            $directory = storage_path('framework/testing/basket-review');
            \Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
            file_put_contents($directory.'/social-hub-'.$name.'.html', $response->getContent());
        }
    };

    config(['marketplace.profile' => 'markets']);
    $capture('guest', $this->get($this->network)->assertOk());
    DB::table('marketplace_social_people')->insert([
        ['identity_id' => $this->fan->id, 'public_name' => 'Jess Harper', 'discoverable' => true],
        ['identity_id' => $this->owner->id, 'public_name' => 'Mara Kim', 'discoverable' => true],
    ]);
    $circles = app(\App\Services\Marketplace\MakerCircles::class);
    $joined = $circles->create($this->maker->id, 'Sunday Pottery', 'A place for clay and conversation.');
    $invited = $circles->create($this->maker->id, 'Kiln Club', 'Meet the makers behind the kiln.');
    $requested = $circles->create($this->maker->id, 'Glaze Notes', 'Share your latest glaze samples.');
    $founderOnly = $circles->create($this->maker->id, 'Made in the Foothills', 'A circle for local studios.');
    $person = 'person:'.$this->fan->id;
    $maker = 'maker:'.$this->maker->id;
    $circleUrl = $this->network.'/circles/';
    $friendUrl = $this->network.'/profiles/person/';

    $this->withSession(['marketplace_identity' => $this->owner->id]);
    foreach ([$joined, $invited] as $circle) {
        $this->post($circleUrl.$circle.'/members', ['actor' => $maker, 'action' => 'invite', 'target' => $person])->assertRedirect();
    }
    $this->post($friendUrl.$this->fan->id.'/friend', ['actor' => 'person:'.$this->owner->id, 'action' => 'request'])->assertRedirect();
    $this->withSession(['marketplace_identity' => $this->fan->id])
        ->post($circleUrl.$joined.'/members', ['actor' => $person, 'action' => 'accept'])->assertRedirect();
    $this->post($circleUrl.$requested.'/members', ['actor' => $person, 'action' => 'join'])->assertRedirect();

    $listing = \App\Models\Marketplace\Listing::create(['maker_id' => $this->maker->id, 'slug' => 'clay-bowl', 'title' => 'Clay bowl',
        'description' => 'Handmade', 'category' => 'Ceramics', 'status' => 'approved', 'stock_quantity' => 5, 'price_cents' => 2400,
        'images' => ['/images/marketplace/categories/ceramics.jpg']]);
    $favorites = app(\App\Services\Marketplace\CustomerFavorites::class);
    $favorites->setPreference($this->fan, $listing, 'saved', true);
    $favorites->changeMaker($this->fan, $this->maker, 'add', null, false);
    $top = route('marketplace.public.account.favorites', ['view' => 'makers']);
    $hub = $this->get($this->network)->assertOk()
        ->assertSee($top.'#favorite-makers', false)->assertSeeText('Accept request')->assertSeeText('Your circles');
    expect($hub->headers->hasCacheControlDirective('no-store'))->toBeTrue()
        ->and($hub->headers->hasCacheControlDirective('private'))->toBeTrue();
    expect($hub->viewData('myCircles')->pluck('status', 'id')->all())
        ->toBe([$invited => 'invited', $joined => 'member', $requested => 'requested']);
    expect($hub->viewData('circles')->pluck('id')->all())->toBe([$founderOnly]);
    $capture('initial', $hub);
    $capture('invite', $this->get($circleUrl.$invited)->assertOk());
    $capture('member', $this->get($circleUrl.$joined)->assertOk());
    $capture('top-eight', $this->get($top)->assertOk()->assertSeeText('Your Top 8 makers')->assertSeeText('Create share link'));
    $this->get(route('marketplace.public.account.favorites'))->assertOk()->assertSeeText('Clay bowl')->assertDontSeeText('Your Top 8 makers');

    $this->post($circleUrl.$invited.'/members', ['actor' => $person, 'action' => 'accept'])->assertRedirect();
    $capture('accepted', $this->get($circleUrl.$invited)->assertOk()->assertSeeText('Member · Jess Harper'));
    $updated = $this->get($this->network)->assertOk()->assertDontSeeText('Review invite');
    expect($updated->viewData('myCircles')->pluck('status', 'id')->all())
        ->toBe([$invited => 'member', $joined => 'member', $requested => 'requested']);
    $capture('updated', $updated);

    $friendReturn = $this->post($friendUrl.$this->owner->id.'/friend', ['actor' => $person, 'action' => 'accept'])->assertRedirect();
    expect(parse_url($friendReturn->headers->get('Location'), PHP_URL_FRAGMENT))->toBe('connections');
    $this->withSession(['marketplace_identity' => $this->owner->id])
        ->get(route('marketplace.public.account.notifications'))->assertOk()->assertSee($this->network.'#connections', false);
    $ownerCircles = $this->get($this->network.'?as='.rawurlencode($person))->assertOk()->viewData('myCircles');
    expect($ownerCircles->pluck('actor_kind')->unique()->all())->toBe(['maker'])
        ->and($ownerCircles->pluck('status')->unique()->all())->toBe(['member']);
    $this->withSession(['marketplace_identity' => null])->get($this->network)
        ->assertOk()->assertDontSeeText('Your circles')->assertDontSeeText('Review invite');
});

test('shoppers choose their public timeline and can revoke posts, photos, tags and Top 8', function (): void {
    config(['marketplace.basket_design_preview' => true]);
    $url = $this->network.'/profiles/person/'.$this->fan->id;
    $settings = $this->network.'/preferences';
    $visitor = Identity::create(['email' => 'visitor@social.test', 'active' => true]);
    DB::table('marketplace_social_people')->insert(['identity_id' => $visitor->id, 'public_name' => 'Alex', 'discoverable' => true]);
    $story = fn ($id, $body) => CommunityEntry::create(['identity_id' => $id, 'request_key' => (string) Str::uuid(), 'actor_kind' => 'customer',
        'public_name' => 'John Collins', 'body' => $body, 'status' => 'published', 'published_at' => now()->subDay()]);
    $pin = $story($this->fan->id, 'I went for coffee and came home with the cup.');
    $second = $story($this->fan->id, 'The last flowers of the season.');
    $other = $story($visitor->id, 'Another member wrote this.');
    $story($this->fan->id, 'Unselected story');
    foreach ([$pin->id => 'ceramics', $second->id => 'flowers'] as $id => $subject) {
        DB::table('marketplace_community_photos')->insert(['entry_id' => $id, 'alt' => 'Market '.$subject,
            'jpeg' => base64_encode(file_get_contents(public_path('images/marketplace/categories/'.$subject.'.jpg')))]);
    }
    $this->maker->update(['name' => 'Sage Studio', 'image_url' => '/images/marketplace/categories/ceramics.jpg']);
    $listing = $this->maker->listings()->create(['slug' => 'cup', 'title' => 'Speckled stoneware cup', 'description' => 'Handmade cup',
        'category' => 'Ceramics', 'price_cents' => 2000, 'stock_quantity' => 2, 'images' => ['/images/marketplace/categories/ceramics.jpg'], 'status' => 'approved']);
    $ids = [$this->maker->id];
    foreach (['flowers' => 'Petal Row', 'handwoven' => 'Willow Lane'] as $subject => $name) {
        $ids[] = Maker::create(['slug' => $subject, 'name' => $name, 'city' => 'Greenville', 'story' => $name,
            'image_url' => '/images/marketplace/categories/'.$subject.'.jpg', 'status' => 'approved'])->id;
    }
    $list = \App\Models\Marketplace\CustomerTopEight::create(['identity_id' => $this->fan->id, 'maker_ids' => $ids, 'share_key' => Str::uuid()]);
    $circle = app(\App\Services\Marketplace\MakerCircles::class)->create($this->maker->id, 'Upstate Market Regulars', 'Weekend markets');
    DB::table('marketplace_circle_members')->insert(['circle_id' => $circle, 'actor_kind' => 'person', 'actor_id' => $this->fan->id, 'status' => 'member']);
    $business = Maker::create(['slug' => 'foothill-candle', 'name' => 'Foothill Candle Co.', 'city' => 'Easley', 'story' => 'Hand-poured candles', 'status' => 'approved']);
    $affiliation = Membership::create(['maker_id' => $business->id, 'identity_id' => $this->fan->id, 'role' => 'owner', 'active' => true]);
    $prefs = ['edit_showcase' => 1, 'profile_revision' => 0, 'public_name' => 'John Collins', 'cover_subject' => 'meadow',
        'affiliations' => ['maker:'.$affiliation->id],
        'public_intro' => 'Candle maker. Collector of handmade mugs.', 'discoverable' => 1, 'share_activity' => 0, 'share_passport' => 1,
        'public_town' => 'Easley, South Carolina', 'spotlight_id' => $pin->id, 'pinned_product' => 'https://circle.test/products/cup', 'profile_posts' => [$second->id]];
    $this->withSession(['marketplace_identity' => $this->fan->id]);
    $this->post($settings, ['profile_posts' => [$other->id]] + $prefs)->assertSessionHasErrors('profile_posts');
    $this->post($settings, ['pinned_product' => 'https://elsewhere.test/products/cup'] + $prefs)->assertSessionHasErrors('pinned_product');
    $this->post($settings, $prefs + ['public_portrait' => new UploadedFile(public_path('images/marketplace/channels/john-collins-moloul-avatar.webp'), 'photo.webp', 'image/webp', null, true)])->assertSessionHasNoErrors();
    $this->get($this->network)->assertOk()->assertSee('profile_posts[]')->assertSee('Easley, South Carolina');
    $this->get($url)->assertOk()->assertSee('Edit profile')->assertSee('View as a visitor');
    $this->get($url.'?visitor=1')->assertOk()->assertSee('Back to editing')->assertDontSee('Edit profile')->assertDontSee('data-community-like');
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withVite();
    }
    $page = $this->withSession(['marketplace_identity' => $visitor->id])->get($url)->assertOk()
        ->assertSeeInOrder(['I went for coffee', 'The last flowers'])->assertSee('Market ceramics')->assertSee('Market flowers')
        ->assertSee('Add friend')->assertSee('Easley, South Carolina')->assertSee('Petal Row')->assertSee('/products/cup')
        ->assertDontSee('Unselected story')->assertDontSee('Another member')->assertDontSee($this->fan->email);
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $directory = storage_path('framework/testing/basket-review');
        \Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
        file_put_contents($directory.'/shopper-profile-review.html', $page->getContent());
        $this->withoutVite();
    }
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withVite();
    }
    $guest = $this->withSession(['marketplace_identity' => null])->get($url)->assertOk()
        ->assertSee('Market ceramics')->assertDontSee('Block profile')->assertDontSee('Add friend');
    if (isset($directory)) {
        file_put_contents($directory.'/shopper-profile-guest.html', $guest->getContent());
        $login = $this->get('https://circle.test/account?role=customer&return_to=profile-'.$this->fan->id.'-photos')->assertOk();
        file_put_contents($directory.'/shopper-profile-sign-in.html', $login->getContent());
        $this->withoutVite();
    }
    $this->withSession(['marketplace_identity' => $visitor->id]);
    $list->update(['share_key' => null]);
    $listing->update(['stock_quantity' => 0]);
    $this->get($url)->assertOk()->assertDontSee('Petal Row')->assertDontSee('/products/cup')->assertSee('Market ceramics');
    $listing->update(['stock_quantity' => 1]);
    $pin->update(['status' => 'hidden']);
    $this->get($url)->assertOk()->assertDontSee('I went for coffee')->assertDontSee('Market ceramics')->assertDontSee('/products/cup');
    $this->withSession(['marketplace_identity' => $this->fan->id])->post($settings, ['spotlight_id' => null, 'pinned_product' => null] + $prefs)->assertSessionHasErrors('profile_revision');
    $this->post($settings, ['edit_showcase' => 1, 'profile_revision' => 1,
        'public_name' => 'John Collins', 'discoverable' => 1, 'spotlight_id' => null])->assertSessionHasNoErrors();
    $this->withSession(['marketplace_identity' => $visitor->id])->get($url)->assertOk()->assertDontSee('Market flowers')
        ->assertDontSee('The last flowers')->assertDontSee('Easley, South Carolina')->assertDontSee('href="#photos"', false);
    $this->post($url.'/friend', ['actor' => 'person:'.$visitor->id, 'action' => 'block'])->assertRedirect();
    $this->get($url)->assertNotFound();
});

test('a profile guest returns to their selected public tab after signing in', function (string $method) {
    config(['marketplace.basket_design_preview' => true]);
    Mail::fake();
    $viewer = Identity::create(['email' => 'visitor@social.test', 'active' => true]);
    DB::table('marketplace_social_people')->insert([
        'identity_id' => $this->fan->id, 'public_name' => 'A market regular', 'discoverable' => true,
    ]);
    DB::table('marketplace_customer_profiles')->insert([
        'identity_id' => $this->fan->id, 'town' => 'Private hometown', 'bio' => 'Private shopping notes',
    ]);
    $profile = $this->network.'/profiles/person/'.$this->fan->id;
    $account = 'https://circle.test/account';
    $intent = 'profile-'.$this->fan->id;
    $context = ['role' => 'customer', 'return_to' => $intent.'-about'];
    $login = $account.'?role=customer&return_to='.$context['return_to'];
    $this->get($profile)->assertOk()->assertSee($account.'?role=customer&return_to='.$intent);
    $this->get($login)->assertOk()->assertSee('You’ll return to this profile.')
        ->assertSee('name="return_to" value="'.$context['return_to'].'"', false);

    if ($method === 'password') {
        IdentityFactor::create(['identity_id' => $viewer->id, 'version' => 1, 'password_hash' => Hash::make('local-only-example')]);
        $this->from($login)->post($account.'/password', [...$context, 'email' => $viewer->email, 'password' => 'mistyped'])->assertRedirect($login);
        $result = $this->post($account.'/password', [...$context, 'email' => $viewer->email, 'password' => 'local-only-example']);
    } else {
        $this->post($account.'/link', [...$context, 'email' => $viewer->email, 'entry' => 'signin'])->assertRedirect($login);
        $link = Mail::sent(MarketplaceSignInMail::class)->sole()->signInUrl;
        $this->flushSession();
        $this->get($link)->assertOk()->assertSee('name="return_to" value="'.$context['return_to'].'"', false);
        parse_str(parse_url($link, PHP_URL_QUERY), $fields);
        $result = $this->post(strtok($link, '?'), ['role' => 'customer', ...$fields]);
    }
    $result->assertRedirect($profile.'#about');
    $this->get($account.'?role=customer&return_to='.$intent)->assertRedirect($profile);
    $this->get($profile)->assertOk()->assertSee('A market regular')->assertDontSee('Private hometown')
        ->assertDontSee('Private shopping notes')->assertDontSee($this->fan->email);
    $this->assertDatabaseCount('marketplace_friendships', 0);

    DB::table('marketplace_social_people')->where('identity_id', $this->fan->id)->update(['discoverable' => false]);
    $this->get($login)->assertRedirect($this->network)->assertSessionHas('status', 'This profile is no longer available.');
    DB::table('marketplace_social_people')->where('identity_id', $this->fan->id)->update(['discoverable' => true]);
    DB::table('marketplace_friendships')->insert(['actor_kind' => 'person', 'low_id' => $this->fan->id,
        'high_id' => $viewer->id, 'low_blocked' => true]);
    $this->get($login)->assertRedirect($this->network);
    $this->get($profile)->assertNotFound();
})->with(['password', 'email']);

test('a private shopper can block and unblock a public profile without enabling discovery', function (bool $basket) {
    config(['marketplace.basket_design_preview' => $basket]);
    if ($basket && getenv('BLOCK_FIXTURES')) {
        $this->withVite();
    }
    $capture = function ($response, string $name) use ($basket) {
        if ($basket && getenv('BLOCK_FIXTURES')) {
            $path = storage_path('framework/testing/basket-review');
            \Illuminate\Support\Facades\File::ensureDirectoryExists($path);
            file_put_contents($path.'/block-'.$name.'.html', $response->getContent());
        }
    };
    DB::table('marketplace_social_people')->insert(['identity_id' => $this->owner->id, 'public_name' => 'Alex', 'discoverable' => true]);
    $profile = $this->network.'/profiles/person/'.$this->owner->id;
    $action = $profile.'/friend';
    $mine = ['actor' => 'person:'.$this->fan->id];
    $this->get($profile)->assertOk()->assertDontSee('Block profile');
    $page = $this->withSession(['marketplace_identity' => $this->fan->id])->get($profile)->assertOk()->assertSee('Block profile')->assertDontSee('Add friend');
    $capture($page, 'profile');
    $this->post($action, ['actor' => 'person:'.$this->owner->id, 'action' => 'block'])->assertForbidden();
    $this->post($action, $mine + ['action' => 'request'])->assertForbidden();
    $this->post($action, $mine + ['action' => 'block'])->assertRedirect($this->network.'#connections');
    $this->get($profile)->assertNotFound();
    $hub = $this->get($this->network)->assertOk()->assertSee('Alex')->assertSee('Unblock')->assertDontSee($this->owner->email);
    $hub->assertSeeText($basket ? 'Profile, photos & posts' : 'Photo, cover & introduction')
        ->assertDontSeeText($basket ? 'Photo, cover & introduction' : 'Profile, photos & posts')
        ->assertDontSee('@else', false);
    $capture($hub, 'hub');
    DB::table('marketplace_social_people')->where('identity_id', $this->owner->id)->update(['discoverable' => false]);
    $this->get($this->network)->assertOk()->assertSee('Unavailable profile')->assertDontSee('Alex')->assertSee('Unblock');
    $this->post($action, $mine + ['action' => 'unblock'])->assertRedirect($this->network.'#connections');
    $this->get($this->network)->assertOk()->assertDontSee('Unblock');
    $this->assertDatabaseMissing('marketplace_social_people', ['identity_id' => $this->fan->id]);
    $this->assertDatabaseCount('marketplace_customer_notifications', 0);
})->with([true, false]);

test('public profile setup suggests roles and new follows without publishing private activity', function (): void {
    config(['marketplace.basket_design_preview' => true]);
    $role = 'maker:'.Membership::sole()->id;
    $this->get($this->network)->assertDontSee('name="share_following"', false);
    $this->withSession(['marketplace_identity' => $this->owner->id]);
    $page = $this->get($this->network)->assertOk()
        ->assertSee('/account/my-markets#passport')->assertSee('/account/my-markets#roundup')
        ->assertSee('name="affiliations[]" value="'.$role.'" checked', false)
        ->assertSee('name="share_following" value="1" checked', false)
        ->assertSee('name="share_top_eight" value="1" checked', false);
    foreach (['discoverable', 'share_passport', 'share_activity', 'recognition'] as $name) {
        $page->assertSee('name="'.$name.'" value="1"', false)->assertDontSee('name="'.$name.'" value="1" checked', false);
    }

    $settings = $this->network.'/preferences';
    $data = ['edit_showcase' => 1, 'profile_revision' => 0, 'public_name' => 'Taylor', 'discoverable' => 1, 'share_activity' => 0,
        'share_following' => 1, 'notify_circle' => 1, 'affiliations' => [$role]];
    $this->post($settings, $data)->assertSessionHasNoErrors();
    $this->get($this->network)->assertSee('name="share_following" value="1" checked', false)
        ->assertSee('value="'.$role.'" checked', false)->assertSee('name="notify_circle" value="1" checked', false);
    if (getenv('MM_PREFERENCE_FIXTURES')) {
        $this->withVite();
        $directory = storage_path('framework/testing/mm-preferences');
        File::ensureDirectoryExists($directory);
        file_put_contents($directory.'/profile.html', $this->get($this->network)->assertOk()->getContent());
        $this->withoutVite();
    }
    $this->from($this->network)->post($settings, ['edit_showcase' => 1, 'profile_revision' => 1, 'share_activity' => 0,
        'recognition' => 1, 'notify_friend' => 1])->assertSessionHasErrors('public_name');
    $this->get($this->network)->assertOk()->assertSee('name="notify_friend" value="1" checked', false)
        ->assertDontSee('value="'.$role.'" checked', false)->assertDontSee('name="share_following" value="1" checked', false)
        ->assertDontSee('name="discoverable" value="1" checked', false)->assertDontSee('name="notify_circle" value="1" checked', false);
});

test('profiles show only checked and currently approved business roles', function (): void {
    config(['marketplace.basket_design_preview' => true]);
    $staff = \App\Models\User::factory()->create();
    $market = \App\Models\Marketplace\Market::create(['name' => 'Kiln Fair', 'slug' => 'kiln-fair', 'status' => 'published',
        'address' => 'Market Square', 'starts_at' => now()->addWeek(), 'ends_at' => now()->addWeek()->addHours(3),
        'created_by' => $staff->id, 'timezone' => 'America/New_York']);
    $organizer = \App\Models\Marketplace\MarketOrganizer::create(['market_id' => $market->id, 'identity_id' => $this->owner->id,
        'requested_name' => 'Unverified name', 'status' => 'approved', 'reviewed_by' => $staff->id]);
    $membership = Membership::sole();
    $makerKey = 'maker:'.$membership->id;
    $marketKey = 'market:'.$organizer->id;
    $settings = $this->network.'/preferences';
    $profile = $this->network.'/profiles/person/'.$this->owner->id;
    $prefs = ['edit_showcase' => 1, 'profile_revision' => 0, 'public_name' => 'Casey Rivers', 'discoverable' => 1];

    $this->withSession(['marketplace_identity' => $this->fan->id])->post($settings, $prefs + ['affiliations' => [$makerKey]])
        ->assertSessionHasErrors('affiliations');
    $this->withSession(['marketplace_identity' => $this->owner->id])->post($settings, $prefs)->assertSessionHasNoErrors();
    $this->get($profile)->assertOk()->assertSee('Link a business')->assertDontSee('Local clay')->assertDontSee('Kiln Fair');
    $this->get($this->network)->assertDontSee('value="'.$makerKey.'" checked', false)->assertDontSee('value="'.$marketKey.'" checked', false);
    $this->get($this->network)->assertSee('name="affiliations[]"', false)->assertSee($makerKey)->assertSee($marketKey);
    $this->post($settings, ['profile_revision' => 1, 'affiliations' => [$makerKey]] + $prefs)->assertSessionHasNoErrors();
    $this->get($profile.'?visitor=1')->assertSee('Local clay')->assertDontSee('Kiln Fair');
    $this->post($settings, ['profile_revision' => 2, 'affiliations' => [$makerKey, $marketKey]] + $prefs)->assertSessionHasNoErrors();
    $this->withSession(['marketplace_identity' => null])->get($profile)->assertOk()->assertSee('Local clay')->assertSee('Kiln Fair')
        ->assertDontSee('Unverified name')->assertDontSee($this->owner->email);
    $market->update(['status' => 'draft']);
    $this->get($profile)->assertDontSee('Kiln Fair');
    $market->update(['status' => 'published']);
    $organizer->update(['status' => 'revoked']);
    $membership->update(['active' => false]);
    $this->get($profile)->assertDontSee('Local clay')->assertDontSee('Kiln Fair');
    $this->withSession(['marketplace_identity' => $this->owner->id])->post($settings,
        ['profile_revision' => 3, 'affiliations' => [$makerKey, $marketKey]] + $prefs)->assertSessionHasErrors('affiliations');
});

test('personal profiles keep the pin first and let only owners hide or restore approved personal posts', function (): void {
    config(['marketplace.basket_design_preview' => true, 'marketplace.customer_posts' => true]);
    $profile = $this->network.'/profiles/person/'.$this->fan->id;
    $feed = 'https://circle.test/community';
    $settings = $this->network.'/preferences';
    $prefs = ['edit_showcase' => 1, 'profile_revision' => 0, 'public_name' => 'Casey Rivers', 'discoverable' => 1];
    $this->withSession(['marketplace_identity' => $this->fan->id])->post($settings, $prefs)->assertSessionHasNoErrors();
    $this->get($feed)->assertOk()->assertSee('name="show_on_profile"', false)->assertSee('value="Casey Rivers"', false);
    $submit = function ($body, $name = 'Casey Rivers', $show = 1) use ($feed) {
        $data = ['request_key' => (string) Str::uuid(), 'actor' => 'customer', 'public_name' => $name, 'show_on_profile' => $show, 'body' => $body];
        $this->post($feed.'/posts', $data)->assertSessionHasNoErrors();
        $this->post($feed.'/posts', $data)->assertSessionHasNoErrors();

        return CommunityEntry::where('request_key', $data['request_key'])->sole();
    };
    $welcome = $submit('My welcome story');
    $recent = $submit('Weekend flower finds');
    $submit('Only in Community', 'Casey Rivers', 0);
    $submit('A different pen name', 'Alias');
    $this->get($profile)->assertDontSee('My welcome story')->assertDontSee('Weekend flower finds');
    CommunityEntry::query()->update(['status' => 'published', 'published_at' => now()]);
    $this->get($profile)->assertSeeInOrder(['Weekend flower finds', 'My welcome story'])->assertDontSee('Only in Community')
        ->assertDontSee('A different pen name')->assertSee('Hide from profile');
    $this->post($settings, ['profile_revision' => 3, 'spotlight_id' => $welcome->id] + $prefs)->assertSessionHasNoErrors();
    $page = $this->get($profile.'?visitor=1')->assertOk()->assertSeeInOrder(['My welcome story', 'Weekend flower finds'])
        ->assertDontSee('Hide from profile');
    expect(substr_count($page->getContent(), 'My welcome story'))->toBe(1);
    $toggle = $this->network.'/profile/posts/'.$welcome->id;
    $this->withSession(['marketplace_identity' => null])->post($toggle, ['show' => 0, 'profile_revision' => 4])->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->owner->id])->post($settings, $prefs)->assertSessionHasNoErrors();
    $this->post($toggle, ['show' => 0, 'profile_revision' => 1])->assertNotFound();
    $this->withSession(['marketplace_identity' => $this->fan->id])->from($profile)->post($toggle, ['show' => 0, 'profile_revision' => 4])
        ->assertRedirect($profile);
    $this->get($profile)->assertDontSee('My welcome story')->assertDontSee('Pinned')->assertSee('Weekend flower finds');
    $this->get($feed.'/mine')->assertSee('Show on profile')->assertSee('My welcome story');
    $this->post($toggle, ['show' => 1, 'profile_revision' => 4])->assertSessionHasErrors('profile_revision');
    $this->post($toggle, ['show' => 1, 'profile_revision' => 5])->assertSessionHasNoErrors();
    $this->get($profile)->assertSee('My welcome story');
    $recent->update(['status' => 'hidden']);
    $this->get($profile)->assertDontSee('Weekend flower finds');
    $this->post($this->network.'/profile/posts/'.$recent->id, ['show' => 1, 'profile_revision' => 6])->assertNotFound();
});

test('my profile and create post lead to the signed in person with a private setup fallback', function (): void {
    config(['marketplace.basket_design_preview' => true, 'marketplace.customer_posts' => true]);
    $me = $this->network.'/me';
    $profile = $this->network.'/profiles/person/'.$this->owner->id;
    $this->get($me)->assertRedirect('https://circle.test/account');
    $this->withSession(['marketplace_identity' => $this->owner->id])->get($me)->assertRedirect($this->network.'#preferences');
    $this->get($me.'?compose=1')->assertRedirect('https://circle.test/stories?compose=personal#personal-post');
    $personal = $this->get('https://circle.test/stories?compose=personal')->assertOk();
    expect($personal->getContent())->toMatch('/<details id="personal-post"\s+open\b/');
    DB::table('marketplace_social_people')->insert(['identity_id' => $this->owner->id, 'public_name' => 'River', 'discoverable' => true]);
    $this->get($me)->assertRedirect($profile);
    $this->get($me.'?compose=1')->assertRedirect($profile.'?compose=1');
    foreach (['/', '/account', '/stories'] as $page) {
        $this->get('https://circle.test'.$page)->assertOk()->assertSee('aria-label="Main navigation"', false)
            ->assertSee($me)->assertSee($me.'?compose=1');
    }
    $this->get($profile.'?compose=1')->assertSee('data-profile-post')->assertSee('data-open')->assertSee('What’s on your mind?');
    $this->get($profile.'?visitor=1')->assertDontSee('data-profile-post');
    $this->withSession(['marketplace_identity' => $this->fan->id])->get($profile.'?compose=1')->assertDontSee('data-profile-post');
    $this->withSession(['marketplace_identity' => null])->get($profile)->assertDontSee('data-profile-post')->assertDontSee($me);
    config(['marketplace.customer_posts' => false]);
    $this->withSession(['marketplace_identity' => $this->owner->id])->get($profile)->assertDontSee('data-profile-post')->assertDontSee($me.'?compose=1');
});

test('a personal composer binds the profile, preserves moderation and prevents duplicate or misattributed posts', function (): void {
    config(['marketplace.basket_design_preview' => true, 'marketplace.customer_posts' => true]);
    DB::table('marketplace_social_people')->insert(['identity_id' => $this->owner->id, 'public_name' => 'River', 'discoverable' => true]);
    $profile = $this->network.'/profiles/person/'.$this->owner->id;
    $post = 'https://circle.test/community/posts';
    $data = ['actor' => 'customer', 'profile_owner' => $this->owner->id, 'public_name' => 'River',
        'body' => 'Fresh from the kiln', 'request_key' => (string) Str::uuid()];
    $this->withSession(['marketplace_identity' => $this->fan->id])->post($post, $data)->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->owner->id])->from($profile);
    $this->post($post, ['actor' => 'maker:'.$this->maker->id] + $data)->assertForbidden();
    $this->post($post, ['public_name' => 'Old name'] + $data)->assertSessionHasErrors('public_name');
    $this->post($post, ['body' => ''] + $data)->assertSessionHasErrors('body');
    expect(CommunityEntry::count())->toBe(0);
    $this->post($post, $data)->assertRedirect($profile.'#posts')->assertSessionHas('profile_submitted');
    $this->post($post, $data)->assertRedirect($profile.'#posts');
    $item = CommunityEntry::sole();
    expect($item->maker_id)->toBeNull()->and($item->public_name)->toBe('River')->and($item->status)->toBe('pending');
    $this->get($profile)->assertSee('Submitted for review')->assertDontSee('Fresh from the kiln');
    $this->post($post, ['body' => 'Changed draft'] + $data)->assertSessionHasErrors('request_key');
    $item->update(['status' => 'published', 'published_at' => now()]);
    $this->withSession(['marketplace_identity' => null])->get($profile)->assertSee('Fresh from the kiln');
    $this->withSession(['marketplace_identity' => $this->owner->id]);
    DB::table('marketplace_social_people')->update(['discoverable' => false]);
    $this->post($post, ['request_key' => (string) Str::uuid()] + $data)->assertSessionHasErrors('public_name');
    expect(CommunityEntry::count())->toBe(1);
});

test('profile shop and market sections follow public assignments, live stock and confirmed booths', function (): void {
    config(['marketplace.basket_design_preview' => true]);
    $profile = $this->network.'/profiles/person/'.$this->owner->id;
    $staff = \App\Models\User::factory()->create();
    $market = fn ($name, $days) => \App\Models\Marketplace\Market::create([
        'name' => $name, 'slug' => Str::slug($name), 'status' => 'published', 'address' => 'Market Square',
        'image_url' => 'https://photos.test/market.jpg', 'timezone' => 'America/New_York', 'created_by' => $staff->id,
        'starts_at' => now()->addDays($days), 'ends_at' => now()->addDays($days)->addHours(2),
    ]);
    $fair = $market('Dawn Fair', 2);
    $hosted = $market('Arts Weekend', 3);
    $organizer = \App\Models\Marketplace\MarketOrganizer::create(['identity_id' => $this->owner->id, 'market_id' => $hosted->id,
        'status' => 'approved', 'requested_name' => 'Private organizer claim', 'reviewed_by' => $staff->id]);
    $role = Membership::sole();
    $unselected = Maker::create(['slug' => 'quiet', 'name' => 'Quiet studio', 'status' => 'approved', 'city' => 'Greer', 'story' => 'Prints']);
    $unselected->memberships()->create(['identity_id' => $this->owner->id, 'active' => true, 'role' => 'owner']);
    foreach ([$market('Old Fair', -1), $market('Application only', 1), $fair, $market('Quiet market', 4)] as $date) {
        $date->makers()->attach($date->name === 'Quiet market' ? $unselected->id : $this->maker->id,
            ['status' => $date->name === 'Application only' ? 'applied' : 'approved', 'booth' => 'A7', 'notes' => 'Internal vendor notes']);
    }
    foreach (['Mug' => ['approved', 2], 'Saucer' => ['approved', 0], 'Plate' => ['draft', 5]] as $name => [$status, $stock]) {
        $this->maker->listings()->create(['slug' => Str::slug($name), 'title' => $name, 'description' => $name,
            'category' => 'Ceramics', 'price_cents' => 1200, 'stock_quantity' => $stock, 'status' => $status, 'images' => []]);
    }
    $this->withSession(['marketplace_identity' => $this->owner->id])->post($this->network.'/preferences', [
        'edit_showcase' => 1, 'profile_revision' => 0, 'discoverable' => 1, 'public_name' => 'Cedar',
        'affiliations' => ['maker:'.$role->id, 'market:'.$organizer->id],
    ])->assertSessionHasNoErrors();
    DB::table('marketplace_maker_follows')->insert(['identity_id' => $this->fan->id, 'maker_id' => $this->maker->id]);
    $page = $this->withSession(['marketplace_identity' => $this->fan->id])->get($profile)->assertOk()
        ->assertSee('href="#shop"', false)->assertSee('/products/mug')->assertSee('Booth A7')->assertSee('Arts Weekend')
        ->assertDontSee('/products/saucer')->assertDontSee('/products/plate')->assertDontSee('Application only')
        ->assertDontSee('Private organizer claim')->assertDontSee('Internal vendor notes')->assertDontSee('Quiet studio');
    $shop = $page->viewData('profileShops')->sole();
    $dates = $page->viewData('profileMarkets');
    expect($shop->id)->toBe($this->maker->id)
        ->and($shop->listings->pluck('title')->all())->toBe(['Mug'])
        ->and($page->viewData('viewerFollowingIds')->all())->toBe([$shop->id])
        ->and($dates->pluck('name')->all())->toBe(['Dawn Fair', 'Arts Weekend'])
        ->and($dates[0]['booth'])->toBe('Booth A7')
        ->and($dates[0]['url'])->toContain('maker=local-clay#directory')
        ->and($dates[0]['photo'])->toBe($fair->image_url)
        ->and($dates[0]['maker'])->toBe($shop->name)
        ->and($dates[1]['booth'])->toBeNull()
        ->and($dates[1]['organizer'])->toBeTrue();

    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        config(['marketplace.customer_posts' => true]);
        $this->withVite();
        $entry = CommunityEntry::create(['identity_id' => $this->owner->id, 'request_key' => (string) Str::uuid(),
            'actor_kind' => 'customer', 'public_name' => 'Cedar', 'body' => 'See you at our booth on Saturday!',
            'status' => 'published', 'published_at' => now()->subDay()]);
        DB::table('marketplace_social_people')->where('identity_id', $this->owner->id)->update(['spotlight_id' => $entry->id]);
        $directory = storage_path('framework/testing/basket-review');
        File::ensureDirectoryExists($directory);
        $html = $this->withSession(['marketplace_identity' => $this->owner->id])->get($profile)
            ->assertOk()->assertSee('sp-prompt')->assertSee('See you at our booth')->assertSee('My next market')->getContent();
        file_put_contents($directory.'/shopper-profile-owner-market.html', $html);
        $destination = $this->get($this->network.'/me?compose=1')->assertRedirect()->headers->get('Location');
        $compose = $this->get($destination)->assertOk()->assertSee('data-open')->getContent();
        file_put_contents($directory.'/shopper-compose.json', json_encode(['url' => $destination, 'html' => $compose], JSON_THROW_ON_ERROR));
        $this->withoutVite();
    }

    app(\App\Services\Marketplace\MarketNotices::class)->save('market:'.$fair->id, $fair->id,
        ['notice_type' => 'cancelled', 'notice_text' => 'Weather cancellation'], false);
    $this->maker->listings()->where('slug', 'mug')->update(['stock_quantity' => 0]);
    $page = $this->withSession(['marketplace_identity' => $this->owner->id])->get($profile.'?visitor=1')->assertOk()
        ->assertDontSee('/products/mug')->assertDontSee('Booth A7')->assertDontSee('Dawn Fair');
    expect($page->viewData('profileShops')->sole()->listings)->toBeEmpty()
        ->and($page->viewData('profileMarkets')->pluck('name')->all())->toBe(['Arts Weekend'])
        ->and($page->viewData('viewerFollowingIds'))->toBeEmpty();
    $role->update(['active' => false]);
    $organizer->update(['status' => 'revoked']);
    $page = $this->withSession(['marketplace_identity' => null])->get($profile)->assertOk();
    expect($page->viewData('profileShops'))->toBeEmpty()->and($page->viewData('profileMarkets'))->toBeEmpty();
});

test('the profile owner sees accepted active friends and private follows while public lists require both permissions', function (): void {
    config(['marketplace.basket_design_preview' => true]);
    $profile = $this->network.'/profiles/person/'.$this->fan->id;
    $settings = $this->network.'/preferences';
    $prefs = ['edit_showcase' => 1, 'discoverable' => 1, 'public_name' => 'Alex'];
    $this->withSession(['marketplace_identity' => $this->fan->id])->post($settings, ['profile_revision' => 0] + $prefs)->assertSessionHasNoErrors();
    foreach (['Friend', 'Private', 'Blocked', 'Inactive', 'Pending'] as $name) {
        $other = Identity::create(['email' => $name.'@social.test', 'active' => $name !== 'Inactive']);
        DB::table('marketplace_social_people')->insert(['identity_id' => $other->id,
            'public_name' => $name.' Person', 'discoverable' => $name !== 'Private']);
        DB::table('marketplace_friendships')->insert(['actor_kind' => 'person', 'low_id' => $this->fan->id, 'high_id' => $other->id,
            'low_shared' => true, 'high_shared' => true, 'high_blocked' => $name === 'Blocked', 'accepted' => $name !== 'Pending']);
    }
    $private = Maker::create(['slug' => 'ink', 'name' => 'Private Ink', 'status' => 'approved', 'city' => 'Greer', 'story' => 'Prints']);
    $hidden = Maker::create(['slug' => 'wood', 'name' => 'Hidden Wood', 'status' => 'pending', 'city' => 'Greer', 'story' => 'Tables']);
    foreach ([$this->maker, $private, $hidden] as $maker) {
        DB::table('marketplace_maker_follows')->insert(['identity_id' => $this->fan->id, 'maker_id' => $maker->id, 'share_name' => $maker !== $private]);
    }
    $owner = $this->get($profile)->assertOk()->assertSee('Friend Person')->assertSee('Private Ink')
        ->assertDontSee('Private Person')->assertDontSee('Inactive Person')->assertDontSee('Blocked Person')->assertDontSee('Pending Person');
    expect($owner->viewData('profileFriends')->pluck('name')->all())->toBe(['Friend Person'])
        ->and($owner->viewData('profileFollowing')->pluck('name')->all())->toBe(['Local clay', 'Private Ink']);
    $preview = $this->get($profile.'?visitor=1')->assertOk()->assertDontSee('Friend Person')->assertDontSee('Private Ink');
    expect($preview->viewData('friendsPage'))->toBeNull()->and($preview->viewData('followingPage'))->toBeNull();

    $this->post($settings, ['profile_revision' => 1, 'share_following' => 1] + $prefs)->assertSessionHasNoErrors();
    // Old follows stay private, including when the shopper already shared a chat name.
    $this->get($profile.'?visitor=1')->assertDontSee('Local clay')->assertDontSee('Private Ink');
    $follows = app(\App\Services\Marketplace\MakerFollows::class);
    $follows->unfollow($this->fan, $this->maker);
    $follows->follow($this->fan, $this->maker);
    $this->post($settings, ['profile_revision' => 3, 'share_following' => 1] + $prefs)->assertSessionHasNoErrors();
    $this->post($settings, ['profile_revision' => 1] + $prefs)->assertSessionHasErrors('profile_revision');
    $public = $this->withSession(['marketplace_identity' => null])->get($profile)->assertOk()
        ->assertSee('Local clay')->assertDontSee('Friend Person')->assertDontSee('Private Ink')->assertDontSee('Hidden Wood');
    expect($public->viewData('profileFriends'))->toBeEmpty()
        ->and($public->viewData('profileFollowing')->pluck('name')->all())->toBe(['Local clay']);
    $visitor = Identity::create(['email' => 'visitor@social.test', 'active' => true]);
    DB::table('marketplace_friendships')->insert(['actor_kind' => 'person', 'low_id' => $this->owner->id, 'high_id' => $visitor->id, 'high_blocked' => true]);
    expect($this->withSession(['marketplace_identity' => $visitor->id])->get($profile)->assertOk()->viewData('profileFollowing'))->toBeEmpty();
    $this->withSession(['marketplace_identity' => $this->fan->id])->post($settings, ['profile_revision' => 4] + $prefs)->assertSessionHasNoErrors();
    expect($this->get($profile.'?visitor=1')->assertOk()->viewData('profileFollowing'))->toBeEmpty();
});

test('a visitor block hides a co-owned shop across roles, shop products and shared favorites', function (): void {
    config(['marketplace.basket_design_preview' => true]);
    $profile = $this->network.'/profiles/person/'.$this->owner->id;
    $viewer = Identity::create(['email' => 'visitor@social.test', 'active' => true]);
    $this->maker->memberships()->create(['identity_id' => $this->fan->id, 'active' => true, 'role' => 'owner']);
    \App\Models\Marketplace\CustomerTopEight::create(['identity_id' => $this->owner->id, 'maker_ids' => [$this->maker->id], 'share_key' => Str::uuid()]);
    $this->withSession(['marketplace_identity' => $this->owner->id])->post($this->network.'/preferences', [
        'edit_showcase' => 1, 'profile_revision' => 0, 'discoverable' => 1, 'public_name' => 'Rowan', 'share_passport' => 1,
        'affiliations' => ['maker:'.Membership::where('identity_id', $this->owner->id)->sole()->id],
    ])->assertSessionHasNoErrors();
    $visible = $this->withSession(['marketplace_identity' => $viewer->id])->get($profile)->assertOk()->assertSee('Local clay');
    expect($visible->viewData('profileShops'))->toHaveCount(1)->and($visible->viewData('top'))->toHaveCount(1);
    DB::table('marketplace_friendships')->insert(['actor_kind' => 'person', 'low_id' => $this->fan->id, 'high_id' => $viewer->id, 'low_blocked' => true]);
    $page = $this->get($profile)->assertOk()->assertSee('Rowan')->assertDontSee('Local clay');
    expect($page->viewData('affiliations'))->toBeEmpty()->and($page->viewData('profileShops'))->toBeEmpty()
        ->and($page->viewData('top'))->toBeEmpty();
});

describe('business posts on personal profiles', function (): void {
    beforeEach(function (): void {
        config(['marketplace.basket_design_preview' => true]);
        $this->firstRole = Membership::sole();
        $this->otherShop = Maker::create(['name' => 'River press', 'slug' => 'river-press', 'city' => 'Greer', 'story' => 'Paper', 'status' => 'approved']);
        $this->secondRole = $this->otherShop->memberships()->create(['identity_id' => $this->owner->id, 'role' => 'owner', 'active' => true]);
        $this->profile = $this->network.'/profiles/person/'.$this->owner->id;
        $this->preferences = ['public_name' => 'Rowan Lake', 'discoverable' => 1, 'edit_showcase' => 1,
            'affiliations' => ['maker:'.$this->firstRole->id, 'maker:'.$this->secondRole->id]];
        $this->withSession(['marketplace_identity' => $this->owner->id])->post($this->network.'/preferences',
            ['profile_revision' => 0] + $this->preferences)->assertSessionHasNoErrors();
        $this->compose = 'https://circle.test/maker/'.$this->maker->id.'/update';
        $this->secondComposer = 'https://circle.test/maker/'.$this->otherShop->id.'/update';
        $this->draft = ['story_format' => 'update', 'request_key' => (string) Str::uuid(), 'body' => 'Glazing the next batch'];
        $this->shared = ['share_shop' => $this->maker->id] + $this->draft;
    });

    it('shares only the selected submission after review and preserves the original byline, photo and likes', function (): void {
        foreach ([$this->compose => $this->maker, $this->secondComposer => $this->otherShop] as $url => $shop) {
            $editor = $this->get($url)->assertOk()->assertSee('name="share_shop" value="'.$shop->id.'"', false);
            expect($editor->getContent())->not->toMatch('/name="share_shop"[^>]+\bchecked\b/');
        }
        $shared = $this->shared + ['photo' => UploadedFile::fake()->image('glaze.png', 64, 64), 'alt' => 'Blue glaze sample'];
        $second = ['request_key' => (string) Str::uuid(), 'body' => 'New block prints'] + $this->draft;
        $this->post($this->compose, $shared)->assertSessionHasNoErrors()->assertRedirect('https://circle.test/community/mine');
        $first = CommunityEntry::sole();
        $this->get('https://circle.test/community/mine')->assertOk()->assertSeeText('Shop and personal profile after approval');
        $this->post($this->compose, $shared)->assertSessionHas('story_receipt', $first->id);
        $this->post($this->secondComposer, ['share_shop' => $this->otherShop->id] + $shared)->assertConflict();
        $this->post($this->secondComposer, $second)->assertSessionHasNoErrors();
        $other = CommunityEntry::where('maker_id', $this->otherShop->id)->sole();
        expect(CommunityEntry::count())->toBe(2)->and($first->status)->toBe('pending')
            ->and($first->maker_id)->toBe($this->maker->id)->and($first->public_name)->toBe($this->maker->name)
            ->and($other->status)->toBe('pending')->and($other->public_name)->toBe($this->otherShop->name);
        $this->get($this->profile)->assertOk()->assertDontSee($first->body)->assertDontSee('Blue glaze sample')->assertDontSee($other->body);
        $this->post($this->network.'/profile/posts/'.$first->id, ['profile_revision' => 2, 'show' => 1])->assertNotFound();
        CommunityEntry::query()->update(['status' => 'published', 'published_at' => now()]);
        $this->get('https://circle.test/community/mine')->assertOk()->assertSee('Hide from profile')->assertSee('Show on profile');
        $this->withSession(['marketplace_identity' => $this->fan->id]);
        $this->postJson('https://circle.test/community/entries/'.$first->id.'/like', ['liked' => 1])->assertOk()->assertJsonPath('likes', 1);
        $page = $this->get($this->profile)->assertOk()->assertSee($first->body)->assertSee('Blue glaze sample')->assertDontSee($other->body)
            ->assertSee('class="community-author" href="https://circle.test/makers/local-clay">Local clay</a>', false)
            ->assertSee('aria-description="1 like"', false)->assertDontSee('Hide from profile')->assertDontSee($this->owner->email);
        expect($page->viewData('stories')->sole()->id)->toBe($first->id)
            ->and($page->viewData('photos')->sole()->id)->toBe($first->id)
            ->and($page->viewData('person')->profile_revision)->toBe(2)
            ->and($other->likes()->count())->toBe(0);
        $this->get('https://circle.test/community/posts/'.$other->id)->assertOk()->assertSee($other->body)
            ->assertSee($this->otherShop->name)->assertDontSee($first->body)->assertDontSee('Rowan Lake');
    });

    it('rejects another shop, unlinked roles, non-owners and another author even at the same shop', function (): void {
        $this->post($this->compose, ['share_shop' => $this->otherShop->id] + $this->draft)->assertUnprocessable();
        $this->post($this->compose, ['profile_owner' => $this->fan->id] + $this->shared)->assertForbidden();
        $this->post('https://circle.test/community/posts', ['actor' => 'customer'] + $this->shared)->assertUnprocessable();
        $this->post($this->network.'/preferences', ['profile_revision' => 1, 'affiliations' => ['maker:'.$this->firstRole->id]]
            + $this->preferences)->assertSessionHasNoErrors();
        $this->get($this->secondComposer)->assertOk()->assertDontSee('name="share_shop"', false);
        $this->post($this->secondComposer, ['share_shop' => $this->otherShop->id] + $this->draft)->assertSessionHasErrors('share_shop');
        $this->withSession(['marketplace_identity' => $this->fan->id])->post($this->compose, $this->shared)->assertForbidden();
        expect(CommunityEntry::count())->toBe(0);
        $this->withSession(['marketplace_identity' => $this->owner->id])->post($this->compose, $this->shared)->assertSessionHasNoErrors();
        $first = CommunityEntry::sole();
        $first->update(['status' => 'published', 'published_at' => now()]);
        $partner = $this->maker->memberships()->create(['identity_id' => $this->fan->id, 'role' => 'owner', 'active' => true]);
        $this->withSession(['marketplace_identity' => $this->fan->id])->post($this->network.'/preferences',
            ['profile_revision' => 0, 'public_name' => 'Pat', 'affiliations' => ['maker:'.$partner->id]] + $this->preferences)->assertSessionHasNoErrors();
        $this->post($this->network.'/profile/posts/'.$first->id, ['profile_revision' => 1, 'show' => 1])->assertNotFound();
        $this->get($this->network.'/profiles/person/'.$this->fan->id)->assertOk()->assertDontSee($first->body);
        $this->get($this->profile)->assertOk()->assertSee($first->body);
    });

    it('lets the author hide or restore a specific published post without changing shop content or replaying an old choice', function (): void {
        $this->post($this->compose, $this->shared)->assertSessionHasNoErrors();
        $post = CommunityEntry::sole();
        $post->update(['status' => 'published', 'published_at' => now()]);
        $toggle = $this->network.'/profile/posts/'.$post->id;
        $this->get($this->profile)->assertOk()->assertSee($post->body)->assertSee('Hide from profile');
        $this->post($toggle, ['profile_revision' => 2, 'show' => 0])->assertSessionHasNoErrors();
        $this->post($this->compose, $this->shared)->assertSessionHas('story_receipt', $post->id);
        $this->get($this->profile)->assertOk()->assertDontSee($post->body);
        $this->get('https://circle.test/community/posts/'.$post->id)->assertOk()->assertSee($post->body);
        $this->post($toggle, ['profile_revision' => 2, 'show' => 1])->assertSessionHasErrors('profile_revision');
        $this->post($toggle, ['profile_revision' => 3, 'show' => 1])->assertSessionHasNoErrors();
        $this->get($this->profile.'?visitor=1')->assertOk()->assertSee($post->body)->assertDontSee('Hide from profile');
        $post->update(['status' => 'hidden']);
        $this->get($this->profile)->assertOk()->assertDontSee($post->body);
        $this->post($toggle, ['profile_revision' => 4, 'show' => 1])->assertNotFound();
        $post->update(['status' => 'published']);
        $this->maker->update(['status' => 'suspended']);
        $this->get($this->profile)->assertOk()->assertDontSee($post->body);
        $this->maker->update(['status' => 'approved']);
        $this->firstRole->update(['active' => false]);
        $this->get($this->profile)->assertOk()->assertDontSee($post->body);
        $this->post($toggle, ['profile_revision' => 4, 'show' => 1])->assertNotFound();
        $this->post($this->compose, $this->shared)->assertForbidden();
        expect(CommunityEntry::sole()->body)->toBe($this->draft['body'])->and($post->fresh()->status)->toBe('published');
    });
});

test('Top 8 can appear on a public profile independently of stamps and anonymous links', function () {
    config(['marketplace.basket_design_preview' => true]);
    $settings = $this->network.'/preferences';
    $profile = $this->network.'/profiles/person/'.$this->fan->id;
    $prefs = ['edit_showcase' => 1, 'edit_top_eight' => 1, 'public_name' => 'Wren', 'discoverable' => 1];
    $this->withSession(['marketplace_identity' => $this->fan->id]);
    $this->post($settings, ['profile_revision' => 0, 'share_top_eight' => 1] + $prefs)->assertSessionHasNoErrors();
    $this->get($profile)->assertOk()->assertDontSee('Manage business links')->assertDontSee('Link a business');
    $add = route('marketplace.public.account.top-eight.maker', $this->maker->slug);
    $this->get(route('marketplace.public.account.favorites', ['view' => 'makers', 'add' => 1]))
        ->assertSeeText('Your Top 8 appears on your public profile.')->assertSee('name="on_profile" value="1"', false);
    $this->post($add, ['action' => 'add'])->assertSessionHasErrors('maker');
    $this->post($add, ['action' => 'add', 'on_profile' => 1])->assertSessionHasNoErrors();
    $public = $this->withSession(['marketplace_identity' => null])->get($profile)->assertOk()->assertSeeText('Local clay');
    expect($public->viewData('passport'))->toBeNull()->and($public->viewData('top'))->toHaveCount(1)
        ->and(\App\Models\Marketplace\CustomerTopEight::findOrFail($this->fan->id)->share_key)->toBeNull();
    $this->withSession(['marketplace_identity' => $this->fan->id])->post($settings, ['profile_revision' => 1] + $prefs)->assertSessionHasNoErrors();
    $this->get($this->network)->assertDontSee('name="share_top_eight" value="1" checked', false);
    $this->get($profile.'?visitor=1')->assertDontSee('Local clay');
    app(\App\Services\Marketplace\CustomerFavorites::class)->share($this->fan, true);
    $this->get($profile.'?visitor=1')->assertDontSee('Local clay');
});

test('existing private and link-only Top 8 lists never start selected for public profiles', function () {
    config(['marketplace.basket_design_preview' => true]);
    $this->withSession(['marketplace_identity' => $this->fan->id]);
    $list = \App\Models\Marketplace\CustomerTopEight::create(['identity_id' => $this->fan->id, 'maker_ids' => [$this->maker->id]]);
    $this->get($this->network)->assertOk()->assertDontSee('name="share_top_eight" value="1" checked', false);
    $list->update(['share_key' => Str::uuid()]);
    $this->get($this->network)->assertOk()->assertDontSee('name="share_top_eight" value="1" checked', false);
});
