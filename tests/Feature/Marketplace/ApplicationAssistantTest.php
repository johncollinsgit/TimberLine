<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerApplication;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketCall;
use App\Models\Marketplace\MarketDraft;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Membership;
use App\Models\User;
use App\Services\Marketplace\ApplicationForm;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->withoutVite();
    Http::preventStrayRequests();
    Storage::fake('local');
    $this->travelTo(now()->startOfDay()->addHours(14));
    config(['marketplace.enabled' => true, 'marketplace.applications' => true, 'marketplace.host' => 'makers.test',
        'marketplace.checkout_provider' => 'shopify', 'marketplace.basket_design_preview' => true, 'marketplace.profile' => 'markets']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => ! str_starts_with((string) $route->getName(), 'marketplace.public.')) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->owner = Identity::create(['email' => 'maker@example.test', 'active' => true]);
    $this->other = Identity::create(['email' => 'second@example.test', 'active' => true]);
    $this->shop = Maker::create(['name' => 'Oak and Clay', 'status' => 'approved', 'slug' => 'oak-clay', 'city' => 'Easley', 'story' => 'Thrown by hand',
        'private_details' => ['application_details' => [$this->owner->id => ['category' => 'Ceramics', 'statement' => 'Private studio notes', 'portfolio' => 'https://example.test/work', 'answers' => ['price_range' => '$12 to $35']]]]]);
    $this->second = Maker::create(['name' => 'Willow', 'status' => 'approved', 'slug' => 'willow', 'city' => 'Greenville', 'story' => 'Gifts']);
    foreach ([$this->shop, $this->second] as $shop) {
        Membership::create(['maker_id' => $shop->id, 'identity_id' => $this->owner->id, 'role' => 'owner', 'active' => true]);
        DB::table('maker_plus_trials')->insert(['maker_id' => $shop->id, 'started_at' => now()->subDay(), 'ends_at' => now()->addMonth()]);
    }
    $this->withSession(['marketplace_identity' => $this->owner->id]);
    $this->url = route('marketplace.public.assistant.index', $this->shop->id);
    $this->link = ['name' => 'Clay spring', 'url' => 'https://example.org/new'];
    $this->start = function (array $data = []) {
        $this->post($this->url, $data + $this->link)->assertSessionHasNoErrors()->assertRedirect();

        return MarketDraft::firstOrFail();
    };
});

it('keeps encrypted applications separate across accounts and shops and blocks stale edits', function () {
    $this->get($this->url)->assertOk()->assertSee('Add application');
    $draft = ($this->start)();
    ($this->start)();
    expect(MarketDraft::count())->toBe(1)->and(Market::count())->toBe(0)
        ->and(DB::table('market_drafts')->value('details'))->not->toContain('Private studio notes');
    $path = $this->url.'/'.$draft->id;
    $this->get($path)->assertOk()->assertSee('Private studio notes')->assertSee('Oak and Clay')->assertSee('Ceramics')->assertSee('Price range');
    $this->postJson($path, ['version' => 1, 'action' => 'answers', 'answers' => ['name' => 'My studio', 'fee' => 'Dropped'], 'cursor' => 'category'])
        ->assertOk()->assertJsonPath('version', 2);
    $this->post($path, ['version' => 1, 'action' => 'answers', 'answers' => ['name' => 'Stale']])->assertSessionHasErrors('version');
    expect($draft->fresh()->details['answers'])->not->toHaveKey('fee');
    $this->flushSession()->get($path)->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->owner->id])->get($path)->assertOk()->assertSee('My studio')->assertSee('#q-category', false);
    $this->get(route('marketplace.public.assistant.show', [$this->second->id, $draft->id]))->assertNotFound();
    $this->get(route('marketplace.public.assistant.index', $this->second->id))->assertDontSee('Clay spring');
    $this->withSession(['marketplace_identity' => $this->other->id])->get($path)->assertForbidden();
    Membership::create(['identity_id' => $this->other->id, 'maker_id' => $this->shop->id, 'active' => true, 'role' => 'owner']);
    $this->get($path)->assertNotFound();
    Http::assertNothingSent();
});

