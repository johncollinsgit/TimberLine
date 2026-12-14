<?php

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\User;
use App\Services\Marketplace\PilotChecklist;
use App\Services\Marketplace\PilotReviews;
use App\Services\Marketplace\VendorNotices;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function () {
    expect(app()->environment('testing'))->toBeTrue();
    Http::preventStrayRequests();
    $this->withoutVite();
    $this->travelTo(CarbonImmutable::parse('2026-12-14 22:00:00 America/New_York'));
    $this->operator = User::factory()->create(['name' => 'Pilot Reviewer', 'is_active' => true, 'email_verified_at' => now()]);
    $this->url = 'https://app.theeverbranch.test/marketplace/operations/hq/pilot-checks';
    config(['app.url' => 'https://app.theeverbranch.test', 'marketplace.enabled' => true, 'marketplace.operator_user_ids' => [$this->operator->id],
        'marketplace.checkout_provider' => 'shopify', 'marketplace.host' => 'marketsandmakers.test']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($r) => str_starts_with((string) $r->getName(), 'marketplace.public.') ? 0 : 1) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->day = '2026-12-14';
    $this->form = ['result' => 'pass', 'previous' => 0, 'reference' => 'LAB-401', 'note' => 'Redacted fixture reviewed',
        'verified' => 1, 'performed' => $this->day, 'day' => $this->day, 'backup' => 'Pilot Backup'];
});

it('restricts the daily review and its history to current operators on the app host', function () {
    $this->actingAs(User::factory()->create())->get($this->url)->assertForbidden();
    $this->post($this->url.'/growth/qr/3', $this->form)->assertForbidden();
    $this->actingAs($this->operator)->get('https://marketsandmakers.test/marketplace/operations/hq/pilot-checks')->assertNotFound();
    $this->get(dirname($this->url))->assertOk()->assertSee($this->url);
    $page = $this->get($this->url)->assertOk()->assertSee('0 of 24')->assertSee('Import failures')->assertSee('Safe recovery')
        ->assertHeader('Referrer-Policy', 'no-referrer');
    expect($page->headers->get('Cache-Control'))->toContain('no-store', 'private');
    foreach (['money', 'growth', 'service'] as $area) {
        $this->get($this->url.'?area='.$area)->assertOk()->assertViewHas('choices', fn ($choices) => count($choices) === 8);
    }
    $this->post($this->url.'/money/qr/3', $this->form)->assertNotFound();
    $this->post($this->url.'/growth/qr/5', $this->form)->assertNotFound();
    expect(Operation::where('kind', 'mm_pilot_review_qr')->count())->toBe(0);
});

it('keeps separate immutable receipts for test and live stages without changing financial or checkout records', function () {
    $this->actingAs($this->operator);
    $endpoint = $this->url.'/money/shopify/';
    $this->post($endpoint.'2', [...$this->form, 'actor_user_id' => 999, 'stage' => 5])->assertRedirect()->assertSessionHasNoErrors();
    $this->post($endpoint.'2', $this->form)->assertConflict();
    $entry = Operation::sole();
    expect($entry->actor_user_id)->toBe($this->operator->id)->and($entry->subject_id)->toBe(2)
        ->and($entry->getRawOriginal('payload'))->not->toContain('LAB-401')
        ->and($entry->payload['reviewer'])->toBe('Pilot Reviewer')
        ->and(Audit::where('action', 'market.pilot_review')->sole()->details)->toBe(['check' => 'shopify', 'stage' => 2, 'result' => 'pass']);
    $this->get($this->url.'?area=money&check=shopify')->assertOk()->assertViewHas('stage', 5)->assertSee('0 of 24');
    $this->post($endpoint.'5', [...$this->form, 'reference' => 'OPS-21'])->assertSessionHasNoErrors()->assertRedirect();
    $this->get($this->url.'?area=money&check=shopify&stage=5')->assertSee('1 of 24')->assertSee('OPS-21')->assertDontSee('LAB-401');
    expect(DB::table('marketplace_orders')->count())->toBe(0)->and(DB::table('marketplace_settings')->count())->toBe(0);
    Http::assertNothingSent();
});

it('retains blockers across days until the operator explicitly documents recovery', function () {
    $this->actingAs($this->operator);
    $endpoint = $this->url.'/growth/qr/3';
    $hold = [...$this->form, 'result' => 'rollback', 'follow_up' => $this->day, 'note' => 'Organizer access needs review'];
    $this->post($endpoint, $hold)->assertRedirect()->assertSessionHasNoErrors();
    $entry = Operation::sole();
    $this->travel(1)->day();
    $this->get($this->url)->assertSee('1 open blocker')->assertSee('Overdue')->assertSee('Pilot Backup');
    $this->post($endpoint, [...$this->form, 'previous' => $entry->id])->assertConflict();
    $clear = [...$this->form, 'performed' => '2026-12-15', 'day' => '2026-12-15', 'previous' => $entry->id, 'reference' => 'QA-185'];
    $this->post($endpoint, $clear)->assertConflict();
    $this->post($endpoint, [...$clear, 'resolved' => 1])->assertRedirect()->assertSessionHasNoErrors();
    $this->get($this->url.'?area=growth&check=qr')->assertSee('1 of 24')->assertDontSee('1 open blocker')
        ->assertSee('Recovery confirmed')->assertSee('QA-185')->assertSee('LAB-401');
    expect($entry->refresh()->status)->toBe('rollback')->and(Operation::count())->toBe(2);
});

