<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Operation;
use App\Services\Marketplace\TravelersRest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function () {
    Mail::fake();
    $this->site = 'https://marketsandmakers.test';
    config(['app.url' => 'https://app.theeverbranch.test', 'marketplace.enabled' => true, 'marketplace.checkout_provider' => 'shopify', 'marketplace.host' => 'marketsandmakers.test']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new Illuminate\Routing\RouteCollection;
    foreach ([true, false] as $public) {
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with((string) $route->getName(), 'marketplace.public.') === $public) {
                $routes->add($route);
            }
        }
    }
    Route::setRoutes($routes);
    $this->withoutVite();
    $this->event = Market::create(['name' => 'Meadow Market', 'slug' => 'meadow-test', 'status' => 'published', 'address' => 'Square',
        'starts_at' => now()->addWeek(), 'ends_at' => now()->addWeek()->addHours(3), 'created_by' => 1]);
    $this->host = Identity::create(['email' => 'host@example.test', 'active' => true, 'name' => 'Robin']);
    $this->buyer = Identity::create(['email' => 'shopper@example.test', 'active' => true, 'name' => 'Evelyn']);
    $this->other = Identity::create(['email' => 'someone@example.test', 'active' => true]);
    $this->grant = MarketOrganizer::create(['market_id' => $this->event->id, 'requested_name' => $this->event->name, 'status' => 'approved', 'identity_id' => $this->host->id]);
    $this->asMember = fn ($member) => $this->withSession(['marketplace_identity' => $member->id]);
    $this->note = fn ($body) => ['body' => $body, 'request_id' => (string) Str::uuid()];
    $this->start = $this->site.'/account/markets/'.$this->event->id.'/contact';
    $this->inbox = $this->site.'/account/messages';
    $this->questions = $this->inbox.'?inquiries='.$this->event->id;
    $this->bell = $this->site.'/account/notifications';
    $this->threadUrl = fn ($id) => $this->site.'/account/market-messages/'.$id;
});

it('lets shoppers privately contact a claimed date and restricts deliveries to that team', function () {
    $note = ($this->note)('Where is the blue umbrella?');
    $this->get($this->start)->assertRedirect();
    $this->post($this->start, $note)->assertForbidden();
    ($this->asMember)($this->host)->get($this->start)->assertNotFound();
    ($this->asMember)($this->buyer)->get($this->start)->assertOk()->assertSeeText('Meadow Market')->assertDontSeeText($this->host->email);
    $this->post($this->start, ['body' => '  '])->assertSessionHasErrors(['request_id', 'body']);
    $this->post($this->start, $note)->assertRedirect()->assertSessionHasNoErrors();
    $this->post($this->start, $note)->assertRedirect();
    $line = Operation::where('kind', 'mm_inquiry_message')->sole();
    expect($line->getRawOriginal('payload'))->not->toContain($note['body']);
    $room = ($this->threadUrl)($line->subject_id);
    $this->get($this->start)->assertRedirect($room);
    $this->get($this->inbox)->assertOk()->assertSee($room)->assertDontSeeText($note['body']);
    $this->get($this->questions)->assertNotFound();
    ($this->asMember)($this->other)->get($room)->assertNotFound();
    $this->post($room, $note)->assertNotFound();
    $this->get($this->inbox)->assertDontSee($room);
    ($this->asMember)($this->host)->get($this->questions)->assertOk()->assertSee($room)->assertSeeText('1 unread')->assertDontSeeText($this->buyer->email);
    $this->get($this->bell.'?messages=1')->assertOk()->assertSee($room)->assertDontSeeText($note['body']);
    $this->get($this->bell.'/counts')->assertJson(['chats' => 1, 'total' => 1, 'shop_chats' => 0]);
    $this->get($room)->assertOk()->assertSeeText($note['body'])->assertDontSeeText($this->buyer->email)->assertDontSeeText('Evelyn');
    $this->get($this->bell.'/counts')->assertJson(['chats' => 0]);
    $this->post($room, ($this->note)('Next to the fountain.'))->assertRedirect($room);
    ($this->asMember)($this->buyer)->get($this->bell.'?messages=1')->assertSee($room)->assertDontSeeText('Next to the fountain.');
    $this->get($this->inbox)->assertSeeText('1 unread');
    $this->get($room)->assertOk()->assertSeeTextInOrder(['Next to the fountain.', $note['body']])->assertDontSeeText($this->host->email);
    $this->get($this->inbox)->assertDontSeeText('1 unread');
    $this->post($room, ['action' => 'close'])->assertRedirect($room);
    ($this->asMember)($this->host)->post($room, $note)->assertConflict();
    $this->get($room)->assertSeeText('This conversation is closed.');
    Mail::assertNothingOutgoing();
});