it('uses the organizer question as the approval control label', function () {
    config(['marketplace_applications.ai_key' => 'fixture-only']);
    $draft = ($this->start)();
    $data = $draft->details;
    $data['fields'][] = ['id' => 'own_tent', 'label' => 'I will bring my own tent', 'type' => 'checkbox', 'required' => true];
    $draft->update(['details' => $data]);

    $show = $this->get($this->url.'/'.$draft->id)->assertOk()->assertSee('I will bring my own tent')->assertDontSee('Select this choice');
    $document = new \DOMDocument;
    // Inspect only the label around the real checkbox, preserving the private save path.
    @$document->loadHTML($show->getContent());
    $label = (new \DOMXPath($document))->query('//label[input[@id="a-own_tent" and @type="checkbox"]]')->item(0);
    expect(trim($label?->textContent ?? ''))->toBe('I will bring my own tent *');
    $this->postJson($this->url.'/'.$draft->id, ['version' => 1, 'action' => 'answers', 'answers' => ['own_tent' => '1']])
        ->assertOk();
    expect($draft->fresh()->details['answers']['own_tent'])->toBe('1');

    if ($dir = getenv('MARKETPLACE_FORM_REVIEW')) {
        file_put_contents($dir.'/Application-answers-fixture.html', $show->getContent());
        file_put_contents($dir.'/Application-import-fixture.html', $this->get($this->url)->assertOk()->getContent());
    }
});

it('tracks individual dates without creating an organizer application, permits retry, receipt retrieval, expiry and undo', function () {
    $ids = [];
    $staff = User::factory()->create();
    foreach ([2, 9] as $offset) {
        $market = Market::create(['name' => 'Spring clay', 'slug' => 'spring-clay-'.$offset, 'created_by' => $staff->id, 'status' => 'published', 'address' => 'Park', 'timezone' => 'America/New_York', 'starts_at' => now()->addDays($offset), 'ends_at' => now()->addDays($offset)->addHours(4)]);
        MarketOrganizer::create(['market_id' => $market->id, 'identity_id' => $this->other->id, 'status' => 'approved', 'requested_name' => 'Clay']);
        MarketCall::create(['market_id' => $market->id, 'owner_id' => $this->other->id, 'mode' => 'external', 'revision' => 1, 'details' => ['url' => 'https://example.org/application']]);
        $ids[] = $market->id;
    }
    $finder = route('marketplace.public.maker.dashboard', ['id' => $this->shop->id, 'tab' => 'markets']);
    $this->get($finder)->assertOk()->assertSee('Prepare application')->assertSee('my-applications?market='.$ids[0], false);
    $this->get($this->url.'?market='.$ids[0])->assertOk()->assertSee('Spring clay')->assertSee('https://example.org/application');
    $draft = ($this->start)(['dates' => [$ids[0]]]);
    $path = $this->url.'/'.$draft->id;
    $this->post($path, ['action' => 'dates', 'version' => 1, 'dates' => $ids])->assertSessionHasNoErrors();
    $this->post($path, ['action' => 'submit', 'version' => 2])->assertSessionHasNoErrors()->assertRedirect($path);
    $first = $draft->fresh()->submitted_at;
    $this->travel(5)->minutes();
    $this->post($path, ['action' => 'submit', 'version' => 2])->assertSessionHasNoErrors();
    expect($first)->not->toBeNull()->and($draft->fresh()->submitted_at->equalTo($first))->toBeTrue()
        ->and(MakerApplication::count())->toBe(0)
        ->and(array_column($this->shop->fresh()->private_details['plus_planner'][$this->owner->id]['items'], 'stage'))->toBe(['applied', 'applied']);
    $this->get($path)->assertOk()->assertSee('You marked this submitted');
    $receipt = "%PDF-1.4\n%private-only\n%%EOF";
    $this->post($path, ['action' => 'receipt', 'version' => 3, 'attachment' => UploadedFile::fake()->createWithContent('receipt.pdf', $receipt)])->assertSessionHasNoErrors();
    $this->get($path.'/files/receipt')->assertOk()->assertContent($receipt);
    $this->get(route('marketplace.public.assistant.file', [$this->second->id, $draft->id, 'receipt']))->assertNotFound();
    expect(Storage::disk('local')->get($draft->fresh()->details['files']['receipt']))->not->toContain('private-only');
    $this->post($path, ['action' => 'undo', 'version' => 4])->assertSessionHasNoErrors();
    expect($draft->fresh()->submitted_at)->toBeNull()->and($this->shop->fresh()->private_details['plus_planner'][$this->owner->id]['items'])->toBe([]);
    DB::table('maker_plus_trials')->where('maker_id', $this->shop->id)->update(['ends_at' => now()]);
    $this->get($path)->assertOk()->assertSee('Read only')->assertDontSee('Mark as submitted');
    $this->get($path.'/files/receipt')->assertOk();
    $this->post($path, ['action' => 'submit', 'version' => 5])->assertForbidden();
    $this->post($this->url, $this->link)->assertForbidden();
    $this->get(route('marketplace.public.applications.details', $this->shop->id))->assertOk();
    $this->withSession(['marketplace_identity' => $this->other->id])->get($path.'/files/receipt')->assertForbidden();
    Http::assertNothingSent();
});

