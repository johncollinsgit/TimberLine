<?php

use App\Models\Marketplace\EventPickupLine;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\VendorAccount;
use App\Models\User;
use App\Services\Marketplace\MarketNotices;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function () {
    Mail::fake();
    Http::preventStrayRequests();
    $this->withoutVite();
    $this->travelTo(Carbon::parse('2027-03-15 12:00 UTC'));
    config(['marketplace.enabled' => true, 'marketplace.host' => 'marketsandmakers.test',
        'marketplace.checkout_provider' => 'shopify', 'app.url' => 'https://app.theeverbranch.test',
        'marketplace.basket_design_preview' => true, 'marketplace.market_reminders' => true]);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => str_starts_with((string) $route->getName(), 'marketplace.public.') ? 0 : 1) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->host = Identity::create(['email' => 'host@example.test', 'active' => true]);
    $user = User::factory()->create();
    $this->newDate = function (int $day, Identity $owner) use ($user) {
        $start = Carbon::parse("2027-04-$day 10:00", 'America/New_York')->utc();
        $date = Market::create(['name' => 'Spring Market', 'slug' => 'spring-'.$day, 'address' => 'Easley, SC',
            'starts_at' => $start, 'ends_at' => $start->copy()->addHours(4), 'status' => 'published',
            'timezone' => 'America/New_York', 'created_by' => $user->id]);
        MarketOrganizer::create(['market_id' => $date->id, 'identity_id' => $owner->id, 'requested_name' => $date->name, 'status' => 'approved']);

        return $date;
    };
    $this->date = ($this->newDate)(10, $this->host);
    $this->url = fn (Market $date) => route('marketplace.public.organizer.dashboard', ['date' => $date->id]);
    $this->guest = function (string $name, ?bool $share, bool $discoverable = true) {
        $identity = Identity::create(['email' => uniqid().'@example.test', 'name' => 'Account Name Hidden', 'active' => true]);
        DB::table('marketplace_social_people')->insert(['identity_id' => $identity->id, 'public_name' => $name, 'discoverable' => $discoverable]);
        if ($share !== null) {
            DB::table('marketplace_market_rsvps')->insert(['identity_id' => $identity->id, 'market_id' => $this->date->id, 'going_at' => now(), 'share_name' => $share]);
        }

        return $identity;
    };
    $this->pay = function (Identity $buyer, Market $date, int $number) {
        $order = Order::create(['identity_id' => $buyer->id, 'checkout_id' => $number, 'provider' => 'stripe',
            'provider_order_gid' => Str::uuid(), 'number' => 'MM-'.$number, 'customer' => ['email' => $buyer->email],
            'email_hash' => hash('sha256', $buyer->email), 'group_key' => 'pickup:7', 'merchandise_cents' => 1200,
            'total_cents' => 1200, 'status' => 'paid', 'test_mode' => false, 'review_required' => false]);
        $line = $order->lines()->create(['maker_id' => 1, 'listing_id' => 1, 'provider_line_gid' => Str::uuid(),
            'title' => 'Wick trimmer', 'quantity' => 1, 'unit_price_cents' => 1200, 'maker_unit_cents' => 1019, 'rate_id' => 1]);
        EventPickupLine::create(['order_line_id' => $line->id, 'market_id' => $date->id, 'organizer_assignment_id' => $date->organizers()->first()->id,
            'organizer_identity_id' => $this->host->id, 'status' => 'reserved', 'terms' => [], 'reminder_at' => now(), 'resolve_at' => now()->addDay()]);

        return $order;
    };
    $this->withSession(['marketplace_identity' => $this->host->id]);
});

