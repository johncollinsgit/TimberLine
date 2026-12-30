<?php

use App\Mail\MarketplaceMonthlyAdReport;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\LocalAd;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Store;
use App\Models\Tenant;
use App\Models\TenantPaymentAccount;
use App\Models\User;
use App\Services\Marketplace\MemberSession;
use App\Services\Marketplace\MonthlyAdPilot;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\Request as ProviderRequest;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function () {
    Carbon::setTestNow('2027-01-05 16:00:00 UTC');
    config([
        'app.url' => 'https://app.theeverbranch.test', 'marketplace.enabled' => true, 'marketplace.host' => 'marketsandmakers.test',
        'marketplace.checkout_provider' => 'everbranch', 'marketplace.stripe_platform' => [
            'enabled' => true, 'account_id' => 'acct_adtests', 'live' => false,
            'secret' => 'rk_test_adsandbox', 'webhook_secret' => 'whsec_adtests',
        ],
        'marketplace_monthly_ads.sandbox' => true, 'marketplace_monthly_ads.monthly_cents' => 2500,
    ]);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => ! str_starts_with((string) $route->getName(), 'marketplace.public.')) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->withoutVite();
    $tenant = Tenant::create(['name' => 'Markets and Makers', 'slug' => 'markets-and-makers']);
    Store::create(['tenant_id' => $tenant->id, 'host' => 'marketsandmakers.test', 'name' => 'Markets', 'verified_at' => now()]);
    TenantPaymentAccount::create(['tenant_id' => $tenant->id, 'provider' => 'stripe_connect', 'provider_account_id' => 'acct_adtests',
        'status' => 'ready', 'charges_enabled' => true, 'payouts_enabled' => true, 'details_submitted' => true,
        'metadata' => ['routing_mode' => 'direct']]);
    $this->owner = Identity::create(['email' => 'ceramics-ad-owner@example.test', 'active' => true]);
    $this->maker = Maker::create(['name' => 'Laurel Clay', 'slug' => 'laurel-clay', 'city' => 'Easley',
        'story' => 'Fictional stoneware studio', 'status' => 'approved']);
    $other = Maker::create(['name' => 'Creek Press', 'slug' => 'creek-press', 'city' => 'Easley',
        'story' => 'Fictional paper studio', 'status' => 'approved']);
    foreach ([$this->maker, $other] as $shop) {
        Membership::create(['maker_id' => $shop->id, 'identity_id' => $this->owner->id, 'role' => 'owner', 'active' => true]);
    }
    $this->other = $other;
    $this->listing = Listing::create(['maker_id' => $this->maker->id, 'slug' => 'laurel-clay-cup', 'title' => 'Hand-thrown cup',
        'description' => 'Speckled stoneware', 'category' => 'pottery', 'status' => 'approved', 'price_cents' => 2200, 'stock_quantity' => 12,
        'images' => ['/images/marketplace/studio.jpg']]);
    $request = DB::table('marketplace_ad_requests')->insertGetId(['maker_id' => $this->maker->id, 'placement' => 'maker_feed',
        'status' => 'reviewing', 'title' => 'Hand-thrown cup', 'brief' => 'Speckled stoneware made in Easley',
        'budget_cents' => 0, 'desired_start' => '2027-01-01', 'created_at' => now(), 'updated_at' => now()]);
    $this->source = LocalAd::create(['request_id' => $request, 'maker_id' => $this->maker->id, 'listing_id' => $this->listing->id,
        'revision' => (string) Str::uuid(), 'status' => 'approved', 'headline' => 'Hand-thrown cup', 'copy' => 'Speckled stoneware made in Easley',
        'photo_url' => $this->listing->images[0], 'reviewer_id' => User::factory()->create()->id, 'approved_by' => $this->owner->id,
        'approved_at' => now()->subWeek(), 'starts_on' => '2027-01-01', 'ends_on' => '2027-01-03']);
    $this->url = route('marketplace.public.maker.monthly-ads', $this->maker->id);
    $this->withSession(['marketplace_identity' => $this->owner->id]);
    $this->provider = new MonthlyAdSandboxFixture;
    Mail::fake();
    Http::preventStrayRequests();
    Http::fake(fn (ProviderRequest $request) => $this->provider->respond($request));
});

