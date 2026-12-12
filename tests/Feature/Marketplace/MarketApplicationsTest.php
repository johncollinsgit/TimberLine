<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerApplication;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketCall;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Membership;
use App\Models\User;
use App\Services\Marketplace\MarketApplications;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

beforeEach(function (): void {
    $this->withoutVite();
    $staff = User::factory()->create();
    config(['marketplace.enabled' => true, 'marketplace.checkout_provider' => 'shopify', 'marketplace.host' => 'marketsandmakers.test',
        'app.url' => 'https://app.theeverbranch.test']);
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
    $this->organizer = Identity::create(['email' => 'fair@example.test', 'active' => true]);
    $this->member = Identity::create(['email' => 'shop@example.test', 'active' => true]);
    $this->market = Market::create(['name' => 'Paper fair', 'slug' => 'paper-fair', 'status' => 'published', 'address' => '12 Test Lane',
        'starts_at' => now()->addWeek(), 'ends_at' => now()->addWeek()->addHours(4), 'created_by' => $staff->id, 'timezone' => 'America/New_York']);
    MarketOrganizer::create(['market_id' => $this->market->id, 'identity_id' => $this->organizer->id,
        'requested_name' => $this->market->name, 'status' => 'approved', 'reviewed_by' => $staff->id]);
    $this->shop = Maker::create(['name' => 'Linwood Studio', 'slug' => 'linwood', 'city' => 'Easley', 'story' => 'Fibres', 'status' => 'approved']);
    Membership::create(['maker_id' => $this->shop->id, 'identity_id' => $this->member->id, 'role' => 'owner', 'active' => true]);
    $this->org = ['marketplace_identity' => $this->organizer->id];
    $this->owner = ['marketplace_identity' => $this->member->id];
    $this->host = 'https://marketsandmakers.test';
    $this->manage = $this->host.'/organizer/markets/'.$this->market->id.'/applications';
    $this->apply = $this->host.'/markets/'.$this->market->id.'/apply';
    $this->submit = $this->apply.'/'.$this->shop->id;
    $this->review = $this->manage.'/'.$this->shop->id.'/review';
    $this->settings = ['revision' => 0, 'mode' => 'hosted', 'terms' => 'Handmade only', 'capacity' => 1, 'categories' => 'Paper, Fabric', 'question' => 'How do you print?'];
    $this->form = ['action' => 'submit', 'revision' => 0, 'call_revision' => 1, 'category' => 'Paper', 'statement' => 'Letterpress stationery', 'answer' => 'Wood blocks', 'agree' => '1'];
    $this->form['event_version'] = app(MarketApplications::class)->eventVersion($this->market);
});

test('a date is listing only by default, can direct makers elsewhere and cannot be bypassed through the old endpoint', function () {
    $this->get($this->manage)->assertForbidden();
    $this->withSession($this->owner)->get($this->manage)->assertNotFound();
    $this->get($this->apply)->assertOk()->assertSee('isn’t taking new applications');
    $this->post($this->submit, $this->form)->assertConflict();
    $this->post($this->host.'/maker/'.$this->shop->id.'/markets', ['market_id' => $this->market->id, 'action' => 'apply'])->assertRedirect();
    expect(DB::table('marketplace_market_makers')->count())->toBe(0);
    $this->withSession($this->org)->get($this->manage)->assertOk()->assertSee('Listing only');
    $this->post($this->manage.'/settings', ['mode' => 'external', 'revision' => 0, 'url' => 'https://person:password@external.test/apply'])->assertSessionHasErrors('url');
    $this->post($this->manage.'/settings', ['mode' => 'external', 'revision' => 0, 'url' => 'https://external.test/apply'])->assertSessionHasNoErrors();
    $this->get($this->apply)->assertOk()->assertSee('https://external.test/apply');
    $this->post($this->manage.'/settings', $this->settings)->assertConflict();
    $this->post($this->manage.'/settings', ['mode' => 'invite', 'revision' => 1])->assertSessionHasNoErrors();
    $this->withSession($this->owner)->post($this->submit, $this->form)->assertConflict();
    expect(MakerApplication::count())->toBe(0);
});