it('retains unaffected answers, detects booth dependencies and flags an unrecognizable form', function () {
    $form = app(ApplicationForm::class);
    $html = '<form><input name="bio" aria-label="Bio"><select name="space" aria-label="Booth size"><option>Small</option><option>Large</option></select><input name="fee" aria-label="Booth fee"><input name="photo" type="file" required aria-label="Booth photo"></form>';
    $first = $form->website($html, false);
    $draft = $form->merge([], $first, ['statement' => 'Keep this']);
    $new = $form->merge($draft, $form->website(str_replace('Large', 'Double', $html), false), []);
    expect($new['check'])->toHaveCount(3)->and(array_values($new['answers'])[0])->toBe('Keep this')
        ->and($new['full'])->toBeFalse();
    $replacement = $form->merge($new, $form->website('<form><input name="who" aria-label="New business name" required></form>', false), []);
    expect($replacement['full'])->toBeTrue()->and($replacement['previous']['answers'])->toBe($new['answers']);
    expect($form->website('<form><input type="password"><input name="foo"></form>', false))->toBeNull();
});

it('requires permitted links and distinguishes a saved prefill from submission', function () {
    foreach (['http://localhost', 'https://127.0.0.1/file', 'javascript:alert(1)', 'https://user:pass@example.com/'] as $url) {
        $this->post($this->url, ['name' => 'Rejected', 'url' => $url])->assertSessionHasErrors('url');
    }
    $url = 'https://docs.google.com/forms/d/e/demo/viewform?usp=pp_url&entry.123=name&entry.126=portfolio';
    $draft = ($this->start)(['url' => $url]);
    $this->get($this->url.'/'.$draft->id)->assertOk()->assertSee('Share answers with Google')->assertDontSee('entry.123=Oak%20and%20Clay');
    $share = $this->url.'/'.$draft->id.'/share';
    $this->post($share, ['reviewed_version' => 2])->assertSessionHasErrors('reviewed_version');
    $out = $this->post($share, ['reviewed_version' => 1])->assertStatus(303)->assertHeader('Referrer-Policy', 'no-referrer');
    expect($out->headers->get('Location'))->toStartWith('https://docs.google.com/forms/d/e/demo/viewform?usp=pp_url&entry.123=Oak%20and%20Clay');
    expect($draft->fresh()->submitted_at)->toBeNull();
    expect(app(ApplicationForm::class)->prefill(str_replace('docs.google.com', 'example.org', $url), ['name' => 'test']))->toBeNull();
    Http::assertNothingSent();
});

it('preserves the previous answers when checks fail and refuses to silently import an unsafe file', function () {
    $draft = ($this->start)();
    $this->post($this->url.'/'.$draft->id, ['version' => 1, 'action' => 'recheck', 'blank' => '1'])->assertSessionHasNoErrors();
    expect($draft->fresh()->details['unverified'])->toBeTrue()->and($draft->fresh()->details['answers']['statement'])->toBe('Private studio notes');
    $this->post($this->url, ['name' => 'Wrong', 'pdf' => UploadedFile::fake()->createWithContent('file.pdf', 'fake text')])->assertSessionHasErrors('pdf');
    $this->get($this->url.'/'.$draft->id.'/files/copy')->assertForbidden();
});