it('reopens the daily queue at Eastern midnight or after new exceptions, without retrying jobs', function () {
    $this->actingAs($this->operator);
    $endpoint = $this->url.'/daily/reminders/6';
    $this->post($endpoint, [...$this->form, 'count' => 0])->assertRedirect()->assertSessionHasNoErrors();
    $review = Operation::sole();
    $report = app(PilotReviews::class);
    expect($report->overview()['progress']['daily'])->toBe(1);
    $mail = Operation::create(['uuid' => (string) Str::uuid(), 'kind' => VendorNotices::MAIL, 'subject_id' => 12,
        'status' => 'unverified', 'payload' => ['private' => 'Never expose this message']]);
    expect($report->overview()['progress']['daily'])->toBe(0);
    $this->get($this->url.'?check=reminders')->assertOk()->assertDontSee('Never expose this message');
    $payload = [...$this->form, 'previous' => $review->id];
    $this->post($endpoint, [...$payload, 'count' => 0])->assertConflict();
    $this->post($endpoint, [...$payload, 'count' => 1])->assertRedirect()->assertSessionHasNoErrors();
    expect($report->overview()['progress']['daily'])->toBe(1);
    $this->travel(3)->hours();
    expect($report->overview()['progress']['daily'])->toBe(0)->and($mail->refresh()->status)->toBe('unverified');
    Http::assertNothingSent();
});

it('shows unresolved shop previews once per maker and clears an error only after staging succeeds', function () {
    $maker = Maker::create(['name' => 'Ash Studio', 'slug' => 'ash-studio', 'status' => 'pending', 'city' => 'Easley', 'story' => 'Small batches']);
    $makerOwner = Identity::create(['email' => 'maker@example.test', 'active' => true]);
    Membership::create(['maker_id' => $maker->id, 'identity_id' => $makerOwner->id, 'role' => 'owner', 'active' => true]);
    $this->withSession(['marketplace_identity' => $makerOwner->id]);
    $url = 'https://marketsandmakers.test/maker/'.$maker->id.'/bring/preview';
    $source = fn ($csv) => ['source' => 'csv', 'permission' => 1, 'file' => UploadedFile::fake()->createWithContent('shop.csv', $csv)];
    foreach ([1, 2] as $attempt) {
        $this->post($url, $source("Order ID,Title,Price\n419,Private shipment,25"))->assertSessionHasErrors('file');
    }
    $reviews = app(PilotReviews::class);
    $failure = $reviews->failedImports()->sole();
    expect($failure->subject_id)->toBe($maker->id)->and($failure->details)->toBe(['source' => 'csv', 'category' => 'catalog']);
    $this->actingAs($this->operator)->get($this->url.'?check=imports')->assertOk()
        ->assertSee('Oldest failed shop previews')->assertDontSee('Private shipment');
    $this->post($url, $source("Handle,Title,Option1 Value,Variant Price,Variant SKU\nbowl,Ash bowl,Blue,12.50,AB"))
        ->assertSessionHasNoErrors()->assertRedirect();
    expect($reviews->failedImports()->count())->toBe(0);
    Http::assertNothingSent();
});

it('requires evidence, a reviewer confirmation and safe references for all configured environments', function () {
    $this->actingAs($this->operator);
    $endpoint = $this->url.'/daily/imports/6';
    $this->postJson($endpoint, [...$this->form, 'reference' => 'https://secret.test/?token=private', 'note' => 'buyer@example.test',
        'performed' => '2026-12-15', 'verified' => 0, 'backup' => null])->assertUnprocessable()
        ->assertJsonValidationErrors(['reference', 'note', 'performed', 'verified', 'backup']);
    $this->post($endpoint, [...$this->form, 'result' => 'hold'])->assertSessionHasErrors('follow_up');
    $this->post($endpoint, [...$this->form, 'reference' => 'person@example.test'])->assertSessionHasErrors('reference')->assertSessionMissing('_old_input.reference');
    expect(Operation::count())->toBe(0);
    foreach (PilotChecklist::CHECKS as $checks) {
        foreach ($checks as [$label, $environments]) {
            expect($label)->not->toBeEmpty()->and(array_diff($environments, array_keys(PilotChecklist::ENVIRONMENTS)))->toBe([]);
        }
    }
});