test('an encrypted draft, review, offer and separate maker confirmation produce one roster entry and one booth', function () {
    $this->withSession($this->org)->post($this->manage.'/settings', $this->settings)->assertSessionHasNoErrors();
    $this->get($this->apply)->assertOk()->assertSee('Handmade only');
    $this->post($this->submit, $this->form)->assertForbidden();
    $this->withSession($this->owner)->get($this->apply)->assertOk()->assertSee('Send application');
    $this->post($this->submit, ['action' => 'draft', 'revision' => 0, 'call_revision' => 1, 'statement' => 'Early work', 'event_version' => $this->form['event_version']])->assertSessionHasNoErrors();
    $this->withSession($this->org)->get($this->manage)->assertOk()->assertDontSee('Early work');
    $this->withSession($this->owner)->post($this->submit, $this->form)->assertConflict();
    $this->post($this->submit, [...$this->form, 'revision' => 1, 'category' => 'Food'])->assertSessionHasErrors('category');
    $this->post($this->submit, [...$this->form, 'revision' => 1])->assertSessionHasNoErrors();
    expect(DB::table('marketplace_maker_applications')->value('submission'))->not->toContain('Letterpress');
    $this->withSession($this->org)->get($this->manage)->assertOk()->assertSee('Letterpress stationery');
    $this->post($this->review, ['action' => 'score', 'revision' => 2, 'score' => 4, 'note' => 'Private juror note'])->assertSessionHasNoErrors();
    $this->post($this->review, ['action' => 'waitlist', 'revision' => 3])->assertSessionHasNoErrors();
    $this->post($this->review, ['action' => 'offer', 'revision' => 4, 'feedback' => 'Welcome to the fair'])->assertSessionHasNoErrors();
    $this->post($this->review, ['action' => 'decline', 'revision' => 4])->assertConflict();
    expect(DB::table('marketplace_market_makers')->count())->toBe(0);
    $this->post($this->manage.'/settings', ['mode' => 'listing', 'revision' => 1])->assertSessionHasNoErrors();
    $this->withSession($this->owner)->get($this->apply)->assertOk()->assertSee('Welcome to the fair')->assertDontSee('Private juror note');
    $this->post($this->submit, ['action' => 'confirm', 'revision' => 5])->assertSessionHasNoErrors();
    $this->post($this->submit, ['action' => 'confirm', 'revision' => 5])->assertConflict();
    expect(DB::table('marketplace_market_makers')->sole()->status)->toBe('approved');
    $booth = ['maker_id' => $this->shop->id, 'revision' => 2, 'booth' => 'A4'];
    $this->post($this->manage.'/booths', $booth)->assertNotFound();
    $this->withSession($this->org)->post($this->manage.'/booths', $booth)->assertSessionHasNoErrors();
    $this->post($this->manage.'/booths', $booth)->assertConflict();
    $this->get($this->manage)->assertOk()->assertSee('A4 · current')->assertSee('$2');
    $this->withSession($this->owner)->get($this->apply)->assertOk()->assertSee('booth A4');
    $this->post($this->host.'/maker/'.$this->shop->id.'/markets', ['market_id' => $this->market->id, 'action' => 'withdraw'])->assertRedirect();
    expect(MakerApplication::sole()->status)->toBe('withdrawn');
});