afterEach(fn () => Carbon::setTestNow());

function monthlyAdOperation(string $kind, int $subject): Operation
{
    return Operation::where('kind', $kind)->where('subject_id', $subject)->latest('id')->firstOrFail();
}

function beginMonthlyAd($test): Operation
{
    $test->post($test->url.'/preview', ['creative' => $test->source->request_id, 'budget' => '25.00', 'goal' => 40, 'metric' => 'clicks'])
        ->assertRedirect($test->url);
    $campaign = monthlyAdOperation(MonthlyAdPilot::CAMPAIGN, $test->maker->id);
    $preview = $test->get($test->url)->assertOk()->assertSee('Edit plan')->assertSee('40 clicks')->assertSee('Hand-thrown cup');
    if ($dir = getenv('MARKETPLACE_MONTHLY_AD_EVIDENCE')) {
        file_put_contents($dir.'/Monthly-ads-form-fixture.html', $preview->getContent());
    }
    $test->get($test->url.'?edit=1')->assertOk()->assertSee('Preview your ad');
    $test->post($test->url.'/checkout', ['quote' => str_repeat('0', 64), 'renewal' => 'yes'])->assertRedirect($test->url);
    expect($test->provider->starts)->toBe(0);
    $test->post($test->url.'/checkout', ['quote' => app(MonthlyAdPilot::class)->quoteVersion($campaign), 'renewal' => 'yes'])
        ->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_adPayment');
    $campaign->refresh();
    $test->get($test->url)->assertOk()->assertSee('Resume checkout');
    $test->post($test->url.'/checkout', ['quote' => app(MonthlyAdPilot::class)->quoteVersion($campaign), 'renewal' => 'yes'])
        ->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_adPayment');
    expect($test->provider->starts)->toBe(1);

    return $campaign;
}

function deliverMonthlyAdPayment($test): void
{
    $test->provider->session['status'] = 'complete';
    $test->provider->session['payment_status'] = 'paid';
    $event = ['id' => 'evt_MonthlyAdPayment', 'type' => 'checkout.session.completed', 'livemode' => false,
        'data' => ['object' => $test->provider->session]];
    $body = json_encode($event, JSON_THROW_ON_ERROR);
    $now = time();
    $signature = 't='.$now.',v1='.hash_hmac('sha256', $now.'.'.$body, 'whsec_adtests');
    $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => $signature];
    $test->call('POST', 'https://app.theeverbranch.test/webhooks/marketplace/stripe', [], [], [],
        ['CONTENT_TYPE' => 'application/json'], $body)->assertUnauthorized();
    for ($i = 0; $i < 2; $i++) {
        $test->call('POST', 'https://app.theeverbranch.test/webhooks/marketplace/stripe', [], [], [], $headers, $body)->assertOk();
    }
}

function payMonthlyAd($test): Operation
{
    $campaign = beginMonthlyAd($test);
    deliverMonthlyAdPayment($test);
    $period = monthlyAdOperation(MonthlyAdPilot::PERIOD, $campaign->id);
    expect($campaign->fresh()->status)->toBe('active')->and($period->status)->toBe('paid')
        ->and($period->result['paid_cents'])->toBe(2500)->and(LocalAd::count())->toBe(2);

    return $campaign->fresh();
}

