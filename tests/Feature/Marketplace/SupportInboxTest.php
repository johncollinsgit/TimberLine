<?php

use App\Models\Marketplace\Store;
use App\Models\Marketplace\SupportMessage;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Marketplace\MarketSupportInbox;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function (): void {
    config(['marketplace.enabled' => true, 'marketplace.checkout_provider' => 'everbranch', 'marketplace.host' => 'marketsandmakers.test',
        'app.url' => 'https://app.theeverbranch.test']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $this->withoutVite();
    Http::preventStrayRequests();
    $this->merchant = Tenant::create(['name' => 'Markets and Makers', 'slug' => 'fixture-market-merchant']);
    $this->other = Tenant::create(['name' => 'Separate business', 'slug' => 'fixture-other-business']);
    Store::create(['tenant_id' => $this->merchant->id, 'name' => 'Markets and Makers', 'host' => 'marketsandmakers.test', 'verified_at' => now()]);
    $this->staff = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $this->staff->tenants()->attach($this->merchant->id, ['role' => 'admin', 'membership_active' => true]);
    $this->inbox = app(MarketSupportInbox::class);
    $this->url = 'https://app.theeverbranch.test/marketplace/operations/support';
    $this->phone = '+12025550151';
    $this->sms = 'SM'.str_repeat('a', 32);
    $this->media = 'ME'.str_repeat('b', 32);
    $this->recording = 'RE'.str_repeat('c', 32);
});

test('support provider retries retain the original encrypted message without creating customer or marketing records', function (): void {
    $this->inbox->receive($this->merchant->id, 'sms', $this->sms, $this->phone, 'Private repair enquiry', [$this->media]);
    $this->inbox->receive($this->merchant->id, 'sms', $this->sms, '+12025550152', 'Replacement should be ignored', []);
    $this->inbox->receive($this->other->id, 'sms', $this->sms, $this->phone, 'Separate business request', []);
    $this->inbox->receive($this->merchant->id, 'voicemail', $this->recording, 'Anonymous caller', '', [$this->recording]);
    $saved = SupportMessage::forTenantId($this->merchant->id)->where('kind', 'sms')->sole();
    $raw = DB::table('marketplace_support_messages')->find($saved->id);
    expect($saved->body)->toBe('Private repair enquiry')->and($saved->sender)->toBe($this->phone)->and($saved->media)->toBe([$this->media])
        ->and($raw->body)->not->toContain('Private repair enquiry')->and($raw->sender)->not->toContain($this->phone)->and($raw->media)->not->toContain($this->media);
    $this->assertDatabaseCount('marketplace_support_messages', 3);
    $this->assertDatabaseCount('marketing_profiles', 0);
    $this->assertDatabaseCount('messaging_conversation_messages', 0);
    $this->assertDatabaseCount('marketplace_identities', 0);
    expect(fn () => $this->inbox->receive($this->merchant->id, 'sms', $this->sms, $this->phone, '', ['https://files.example.test/recording']))
        ->toThrow(InvalidArgumentException::class);
    expect(fn () => $this->inbox->receive($this->merchant->id, 'sms', $this->sms, 'Anonymous caller', 'text'))->toThrow(InvalidArgumentException::class);
    expect(fn () => $this->inbox->receive($this->merchant->id, 'voicemail', $this->recording, $this->phone, '', ['RE'.str_repeat('d', 32)]))
        ->toThrow(InvalidArgumentException::class);
    expect($this->inbox->media($this->merchant->id, $saved->id, $this->media))->toBe(['kind' => 'sms', 'provider_id' => $this->sms, 'sid' => $this->media]);
    expect(fn () => $this->inbox->media($this->merchant->id, $saved->id, 'ME'.str_repeat('d', 32)))->toThrow(HttpException::class);
    expect(fn () => $this->inbox->media($this->other->id, $saved->id, $this->media))->toThrow(Illuminate\Database\Eloquent\ModelNotFoundException::class);
    Http::assertNothingSent();
});