it('keeps unavailable and confirmed dates when a maker edits the remaining choices', function () {
    $tracker = app(\App\Services\Marketplace\ApplicationTracker::class);
    $original = [1 => ['label' => 'Past'], 2 => ['label' => 'Closed'], 3 => ['label' => 'Accepted'], 4 => ['label' => 'Available']];
    $external = ['external' => true, 'closed' => false, 'official' => null];
    $choices = [2 => ['closed' => true] + $external, 3 => ['official' => 'Accepted'] + $external, 4 => $external];
    expect(array_keys($tracker->relink($choices, [], $original)))->toBe([1, 2, 3]);
    expect(fn () => $tracker->relink($choices, [2], $original))->toThrow(\Illuminate\Validation\ValidationException::class);
});

it('keeps scanned forms private and offers manual preparation without treating an upload as a complete form', function () {
    $original = "%PDF-1.4\n%scanned-source\n%%EOF";
    $draft = ($this->start)(['pdf' => UploadedFile::fake()->createWithContent('scan.pdf', $original)]);
    $path = $this->url.'/'.$draft->id;
    $this->get($path)->assertOk()->assertSee('Your answer kit')->assertDontSee('Download filled draft');
    $this->get($path.'/files/original')->assertOk()->assertContent($original);
    $this->get($path.'/files/copy')->assertStatus(409);
    expect($draft->submitted_at)->toBeNull();
});

it('flags conditional questions and keeps an editable draft separate from a submission', function () {
    $draft = ($this->start)();
    $path = $this->url.'/'.$draft->id;
    $data = $draft->details;
    $data['fields'] = [
        ['id' => 'demo_yes', 'type' => 'checkbox', 'label' => 'Demonstrate', 'required' => false],
        ['id' => 'demo_description', 'type' => 'text', 'condition' => 'demo_yes', 'label' => 'Description', 'required' => false],
    ];
    $data['answers'] = ['demo_yes' => '1', 'demo_description' => ''];
    $draft->update(['details' => $data]);
    $this->get($path)->assertOk()->assertSee('Missing · 1 answer')->assertSee('#q-demo_description', false);
    $this->postJson($path, ['action' => 'answers', 'version' => 1, 'answers' => ['demo_description' => 'Clay demo']])->assertOk()->assertJson(['version' => 2]);
    $this->get($path)->assertOk()->assertDontSee('Missing · 1 answer')->assertSee('Clay demo');
    expect($draft->fresh()->submitted_at)->toBeNull();
});

it('restores only this owner’s nearest open deadline and does not promote a stale draft to a booking', function () {
    $draft = ($this->start)(['deadline' => now()->addDays(3)->toDateString()]);
    $tracker = app(\App\Services\Marketplace\ApplicationTracker::class);
    expect($tracker->upcoming($this->shop, $this->owner->id)['name'])->toBe('Clay spring')
        ->and($tracker->upcoming($this->second, $this->owner->id))->toBeNull();
    $this->get(route('marketplace.public.maker.dashboard', $this->shop->id))->assertOk()
        ->assertSee('Review application')->assertSee('my-applications/'.$draft->id, false);
    $this->travel(5)->days();
    expect($tracker->upcoming($this->shop, $this->owner->id))->toBeNull();
});

it('returns private reports with exact local days only to approved owners', function () {
    $url = route('marketplace.public.maker.activity', $this->shop->id);
    $to = now(config('marketplace.timezone'));
    $this->getJson($url.'?from='.$to->copy()->subDays(6)->toDateString().'&to='.$to->toDateString())->assertOk()->assertJsonCount(14, 'days');
    $this->getJson($url.'?from=2001-01-01&to=2026-01-01')->assertStatus(422);
    $this->getJson($url.'?from=2026-01-10&to=2026-01-01')->assertStatus(422);
    $this->shop->update(['status' => 'pending']);
    $this->getJson($url.'?from=2026-01-01&to=2026-01-07')->assertForbidden();
    $this->shop->update(['status' => 'approved']);
    $this->withSession(['marketplace_identity' => $this->other->id])->getJson($url)->assertForbidden();
    $this->flushSession()->getJson($url)->assertForbidden();
});