it('keeps the ad pilot private behind sandbox configuration and checks the reviewed owner and budget', function () {
    $this->get(route('marketplace.public.advertising', ['maker' => $this->maker->id]))->assertSee('Monthly ads');
    config(['marketplace_monthly_ads.sandbox' => false]);
    $this->get($this->url)->assertNotFound();
    config(['marketplace_monthly_ads.sandbox' => true]);
    config(['marketplace.stripe_platform.live' => true]);
    $this->get($this->url)->assertNotFound();
    config(['marketplace.stripe_platform.live' => false]);
    $this->post($this->url.'/preview', ['creative' => $this->source->request_id, 'budget' => '24.00', 'goal' => 20, 'metric' => 'views'])
        ->assertUnprocessable();
    $this->post(route('marketplace.public.maker.monthly-ads.preview', $this->other), [
        'creative' => $this->source->request_id, 'budget' => '25.00', 'goal' => 20, 'metric' => 'views',
    ])->assertUnprocessable();
    expect(Operation::where('kind', MonthlyAdPilot::CAMPAIGN)->exists())->toBeFalse();
});

it('runs the scheduled month close once for a signed payment and emails a private branded report', function () {
    $campaign = payMonthlyAd($this);
    $period = monthlyAdOperation(MonthlyAdPilot::PERIOD, $campaign->id);
    $this->get($this->url)->assertOk()->assertSee('Next renewal Feb 5, 2027');
    DB::table('marketplace_local_ad_days')->insert(['request_id' => $period->result['ad_request_id'],
        'day' => '2027-01-15', 'views' => 160, 'clicks' => 24]);
    DB::table('marketplace_ad_reports')->insert(['request_id' => $period->result['ad_request_id'], 'report_date' => '2027-01-15',
        'attributed_sales_cents' => 4200, 'evidence' => 'Sandbox attribution fixture',
        'reviewer_id' => $this->source->reviewer_id, 'created_at' => now(), 'updated_at' => now()]);
    $job = collect(app(Schedule::class)->events())->sole(fn ($event) => $event->description === 'marketplace:monthly-ads');
    Carbon::setTestNow('2027-02-05 16:01:00 UTC');
    expect($job->isDue(app()))->toBeFalse();
    Carbon::setTestNow('2027-02-05 16:15:00 UTC');
    expect($job->isDue(app()))->toBeTrue()->and($job->withoutOverlapping)->toBeTrue();
    config(['marketplace_monthly_ads.sandbox' => false]);
    expect($job->filtersPass(app()))->toBeFalse();
    config(['marketplace_monthly_ads.sandbox' => true]);
    expect($job->filtersPass(app()))->toBeTrue();
    $job->run(app());
    $job->run(app());
    $paid = monthlyAdOperation(MonthlyAdPilot::PERIOD, $campaign->id);
    expect($paid->status)->toBe('paid')->and($paid->payload['starts'])->toBe('2027-02-05')
        ->and($paid->payload['through'])->toBe('2027-03-04')
        ->and($this->provider->captures)->toBe(1);
    Mail::assertSent(MarketplaceMonthlyAdReport::class, 1);
    $email = Mail::sent(MarketplaceMonthlyAdReport::class)->sole();
    expect($email->hasTo($this->owner->email))->toBeTrue()
        ->and($email->report)->toMatchArray(['target' => 40, 'actual' => 24, 'views' => 160, 'clicks' => 24,
            'ctr' => 15.0, 'charged' => 2500, 'credits' => 0, 'sales' => 4200]);
    $this->get($email->url)->assertOk()->assertSee('24 / 40')->assertSee('$42.00')->assertSee('$25.00');
    $this->get(str_replace('/maker/'.$this->maker->id.'/', '/maker/'.$this->other->id.'/', $email->url))->assertNotFound();
    $this->withSession(['marketplace_identity' => null])->get($email->url)
        ->assertRedirect(route('marketplace.public.account', ['role' => 'maker']))
        ->assertSessionHas(MemberSession::MONTHLY_AD_REPORT_RETURN.'.maker', $this->maker->id);
    $request = \Illuminate\Http\Request::create($email->url);
    $request->setLaravelSession(app('session.store'));
    $return = app(MemberSession::class)->signIn($request, $this->owner, 0, ['role' => 'maker', 'security' => false]);
    expect($return->getTargetUrl())->toBe($email->url);
    $other = Identity::create(['email' => 'ads-wrong-owner@example.test', 'active' => true]);
    $this->withSession(['marketplace_identity' => $other->id])->get($email->url)->assertForbidden();
    $html = view('emails.marketplace-monthly-ad-report', ['report' => $email->report, 'url' => $email->url])->render();
    expect($html)->toContain('Your monthly ad report', 'Open private report', 'Hand-thrown cup');
    if ($dir = getenv('MARKETPLACE_MONTHLY_AD_EVIDENCE')) {
        file_put_contents($dir.'/Monthly-ad-report-example.html', $html);
    }
});