it('keeps a separate shopper count for the selected date and shares only opted-in, discoverable names', function () {
    $next = ($this->newDate)(17, $this->host);
    $url = ($this->url)($this->date);
    $this->get($url)->assertOk()->assertSee('No shopper RSVPs yet');
    VendorAccount::create(['market_id' => $this->date->id, 'name' => 'Pine Studio', 'status' => 'confirmed', 'fee_cents' => 0, 'accepted_at' => now()]);
    $guest = ($this->guest)('June & Clay', true);
    ($this->guest)('Avery Sparrow', true);
    ($this->guest)('Private Fern', false);
    ($this->guest)('Undiscoverable Ash', true, false);
    ($this->guest)('Dormant Rose', true)->update(['active' => false]);
    ($this->guest)('secret-contact@example.test', true);
    ($this->guest)('(555) 555-0188', true);
    $legacy = ($this->guest)('Legacy Pine', null);
    DB::table('marketplace_market_rsvps')->insert(['identity_id' => $legacy->id, 'market_id' => $this->date->id, 'going_at' => now()]);
    DB::table('marketplace_market_rsvps')->insert(['identity_id' => $guest->id, 'market_id' => $next->id, 'going_at' => now()]);

    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        $this->withVite();
    }
    $page = $this->get($url)->assertOk()->assertSee('7 shoppers going')->assertSee('1 confirmed')->assertSee('0 of 1 here')
        ->assertSeeInOrder(['View names', 'Avery Sparrow', 'June & Clay', '5 private names'])
        ->assertDontSee('Legacy Pine')->assertDontSee('Private Fern')->assertDontSee('Undiscoverable Ash')
        ->assertDontSee('Dormant Rose')->assertDontSee('Account Name Hidden')->assertDontSee($guest->email)
        ->assertDontSee('secret-contact@example.test')->assertDontSee('(555) 555-0188');
    expect($page->headers->get('Cache-Control'))->toContain('no-store');
    if (getenv('BASKET_PREVIEW_FIXTURES')) {
        File::ensureDirectoryExists(storage_path('framework/testing/basket-review'));
        File::put(storage_path('framework/testing/basket-review/organizer-guests.html'), $page->getContent());
    }
    $this->get(($this->url)($next))->assertOk()->assertSee('1 shopper going')->assertSee('Names private')
        ->assertDontSee('June & Clay')->assertDontSee('View names');
    DB::table('marketplace_social_people')->where('identity_id', $guest->id)->update(['discoverable' => false]);
    $this->get($url)->assertOk()->assertSee('7 shoppers going')->assertDontSee('June & Clay');
    config(['marketplace.market_reminders' => false]);
    $this->get($url)->assertOk()->assertDontSee('shopper-rsvps')->assertDontSee('Avery Sparrow');
    Http::assertNothingSent();
});

it('reflects opt in, opt out and removal through the real shopper attendance form', function () {
    $guest = ($this->guest)('Harbor Finch', null);
    $save = function (array $choices) use ($guest) {
        $this->withSession(['marketplace_identity' => $guest->id])
            ->post(route('marketplace.public.market-life.going', $this->date->id), $choices)
            ->assertSessionHasNoErrors()->assertRedirect();

        return $this->withSession(['marketplace_identity' => $this->host->id])
            ->get(($this->url)($this->date))->assertOk();
    };
    $save(['going' => 1])->assertSee('1 shopper going')->assertDontSee('Harbor Finch');
    $save(['going' => 1, 'share_name' => 1])->assertSee('Harbor Finch')->assertDontSee($guest->email);
    $save(['going' => 1, 'share_name' => 0])->assertSee('1 shopper going')->assertDontSee('Harbor Finch');
    $save(['going' => 0])->assertSee('No shopper RSVPs yet')->assertDontSee('Harbor Finch');
    Mail::assertNothingSent();
});

it('never shares names for another organizer, a cancelled event or a past date', function () {
    $guest = ($this->guest)('Visible Holly', true);
    $other = Identity::create(['email' => 'another@example.test', 'active' => true]);
    ($this->newDate)(17, $other);
    $url = ($this->url)($this->date);
    $this->withSession(['marketplace_identity' => $other->id])->get($url)->assertNotFound()->assertDontSee('Visible Holly');
    $this->withSession(['marketplace_identity' => $guest->id])->get($url)->assertRedirect()->assertDontSee('Visible Holly');
    $this->withSession(['marketplace_identity' => $this->host->id]);
    app(MarketNotices::class)->save('market:'.$this->date->id, $this->date->id, ['notice_text' => 'Weather cancellation', 'notice_type' => 'cancelled'], false);
    $this->get($url)->assertOk()->assertDontSee('shopper-rsvps')->assertDontSee('Visible Holly');
    $this->travelTo($this->date->ends_at->copy()->addDay());
    $this->get($url.'&when=past')->assertOk()->assertSee('1 shopper planned to come')->assertDontSee('Visible Holly');
});

