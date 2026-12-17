<?php

use App\Jobs\NotifyMarketplaceSupport;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Store;
use App\Models\Marketplace\SupportMessage;
use App\Models\Tenant;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

test('a signed in member creates one private ticket and one operator notification across resubmissions', function () {
    $this->withoutVite();
    Queue::fake();
    Http::preventStrayRequests();
    config(['marketplace.host' => 'support.market.test', 'marketplace.enabled' => true, 'marketplace.checkout_provider' => 'everbranch',
        'marketplace.support_alert_to' => '+12025550101', 'marketplace.support_phone' => '+12025550102', 'marketplace.support_alert_service' => 'MG'.str_repeat('b', 32),
        'marketing.twilio.account_sid' => 'ACfixture', 'marketing.twilio.auth_token' => 'fixture']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new \Illuminate\Routing\RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => str_starts_with((string) $route->getName(), 'marketplace.public.') ? 0 : 1) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $tenant = Tenant::create(['name' => 'Support', 'slug' => 'support-qa']);
    Store::create(['tenant_id' => $tenant->id, 'host' => 'support.market.test', 'name' => 'Markets', 'verified_at' => now()]);
    $member = Identity::create(['email' => 'member@example.test', 'active' => true]);
    $url = 'https://support.market.test/help';
    $data = ['request_id' => (string) Str::uuid(), 'topic' => 'Pickup', 'message' => 'A private pickup question'];
    $this->get($url)->assertOk()
        ->assertSee('(202) 555-0102')
        ->assertSee('href="sms:+12025550102"', false)
        ->assertSee('href="tel:+12025550102"', false)
        ->assertSee('Leave voicemail')
        ->assertSee('Include your email')
        ->assertSee('can’t reply by text')
        ->assertDontSee('Send support request')
        ->assertDontSee('+12025550101');
    config(['marketplace.support_phone' => null]);
    $this->get($url)->assertOk()->assertDontSee('href="sms:', false)->assertDontSee('href="tel:', false)
        ->assertDontSee('+12025550101');
    config(['marketplace.support_phone' => '+12025550102']);
    $this->post($url, $data)->assertForbidden();
    $this->withSession(['marketplace_identity' => $member->id])->get($url)->assertOk()
        ->assertSeeInOrder(['Send support request', '(202) 555-0102', 'Text us', 'Leave voicemail'])
        ->assertSee('href="https://support.market.test/account/orders"', false)
        ->assertSee($member->email)
        ->assertDontSee('+12025550101');
    Queue::assertNothingPushed();
    Http::assertNothingSent();
    $this->post($url, $data)->assertRedirect();
    $this->post($url, $data)->assertRedirect();
    $ticket = SupportMessage::sole();
    expect($ticket->sender)->toBe($member->email)->and($ticket->kind)->toBe('web');
    $notice = Operation::where('kind', 'mm_support_alert')->sole();
    Http::fake(['api.twilio.com/*' => Http::response(['sid' => 'SM'.str_repeat('e', 32)], 201)]);
    $job = new NotifyMarketplaceSupport($notice->id);
    $job->handle();
    $job->handle();
    Http::assertSentCount(1);
    Http::assertSent(fn ($r) => $r['MessagingServiceSid'] === 'MG'.str_repeat('b', 32) && $r['To'] === '+12025550101' && str_contains($r['Body'], 'MM-'.$ticket->id)
        && ! str_contains($r['Body'], $data['message']) && ! str_contains($r['Body'], $member->email));
    expect($notice->fresh()->status)->toBe('accepted');
});

test('the dedicated Evergrove sender checks an encrypted carrier receipt without dispatching another text', function () {
    $sid = 'AC'.str_repeat('1', 32);
    $message = 'SM'.str_repeat('2', 32);
    config(['marketplace.support_twilio_account' => $sid, 'marketplace.support_twilio_token' => 'test-token',
        'marketplace.support_alert_to' => '+12025550101', 'marketplace.support_alert_from' => '+12025550102']);
    $notice = Operation::create(['uuid' => (string) Str::uuid(), 'subject_id' => 1, 'kind' => 'mm_support_alert', 'status' => 'accepted', 'payload' => [],
        'result' => ['provider_id' => $message]]);
    Http::fake(['api.twilio.com/*' => Http::response(['account_sid' => $sid, 'sid' => $message, 'from' => '+12025550102', 'to' => '+12025550101',
        'status' => 'undelivered', 'error_code' => 30034])]);
    $support = app(\App\Services\Marketplace\MarketplaceSupportSms::class);
    $support->refreshReceipt($notice);
    expect($notice->fresh()->result['error_code'])->toBe(30034)->and($notice->fresh()->status)->toBe('undelivered');
    (new NotifyMarketplaceSupport($notice->id))->handle();
    Http::assertSentCount(1);
    Http::assertSent(fn ($r) => $r->method() === 'GET' && str_contains($r->url(), $sid));
    config(['marketplace.support_twilio_token' => null, 'marketing.twilio.auth_token' => 'unrelated-token']);
    expect($support->connection())->toBeNull();
});