it('closes a paid month without another charge if the owner pauses or the product is unavailable', function (string $reason) {
    $campaign = payMonthlyAd($this);
    if ($reason === 'pause') {
        $this->post($this->url.'/stop', ['action' => 'pause', 'campaign' => $campaign->uuid])->assertRedirect($this->url);
    } else {
        $this->listing->update(['stock_quantity' => 0]);
    }
    Carbon::setTestNow('2027-02-05 16:00:00 UTC');
    expect(app(MonthlyAdPilot::class)->tick())->toBe(['reports' => 1, 'renewals' => 0]);
    expect($campaign->fresh()->status)->toBe('paused')->and($this->provider->renewals)->toBe(0);
    $email = Mail::sent(MarketplaceMonthlyAdReport::class)->sole();
    expect($email->report['views'])->toBeNull()->and($email->report['sales'])->toBeNull();
})->with(['pause', 'stock']);

it('shows current performance and restores a paused ad without another charge, then cancels with a final report', function () {
    $campaign = payMonthlyAd($this);
    $period = monthlyAdOperation(MonthlyAdPilot::PERIOD, $campaign->id);
    $ad = LocalAd::findOrFail($period->result['ad_request_id']);
    DB::table('marketplace_local_ad_days')->insert(['request_id' => $ad->request_id, 'day' => '2027-01-05', 'views' => 20, 'clicks' => 5]);
    $running = $this->get($this->url)->assertOk()->assertSee('Results this month')->assertSee('5 / 40 clicks')->assertSee('25%');
    if ($dir = getenv('MARKETPLACE_MONTHLY_AD_EVIDENCE')) {
        file_put_contents($dir.'/Monthly-ads-active-fixture.html', $running->getContent());
    }
    $this->post($this->url.'/goal', ['campaign' => $campaign->uuid, 'metric' => 'views', 'goal' => 100, 'budget' => '50.00'])->assertRedirect();
    expect($campaign->fresh()->payload)->toMatchArray(['budget_cents' => 5000, 'metric' => 'views', 'goal' => 100, 'cents' => 2500]);
    $this->get($this->url)->assertOk()->assertSee('5 / 40 clicks')->assertSee('Goal 100 views');

    $this->post($this->url.'/stop', ['action' => 'cancel', 'campaign' => Str::uuid()->toString()])->assertConflict();
    $this->post($this->url.'/stop', ['action' => 'pause', 'campaign' => $campaign->uuid])->assertRedirect();
    expect($ad->fresh()->status)->toBe('withdrawn');
    $this->post($this->url.'/stop', ['action' => 'resume', 'campaign' => $campaign->uuid])->assertRedirect();
    expect($campaign->fresh()->status)->toBe('active')->and($ad->fresh()->status)->toBe('approved')
        ->and($this->provider->renewals)->toBe(0);

    $this->post($this->url.'/stop', ['action' => 'cancel', 'campaign' => $campaign->uuid])->assertRedirect();
    $this->get($this->url)->assertOk()->assertSee('Latest ad results')->assertSee('5 / 40 clicks');
    expect($campaign->fresh()->status)->toBe('canceled')->and($ad->fresh()->status)->toBe('withdrawn');
    Carbon::setTestNow('2027-01-06 16:00:00 UTC');
    expect(app(MonthlyAdPilot::class)->tick())->toBe(['reports' => 1, 'renewals' => 0]);
    expect(Mail::sent(MarketplaceMonthlyAdReport::class)->sole()->report['through'])->toBe('2027-01-05');
    Carbon::setTestNow('2027-02-05 16:00:00 UTC');
    expect(app(MonthlyAdPilot::class)->tick())->toBe(['reports' => 0, 'renewals' => 0]);
});