test('only the dedicated merchant staff read support messages and mark the original receipt once', function (): void {
    $this->inbox->receive($this->merchant->id, 'sms', $this->sms, $this->phone, 'Need pickup help', [$this->media]);
    $this->inbox->receive($this->other->id, 'voicemail', $this->recording, '+12025550152', 'Other tenant private message', [$this->recording]);
    $mine = SupportMessage::forTenantId($this->merchant->id)->sole();
    $other = SupportMessage::forTenantId($this->other->id)->sole();
    $this->get($this->url)->assertRedirect();
    $outsider = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $outsider->tenants()->attach($this->other->id, ['role' => 'owner', 'membership_active' => true]);
    $this->actingAs($outsider)->get($this->url)->assertForbidden();
    $this->post($this->url.'/'.$mine->id.'/read')->assertForbidden();
    $this->actingAs($this->staff)->get($this->url.'?tenant_id='.$this->other->id)->assertOk()->assertSeeText('Need pickup help')
        ->assertDontSee('Other tenant private message')->assertDontSee($this->sms);
    $response = $this->get($this->url.'/'.$mine->id)->assertOk()->assertSeeText($this->phone)->assertSeeText('Open attachment 1');
    expect($response->headers->get('cache-control'))->toContain('no-store')->and($mine->fresh()->read_at)->toBeNull();
    $this->get($this->url.'/'.$other->id)->assertNotFound();
    $this->post($this->url.'/'.$other->id.'/read')->assertNotFound();
    $this->post($this->url.'/'.$mine->id.'/read')->assertRedirect($this->url.'/'.$mine->id);
    $saved = $mine->fresh();
    $this->travel(2)->minutes();
    $this->post($this->url.'/'.$mine->id.'/read')->assertRedirect();
    expect($mine->fresh()->read_at->equalTo($saved->read_at))->toBeTrue()->and($saved->read_by)->toBe($this->staff->id);
    $this->get($this->url.'?unread=1')->assertOk()->assertDontSee('Need pickup help');
    $this->get($this->url.'?kind=voicemail')->assertOk()->assertDontSee('Need pickup help');
    $this->get('https://marketsandmakers.test/marketplace/operations/support')->assertNotFound();
    Http::assertNothingSent();
});

test('paused staff SMS keeps encrypted inbound tickets and never sends a backlog', function (): void {
    \Illuminate\Support\Facades\Queue::fake();
    config(['marketplace.support_alert_service' => null, 'marketplace.support_alert_to' => $this->phone]);
    $this->inbox->receive($this->merchant->id, 'sms', $this->sms, $this->phone, 'Pickup question');
    $this->inbox->receive($this->merchant->id, 'sms', $this->sms, $this->phone, 'Duplicate');
    $this->inbox->receive($this->other->id, 'sms', $this->sms, $this->phone, 'Other ticket');
    $alert = \App\Models\Marketplace\Operation::where('kind', 'mm_support_alert')->sole();
    expect($alert->status)->toBe('paused');
    $this->actingAs($this->staff)->get($this->url)->assertOk()->assertSee('Staff texts are paused')->assertSee('Inbox only')->assertDontSee('Other ticket');
    config(['marketplace.support_alert_service' => 'MG'.str_repeat('a', 32)]);
    (new \App\Jobs\NotifyMarketplaceSupport($alert->id))->handle();
    \Illuminate\Support\Facades\Queue::assertNothingPushed();
    Http::assertNothingSent();
});

test('staff see a verified inbound alert failure and can only check receipts for their own inbox', function (): void {
    \Illuminate\Support\Facades\Queue::fake();
    $account = 'AC'.str_repeat('1', 32);
    $id = 'SM'.str_repeat('e', 32);
    $from = '+12025550111';
    $to = '+12025550112';
    config(['marketplace.support_twilio_account' => $account, 'marketplace.support_twilio_token' => 'test',
        'marketplace.support_alert_from' => $from, 'marketplace.support_alert_to' => $to,
        'marketplace.support_alert_service' => 'MG'.str_repeat('a', 32)]);
    $this->inbox->receive($this->merchant->id, 'voicemail', $this->recording, $this->phone, 'Private info', [$this->recording]);
    $this->inbox->receive($this->merchant->id, 'voicemail', $this->recording, $this->phone, 'Duplicate', [$this->recording]);
    $this->inbox->receive($this->other->id, 'sms', $this->sms, $this->phone, 'Other tenant');
    $alert = \App\Models\Marketplace\Operation::where('kind', 'mm_support_alert')->sole();
    $mine = $this->url.'/'.$alert->subject_id;
    $other = $this->url.'/'.SupportMessage::forTenantId($this->other->id)->sole()->id;
    Http::fake(['api.twilio.com/*' => Http::sequence()->push(['sid' => $id], 201)
        ->push(['sid' => $id, 'account_sid' => $account, 'from' => $from, 'to' => $to, 'status' => 'undelivered', 'error_code' => 30034])]);
    (new \App\Jobs\NotifyMarketplaceSupport($alert->id))->handle();
    expect($alert->fresh()->status)->toBe('accepted');
    $this->actingAs($this->staff)->get($mine)->assertOk()->assertSee('Awaiting delivery receipt')->assertSee('Check delivery receipt')->assertDontSee($to);
    $this->post($other.'/receipt')->assertNotFound();
    $this->travel(5)->minutes();
    app(\App\Services\Marketplace\MarketplaceSupportSms::class)->reconcile();
    $this->get($mine)->assertOk()->assertSee('Text not delivered')->assertSee('Sender registration required')->assertDontSee('Check delivery receipt');
    $this->post($mine.'/receipt')->assertRedirect($mine);
    Http::assertSentCount(2);
    Http::assertSent(fn ($r) => $r->method() === 'POST' && $r['To'] === $to && ! str_contains($r['Body'], 'Private info'));
    Http::assertSent(fn ($r) => $r->method() === 'GET');
    app(\App\Services\Marketplace\MakerPlus::class)->incoming($to, 'STOP', 'STOP');
    expect(app(\App\Services\Marketplace\MarketplaceSupportSms::class)->sender())->toBeNull();
});