test('a local deadline closes intake, preserves revision requests and prevents a stale offer after a venue change', function () {
    $deadline = now()->addDay()->timezone($this->market->timezone)->format('Y-m-d\TH:i');
    $this->withSession($this->org)->post($this->manage.'/settings', [...$this->settings, 'closes_at' => $deadline])->assertSessionHasNoErrors();
    expect(MarketCall::sole()->closes_at->timestamp)->toBe(now()->addDay()->startOfMinute()->timestamp);
    $this->withSession($this->owner)->post($this->submit, $this->form)->assertSessionHasNoErrors();
    $this->market->update(['address' => 'A new street']);
    $this->withSession($this->org)->post($this->review, ['action' => 'offer', 'revision' => 1])->assertConflict();
    $this->post($this->review, ['action' => 'revision', 'feedback' => 'Check the new address', 'revision' => 1])->assertSessionHasNoErrors();
    $this->travel(2)->days();
    expect(MarketCall::sole()->accepting($this->market))->toBeFalse();
    $this->withSession($this->owner)->post($this->submit, [...$this->form, 'revision' => 2])->assertConflict();
    $this->form['event_version'] = app(MarketApplications::class)->eventVersion($this->market);
    $this->post($this->submit, [...$this->form, 'revision' => 2, 'action' => 'draft'])->assertSessionHasNoErrors();
    $this->get($this->apply)->assertOk()->assertSee('Check the new address')->assertSee('Send application');
    $this->post($this->submit, [...$this->form, 'revision' => 3])->assertSessionHasNoErrors();
    $this->withSession($this->org)->post($this->review, ['action' => 'offer', 'revision' => 4])->assertSessionHasNoErrors();
    $other = Maker::create(['name' => 'The Press', 'slug' => 'the-press', 'city' => 'Easley', 'story' => 'Ink', 'status' => 'approved']);
    $this->post($this->host.'/organizer/markets/'.$this->market->id.'/makers', ['maker_id' => $other->id, 'action' => 'invite'])->assertConflict();
    $this->withSession($this->owner)->post($this->submit, ['action' => 'withdraw', 'revision' => 5])->assertSessionHasNoErrors();
    $this->post($this->submit, [...$this->form, 'revision' => 6])->assertConflict();
    expect(app(MarketApplications::class)->reserved($this->market->id))->toBe(0);
});

test('an organizer cannot review their own shop or assign the same booth through another roster form', function () {
    $this->withSession($this->org)->post($this->manage.'/settings', $this->settings)->assertSessionHasNoErrors();
    $this->withSession($this->owner)->post($this->submit, [...$this->form, 'agree' => '0'])->assertSessionHasErrors('agree');
    $this->post($this->submit, $this->form)->assertSessionHasNoErrors();
    Membership::create(['maker_id' => $this->shop->id, 'identity_id' => $this->organizer->id, 'role' => 'owner', 'active' => true]);
    $this->withSession($this->org)->post($this->review, ['action' => 'offer', 'revision' => 1])->assertForbidden();
    $this->get($this->manage)->assertDontSee('Letterpress stationery')->assertSee('Another organizer');
    $this->post($this->manage.'/settings', [...$this->settings, 'revision' => 1, 'capacity' => 5])->assertSessionHasNoErrors();
    $url = $this->host.'/organizer/markets/'.$this->market->id.'/makers';
    $this->post($url, ['action' => 'invite', 'maker_id' => $this->shop->id])->assertConflict();
    $a = Maker::create(['name' => 'One', 'slug' => 'one', 'status' => 'approved', 'city' => 'Easley', 'story' => 'Paper']);
    $b = Maker::create(['name' => 'Two', 'slug' => 'two', 'status' => 'approved', 'city' => 'Easley', 'story' => 'Paper']);
    $this->market->makers()->attach($a, ['status' => 'approved', 'booth' => 'A2']);
    $this->market->makers()->attach($b, ['status' => 'approved']);
    $this->post($url, ['action' => 'booth', 'maker_id' => $b->id, 'booth' => 'a2'])->assertConflict();
    $this->post($this->manage.'/booths', ['maker_id' => $b->id, 'revision' => 2, 'booth' => 'A2'])->assertConflict();
});

test('only managed confirmed applications count towards the post pilot estimate with both caps', function () {
    $this->withSession($this->org)->post($this->manage.'/settings', $this->settings)->assertSessionHasNoErrors();
    $second = $this->market->replicate();
    $second->slug = 'second-fair';
    $second->save();
    MarketCall::create(['market_id' => $second->id, 'owner_id' => $this->organizer->id, 'mode' => 'hosted', 'revision' => 1, 'details' => []]);
    foreach ([$this->market, $second] as $market) {
        foreach (range(1, 52) as $id) {
            MakerApplication::create(['id' => MakerApplication::keyFor($market->id, $id), 'maker_id' => $id, 'market_id' => $market->id,
                'status' => $id === 52 ? 'offered' : 'confirmed', 'submission' => [], 'revision' => 1]);
        }
    }
    expect(app(MarketApplications::class)->estimate($this->market, MarketCall::find($this->market->id)))->toEqual(['count' => 51, 'event' => 99, 'month' => 149]);
});