it('closes an unpaid checkout before allowing a new plan', function () {
    $campaign = beginMonthlyAd($this);
    $this->post($this->url.'/stop', ['action' => 'cancel', 'campaign' => $campaign->uuid])->assertRedirect();
    expect($campaign->fresh()->status)->toBe('canceled')->and($this->provider->session['status'])->toBe('expired')
        ->and(monthlyAdOperation(MonthlyAdPilot::PERIOD, $campaign->id)->status)->toBe('expired');
    $this->get($this->url)->assertOk()->assertSee('Plan your first month');
});

it('keeps reports available when an owner turns off report emails', function () {
    $campaign = payMonthlyAd($this);
    $this->post($this->url.'/report-email', ['campaign' => $campaign->uuid, 'report_email' => 'off'])->assertRedirect();
    $this->get($this->url)->assertSee('Turn on report emails');
    Carbon::setTestNow('2027-02-05 16:00:00 UTC');
    expect(app(MonthlyAdPilot::class)->tick())->toBe(['reports' => 0, 'renewals' => 1]);
    $this->get($this->url)->assertOk()->assertSee('View report')->assertSee('Turn on report emails');
    Mail::assertNothingSent();
});

it('requires separate live pilot, maker, tax and terms settings before enrollment', function () {
    app()->instance('env', 'production');
    config(['marketplace.stripe_platform.live' => true, 'mail.default' => 'smtp']);
    $this->get($this->url)->assertNotFound();
    config(['marketplace_monthly_ads.live_enrollment' => true, 'marketplace_monthly_ads.live_price' => 2500,
        'marketplace_monthly_ads.live_makers' => [$this->maker->id], 'marketplace_monthly_ads.live_terms' => 'pilot-2027-01']);
    $this->get($this->url)->assertNotFound();
    config(['marketplace_monthly_ads.live_tax_treatment' => 'reviewed-no-tax']);
    $this->get($this->url)->assertOk()->assertSee('$25.00 per month')->assertDontSee('Sandbox');
    $this->get(route('marketplace.public.maker.monthly-ads', $this->other))->assertNotFound();
    Http::assertNothingSent();
});

it('returns one sandbox payment when the product sells out before the first charge is confirmed', function () {
    $campaign = beginMonthlyAd($this);
    $this->listing->update(['stock_quantity' => 0]);
    deliverMonthlyAdPayment($this);
    $period = monthlyAdOperation(MonthlyAdPilot::PERIOD, $campaign->id);
    expect($campaign->fresh()->status)->toBe('review')->and($period->status)->toBe('refund_pending')
        ->and(LocalAd::count())->toBe(1);
    app(MonthlyAdPilot::class)->tick();
    app(MonthlyAdPilot::class)->tick();
    expect($campaign->fresh()->status)->toBe('refunded')->and($period->fresh()->status)->toBe('refunded')
        ->and($this->provider->refunds)->toBe(1);
    $this->get($this->url)->assertOk()->assertSee('Placement unavailable');
    Mail::assertNothingSent();
});

it('holds the next placement on a declined sandbox renewal', function () {
    $campaign = payMonthlyAd($this);
    $this->provider->decline = true;
    Carbon::setTestNow('2027-02-05 16:00:00 UTC');
    expect(app(MonthlyAdPilot::class)->tick())->toBe(['reports' => 1, 'renewals' => 0]);
    expect($campaign->fresh()->status)->toBe('payment_required')->and($this->provider->captures)->toBe(0)
        ->and(monthlyAdOperation(MonthlyAdPilot::PERIOD, $campaign->id)->status)->toBe('declined');
    $this->get($this->url)->assertOk()->assertSee('Payment needs attention');
});