it('does not let a replacement organizer inherit private messages or retain revoked inbox access', function () {
    $note = ($this->note)('What time does music start?');
    ($this->asMember)($this->buyer)->post($this->start, $note)->assertRedirect();
    $room = ($this->threadUrl)(Operation::where('kind', 'mm_inquiry_message')->sole()->subject_id);
    $this->grant->update(['status' => 'revoked']);
    MarketOrganizer::create(['market_id' => $this->event->id, 'requested_name' => $this->event->name, 'status' => 'approved', 'identity_id' => $this->other->id]);
    foreach ([$this->host, $this->other] as $person) {
        ($this->asMember)($person)->get($room)->assertNotFound();
        $this->post($room, $note)->assertNotFound();
        $this->get($this->bell.'/counts')->assertJson(['total' => 0, 'chats' => 0]);
        $this->get($this->inbox)->assertDontSee($room);
    }
    ($this->asMember)($this->buyer)->get($room)->assertSeeText($note['body'])->assertSeeText('This conversation is closed.');
    $this->get($this->start)->assertOk()->assertDontSeeText($note['body']);
});

it('shows the newest active conversation first and makes ended dates read-only', function () {
    $this->freezeTime();
    foreach ([$this->buyer, $this->other] as $person) {
        ($this->asMember)($person)->post($this->start, ($this->note)('A question'))->assertRedirect();
    }
    [$first, $second] = Operation::where('kind', 'mm_inquiry_message')->orderBy('id')->pluck('subject_id')->map($this->threadUrl);
    ($this->asMember)($this->host)->get($this->questions)->assertSeeInOrder([$second, $first]);
    $this->post($first, ($this->note)('An answer'))->assertRedirect();
    $this->get($this->questions)->assertSeeInOrder([$first, $second]);
    $this->travelTo($this->event->ends_at);
    $this->get($first)->assertOk()->assertSeeText('This conversation is closed.');
    $this->post($first, ($this->note)('Too late'))->assertConflict();
    ($this->asMember)($this->buyer)->get($this->start)->assertNotFound();
    $this->event->update(['status' => 'draft']);
    $this->get($first)->assertNotFound();
    $this->get($this->bell.'/counts')->assertJson(['chats' => 0]);
});

it('uses the official TR fallback only when no eligible organizer exists', function () {
    $render = fn ($venue, $planner = null) => view('marketplace.tr.contact-organizer', ['dates' => collect([$this->event]), 'planner' => $planner, 'venue' => $venue])->render();
    expect($render('meadow'))->toContain('/account/markets/'.$this->event->id.'/contact')
        ->and($render('meadow', $this->host))->not->toContain('Contact organizer');
    $this->host->update(['active' => false]);
    expect($render(TravelersRest::VENUE))->toContain('https://www.travelersrestfarmersmarket.com/contact')
        ->and($render('meadow'))->not->toContain('Contact organizer');
    ($this->asMember)($this->buyer)->post($this->start, ($this->note)('Question'))->assertNotFound();
    expect(DB::table('marketplace_customer_notifications')->count())->toBe(0);
});

