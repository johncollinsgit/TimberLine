<?php

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Operation;
use App\Models\User;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\OpeningAnnouncement;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->travelTo(now()->parse('2026-12-23 15:00:00 UTC'));
    Http::preventStrayRequests();
    Mail::fake();
    $this->withoutVite();
    config(['marketplace.enabled' => true, 'marketplace.checkout_provider' => 'shopify',
        'marketplace.host' => 'marketsandmakers.test', 'app.url' => 'https://app.theeverbranch.test',
        'marketplace.profile' => 'markets', 'marketplace.operator_user_ids' => [], 'marketplace.basket_design_preview' => true]);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => ! str_starts_with((string) $route->getName(), 'marketplace.public.')) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->site = 'https://marketsandmakers.test';
    $this->admin = 'https://app.theeverbranch.test/marketplace/operations/launch';
});

it('keeps the welcome dialog on guest discovery screens and off signups, bags and signed-in pages', function () {
    $this->get($this->site.'/')->assertOk()->assertSeeInOrder(['class="site-header"', 'data-opening-trigger', 'aria-controls="mm-opening"'], false)
        ->assertDontSee('data-welcome')
        ->assertSeeInOrder(['Market opens to shoppers in late January 2027', 'Notify me', 'Market opens to shoppers in late January 2027', 'Email me when the market opens'])
        ->assertSee('/join/maker')->assertSee('/join/organizer');
    $this->get($this->site.'/markets')->assertOk()->assertSeeInOrder(['</main>', 'data-opening-trigger'], false);
    $this->get($this->site.'/makers')->assertOk()->assertSee('data-opening-trigger')->assertDontSee('data-welcome');
    $this->get($this->site.'/early-access')->assertOk()->assertSee('data-opening-form')->assertDontSee('data-opening-trigger')
        ->assertSeeText('Market opens to shoppers in late January 2027')->assertSeeText('Email me when the market opens');
    foreach (['/join/maker', '/join/organizer', '/cart'] as $path) {
        $this->get($this->site.$path)->assertOk()->assertDontSee('data-opening-trigger');
    }
    $member = Identity::create(['email' => 'prior@example.test', 'active' => true]);
    $this->withSession(['marketplace_identity' => $member->id])->get($this->site.'/')->assertOk()->assertDontSee('data-opening-trigger');
    $this->postJson($this->site.'/early-access', ['email' => 'other@example.test'])->assertForbidden();
});

it('keeps signed-in operators out of the public early access form', function () {
    $this->actingAs(User::factory()->create());
    $this->get($this->site.'/')->assertOk()->assertDontSee('data-opening-trigger');
    $this->get($this->site.'/early-access')->assertRedirect();
    $this->postJson($this->site.'/early-access', ['email' => 'operator@example.test'])->assertForbidden();
});

it('captures one encrypted request per email and never enrolls or messages shoppers', function () {
    $url = $this->site.'/early-access';
    $this->postJson($url, ['email' => 'nope'])->assertUnprocessable();
    $first = $this->postJson($url, ['email' => ' Shopper@example.test '])->assertOk()
        ->assertJsonPath('message', 'You’re on the list. We’ll email you when the market opens.');
    $this->postJson($url, ['email' => 'shopper@example.test'])->assertExactJson($first->json());
    $entry = Operation::where('kind', 'mm_opening_email')->sole();
    expect($entry->payload['email'])->toBe('shopper@example.test')
        ->and($entry->getRawOriginal('payload'))->not->toContain('shopper')
        ->and(Identity::where('email', 'shopper@example.test')->exists())->toBeFalse()
        ->and(app(OpeningAnnouncement::class)->status()['signups'])->toBe(1);
    Mail::assertNothingOutgoing();
});

it('requires an operator on the app host and keeps the public switch independent of checkout', function () {
    $settings = app(MarketplaceAccess::class)->settings();
    $settings->update(['checkout_enabled' => true, 'readiness' => ['launch_version' => 7]]);
    $user = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $target = $this->admin.'/announcement';
    $change = ['mode' => 'live', 'opening_revision' => 0];
    $this->actingAs($user)->post($target, $change)->assertForbidden();
    config(['marketplace.operator_user_ids' => [$user->id]]);
    $this->post($this->site.'/marketplace/operations/launch/announcement', $change)->assertNotFound();
    $this->get($this->admin)->assertOk()->assertSee('Go live');
    $this->post($target, $change)->assertRedirect();
    $this->post($target, $change)->assertRedirect();
    $this->get($this->admin)->assertOk()->assertSee('Restore early access');
    expect(Audit::where('action', 'opening.live')->sole()->actor_user_id)->toBe($user->id);
    $this->post($target, ['mode' => 'early', 'opening_revision' => 0])->assertSessionHasErrors('announcement');
    $this->post($target, ['mode' => 'early', 'opening_revision' => 1])->assertRedirect();
    expect($settings->fresh()->checkout_enabled)->toBeTrue()
        ->and($settings->fresh()->readiness)->toBe(['launch_version' => 7])
        ->and(app(OpeningAnnouncement::class)->visible())->toBeTrue();
    Mail::assertNothingOutgoing();
});

it('lets a release agent hide and restore the announcement without losing signups or accepting stale forms', function () {
    $this->postJson($this->site.'/early-access', ['email' => 'casey@example.test'])->assertOk();
    $this->artisan('marketplace:announcement status')->assertSuccessful();
    $this->artisan('marketplace:announcement live')->assertExitCode(2);
    $this->artisan('marketplace:announcement live --revision=0')->assertSuccessful();
    $this->get($this->site.'/')->assertOk()->assertDontSee('data-opening-trigger');
    $this->get($this->site.'/early-access')->assertRedirect();
    $this->postJson($this->site.'/early-access', ['email' => 'late@example.test'])->assertGone();
    $this->artisan('marketplace:announcement early --revision=0')->assertFailed();
    $this->artisan('marketplace:announcement early --revision=1')->assertSuccessful();
    $this->get($this->site.'/')->assertOk()->assertSee('data-opening-trigger');
    expect(app(OpeningAnnouncement::class)->status()['signups'])->toBe(1);
    $this->travelTo(now()->parse('2027-02-01 05:00:00 UTC'));
    $this->get($this->site.'/')->assertOk()->assertDontSee('data-opening-trigger');
    $this->postJson($this->site.'/early-access', ['email' => 'later@example.test'])->assertGone();
    expect(app(OpeningAnnouncement::class)->status()['mode'])->toBe('early');
});