it('counts live paid pickups once per shopper and never uses an order as permission to share a name', function () {
    $url = ($this->url)($this->date);
    $other = ($this->newDate)(17, $this->host);
    $pay = $this->pay;
    $buyer = ($this->guest)('Paid Private', null);
    $first = $pay($buyer, $this->date, 1);
    $second = $pay($buyer, $this->date, 2);
    $pay(($this->guest)('Paid Shared', true), $this->date, 3);
    $pay(($this->guest)('Other Date', null), $other, 4);
    $this->get($url)->assertOk()->assertSee('2 shoppers going')->assertSee('Paid Shared')
        ->assertDontSee('Paid Private')->assertDontSee($buyer->email)->assertDontSee('Other Date');
    $first->lines()->update(['refunded_quantity' => 1]);
    $this->get($url)->assertOk()->assertSee('2 shoppers going');
    $second->update(['review_required' => true]);
    $this->get($url)->assertOk()->assertSee('1 shopper going')->assertSee('Paid Shared');
    $second->update(['review_required' => false, 'test_mode' => true]);
    $this->get($url)->assertOk()->assertSee('1 shopper going');
});

it('keeps paged names scoped to one date and omits contact fields from the view', function () {
    foreach (range(10, 40) as $index) {
        ($this->guest)('Shopper '.$index, true);
    }
    $url = ($this->url)($this->date);
    $this->get($url)->assertOk()->assertSee('31 shoppers going')->assertSee('Shopper 10')
        ->assertDontSee('Shopper 40')->assertSee($url.'&shoppers=2#shopper-rsvps');
    $this->get($url.'&shoppers=2')->assertOk()->assertSee('Shopper 40')
        ->assertDontSee('Shopper 10')->assertSee($url.'&shoppers=1#shopper-rsvps');
});

if (getenv('BASKET_ATTENDANCE_BROWSER') === '1') {
    it('submits the mobile and desktop attendance popovers through the shopper and organizer routes', function () {
        expect(DB::connection()->getDatabaseName())->toBe(':memory:');
        $this->withVite();
        config(['marketplace_alerts.email_enabled' => true, 'marketplace_alerts.from' => 'hello@example.test',
            'services.sendgrid.api_key' => 'fixture-only', 'marketplace_alerts.sms_enabled' => false]);
        $guests = ['visitor' => ($this->guest)('Harbor Finch', null), 'paid' => ($this->guest)('Maple Reed', null)];
        ($this->pay)($guests['paid'], $this->date, 1);
        $event = route('marketplace.public.markets.show', $this->date->slug);
        $post = route('marketplace.public.market-life.going', $this->date->id);
        $organizer = ($this->url)($this->date);
        $dir = storage_path('framework/testing/basket-review');
        File::ensureDirectoryExists($dir);
        // Headless browser requests go through this test's in-memory Laravel instance, without opening a port.
        $process = proc_open(['node', 'scripts/qa/marketplace-basket-attendance.mjs', $event, $organizer, $post], [
            ['pipe', 'r'], ['pipe', 'w'], ['file', $dir.'/attendance-browser.log', 'w'],
        ], $pipes, base_path());
        $this->assertIsResource($process);
        try {
            while ($message = fgets($pipes[1])) {
                $request = json_decode($message, true, flags: JSON_THROW_ON_ERROR);
                $url = $request['url'];
                $identity = $url === $organizer ? $this->host : $guests[$request['guest']];
                $this->withSession(['marketplace_identity' => $identity->id]);
                if ($request['method'] === 'POST') {
                    $this->assertSame($post, $url);
                    parse_str($request['body'], $data);
                    $this->from($event)->post($post, $data)->assertSessionHasNoErrors()->assertRedirect($event);
                    // Follow the redirect locally so the browser never makes an unhandled redirect request.
                    $url = $event;
                }
                $this->assertContains($url, [$event, $organizer]);
                $response = ['html' => $this->get($url)->assertOk()->getContent()];
                fwrite($pipes[0], json_encode($response, JSON_THROW_ON_ERROR)."\n");
            }
        } finally {
            fclose($pipes[0]);
            fclose($pipes[1]);
            $code = proc_close($process);
        }
        $this->assertSame(0, $code, File::get($dir.'/attendance-browser.log'));
        $this->assertDatabaseMissing('marketplace_market_rsvps', ['identity_id' => $guests['visitor']->id]);
        $this->assertDatabaseHas('marketplace_market_rsvps', ['identity_id' => $guests['paid']->id, 'share_name' => false]);
        Http::assertNothingSent();
        Mail::assertNothingSent();
    });
}