it('returns to the date composer after signing in without making a grant or sending a message', function () {
    $this->get($this->start)->assertSessionHas('mm_contact_organizer.date', $this->event->id)
        ->assertRedirect($this->site.'/account?role=customer&market='.$this->event->id);
    $this->get($this->site.'/account?role=customer&market='.$this->event->id)->assertOk()
        ->assertSee('name="market" value="'.$this->event->id.'"', false);
    $this->post($this->site.'/account/link', ['email' => $this->buyer->email, 'role' => 'customer', 'market' => $this->event->id])
        ->assertRedirect()->assertSessionHasNoErrors();
    $url = Mail::sent(\App\Mail\MarketplaceSignInMail::class)->sole()->signInUrl;
    parse_str(parse_url($url, PHP_URL_QUERY), $intent);
    $this->post(strtok($url, '?'), $intent)->assertRedirect($this->start)->assertSessionMissing('mm_contact_organizer');
    $this->get($this->start)->assertOk()->assertSeeText('Meadow Market');
    expect(MarketOrganizer::count())->toBe(1)->and(Operation::where('kind', 'mm_inquiry_message')->count())->toBe(0);
});

it('clears only notices for the messages and reader on the visible page', function () {
    MarketOrganizer::create(['market_id' => $this->event->id, 'requested_name' => $this->event->name, 'status' => 'approved', 'identity_id' => $this->other->id]);
    $chat = app(\App\Services\Marketplace\MarketOrganizerChat::class);
    for ($n = 1; $n <= 26; $n++) {
        $id = $chat->send($this->buyer, $this->event->id, null, ($this->note)('Question '.$n.'.'));
    }
    $room = ($this->threadUrl)($id);
    ($this->asMember)($this->host)->get($this->questions)->assertSeeText('26 unread');
    $this->get($room)->assertSeeText('Question 26.')->assertDontSeeText('Question 1.');
    $this->get($this->bell.'/counts')->assertJson(['chats' => 1]);
    $this->get($room.'?page=2')->assertSeeText('Question 1.');
    $this->get($this->bell.'/counts')->assertJson(['chats' => 0]);
    ($this->asMember)($this->other)->get($this->bell.'/counts')->assertJson(['chats' => 26]);
    $this->post($this->bell.'/read', ['messages' => 1])->assertRedirect();
    $this->get($this->bell.'/counts')->assertJson(['chats' => 0]);
    $this->get($room)->assertOk()->assertSeeText('Question 26.');
});

it('uses a fixed number of queries for multiple inbox rows and isolates dates', function () {
    $second = $this->event->replicate();
    $second->slug = 'meadow-second';
    $second->name = 'Meadow Night';
    $second->save();
    $assignment = $this->grant->replicate();
    $assignment->market_id = $second->id;
    $assignment->save();
    $chat = app(\App\Services\Marketplace\MarketOrganizerChat::class);
    foreach ([$this->buyer, $this->other] as $person) {
        $chat->send($person, $this->event->id, null, ($this->note)('First date'));
        $chat->send($person, $second->id, null, ($this->note)('Second date'));
    }
    DB::enableQueryLog();
    DB::flushQueryLog();
    $all = $chat->inbox($this->host);
    expect($all['inquiries']->total())->toBe(4)->and(count(DB::getQueryLog()))->toBeLessThanOrEqual(3);
    DB::flushQueryLog();
    $filtered = $chat->inbox($this->host, $this->event->id);
    expect($filtered['inquiries']->total())->toBe(2)->and(count(DB::getQueryLog()))->toBeLessThanOrEqual(3);
    DB::disableQueryLog();
    ($this->asMember)($this->host)->get($this->questions)->assertSeeText('Meadow Market')->assertDontSeeText('Meadow Night');
    $this->grant->update(['status' => 'revoked']);
    $this->get($this->questions)->assertNotFound();
    $this->get($this->bell.'/counts')->assertJson(['chats' => 2]);
});