final class MonthlyAdSandboxFixture
{
    public array $session = [];

    public array $intents = [];

    public int $starts = 0;

    public int $renewals = 0;

    public int $captures = 0;

    public int $refunds = 0;

    public bool $decline = false;

    public function respond(ProviderRequest $request)
    {
        $path = parse_url($request->url(), PHP_URL_PATH);
        if ($path === '/v1/account') {
            return Http::response(['id' => 'acct_adtests', 'country' => 'US']);
        }
        $body = $request->data();
        if ($request->method() === 'POST' && $path === '/v1/checkout/sessions') {
            $this->starts++;
            $this->intents['pi_AdInitial'] = $this->intent('pi_AdInitial', $body['metadata'], 'succeeded');

            return Http::response($this->session = ['id' => 'cs_test_adPayment', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_adPayment',
                'livemode' => false, 'mode' => 'payment', 'status' => 'open', 'payment_status' => 'unpaid', 'customer' => 'cus_Ads',
                'currency' => 'usd', 'amount_subtotal' => 2500, 'amount_total' => 2500, 'payment_intent' => 'pi_AdInitial',
                'metadata' => $body['metadata'], 'client_reference_id' => $body['client_reference_id']]);
        }
        if ($path === '/v1/checkout/sessions/cs_test_adPayment') {
            return Http::response($this->session);
        }
        if ($path === '/v1/checkout/sessions/cs_test_adPayment/expire') {
            $this->session['status'] = 'expired';

            return Http::response($this->session);
        }
        if ($request->method() === 'POST' && $path === '/v1/payment_intents') {
            $this->renewals++;

            return $this->decline ? Http::response(['error' => ['code' => 'card_declined']], 402)
                : Http::response($this->intents['pi_AdRenewal'] = $this->intent('pi_AdRenewal', $body['metadata'], 'requires_capture'));
        }
        if ($path === '/v1/payment_intents/pi_AdRenewal/capture') {
            $keys = $request->header('Idempotency-Key');
            expect($keys)->toHaveCount(1);
            expect($keys[0])->toStartWith('mm-ad-capture-');
            $this->captures++;
            $this->intents['pi_AdRenewal']['status'] = 'succeeded';

            return Http::response($this->intents['pi_AdRenewal']);
        }
        if ($path === '/v1/charges/ch_piAdInitial') {
            return Http::response($this->intents['pi_AdInitial']['latest_charge']);
        }
        if ($request->method() === 'POST' && $path === '/v1/refunds') {
            $this->refunds++;
            $this->intents['pi_AdInitial']['latest_charge']['amount_refunded'] = 2500;

            return Http::response(['id' => 're_Sandbox', 'charge' => $body['charge'], 'payment_intent' => 'pi_AdInitial',
                'currency' => 'usd', 'amount' => 2500, 'status' => 'succeeded']);
        }
        if (preg_match('~^/v1/payment_intents/([^/]+)$~D', $path, $parsed) && isset($this->intents[$parsed[1]])) {
            return Http::response($this->intents[$parsed[1]]);
        }

        throw new RuntimeException('Unexpected sandbox request '.$request->method().' '.$path);
    }

    private function intent(string $id, array $metadata, string $status): array
    {
        return ['id' => $id, 'livemode' => false, 'currency' => 'usd', 'amount' => 2500, 'amount_received' => 2500,
            'status' => $status, 'customer' => 'cus_Ads', 'payment_method' => 'pm_Ads', 'metadata' => $metadata,
            'latest_charge' => ['id' => 'ch_'.str_replace('_', '', $id), 'livemode' => false, 'currency' => 'usd',
                'amount_captured' => 2500, 'captured' => true, 'paid' => true, 'customer' => 'cus_Ads',
                'amount_refunded' => 0, 'payment_intent' => $id]];
    }
}
