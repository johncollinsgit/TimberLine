<?php

use App\Models\Marketplace\Store;
use App\Models\Marketplace\SupportMessage;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->account = 'AC'.str_repeat('a', 32);
    $this->number = '+18645550120';
    $this->secret = 'test-only-phone-signature';
    config(['app.url' => 'https://app.theeverbranch.test', 'marketplace.enabled' => true, 'marketplace.host' => 'marketsandmakers.test',
        'marketplace.checkout_provider' => 'everbranch', 'marketplace.support_phone' => $this->number,
        'marketing.twilio.account_sid' => $this->account, 'marketing.twilio.auth_token' => $this->secret]);
    $this->tenant = Tenant::create(['name' => 'Marketplace team', 'slug' => 'marketplace-team']);
    Store::create(['tenant_id' => $this->tenant->id, 'name' => 'Marketplace team', 'host' => 'marketsandmakers.test', 'verified_at' => now()]);
    $this->staff = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $this->staff->tenants()->attach($this->tenant->id, ['role' => 'owner', 'membership_active' => true]);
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
    Http::preventStrayRequests();
    $this->withoutVite();
    $this->hook = function ($url, $form, $valid = true) {
        $content = http_build_query($form);
        ksort($form);
        $signed = $url;
        foreach ($form as $k => $v) {
            $signed .= $k.$v;
        }
        $signature = base64_encode(hash_hmac('sha1', $signed, $this->secret, true));

        return $this->call('POST', $url, $form, [], [], ['CONTENT_TYPE' => 'application/x-www-form-urlencoded', 'HTTP_X_TWILIO_SIGNATURE' => $valid ? $signature : 'invalid'], $content);
    };
});

test('the dedicated number accepts a provider-signed text once and binds attachments to the owning staff inbox', function () {
    $url = 'https://marketsandmakers.test/phone/texts';
    $message = 'MM'.str_repeat('1', 32);
    $attachment = 'ME'.str_repeat('2', 32);
    $base = 'https://api.twilio.com/2010-04-01/Accounts/'.$this->account.'/Messages/'.$message.'/Media/';
    $form = ['AccountSid' => $this->account, 'MessageSid' => $message, 'Body' => '  Can I pick this up?  ', 'From' => '+18645550188',
        'To' => $this->number, 'NumMedia' => '1', 'MediaUrl0' => $base.$attachment, 'EmptyField' => ''];
    ($this->hook)($url, $form, false)->assertForbidden();
    ($this->hook)($url, array_replace($form, ['To' => '+18645550199']))->assertForbidden();
    ($this->hook)($url, array_replace($form, ['MediaUrl0' => 'https://example.test/image']))->assertUnprocessable();
    ($this->hook)($url, $form)->assertOk();
    ($this->hook)($url, $form)->assertOk();
    $item = SupportMessage::sole();
    expect($item->body)->toBe('  Can I pick this up?  ')->and($item->media)->toBe([$attachment])->and($item->tenant_id)->toBe($this->tenant->id);
    $media = 'https://app.theeverbranch.test/marketplace/operations/support/'.$item->id.'/media/'.$attachment;
    $this->actingAs(User::factory()->create())->get($media)->assertForbidden();
    $source = $base.$attachment;
    Http::fake([$source => Http::response('sample photo', 200, ['Content-Type' => 'image/jpeg'])]);
    $this->actingAs($this->staff)->get($media)->assertOk()->assertSee('sample photo')->assertHeader('Content-Type', 'image/jpeg');
    $this->get(str_replace($attachment, 'ME'.str_repeat('3', 32), $media))->assertNotFound();
    Http::assertSentCount(1);
});

test('voicemail announces recording and only the completed recording for that call enters the team inbox', function () {
    $url = 'https://marketsandmakers.test/phone/voicemail';
    $form = ['AccountSid' => $this->account, 'CallSid' => 'CA'.str_repeat('3', 32), 'To' => $this->number, 'Direction' => 'inbound', 'From' => 'anonymous'];
    $voice = ($this->hook)($url, $form)->assertOk()->assertSee('recorded voicemail');
    $xml = simplexml_load_string($voice->getContent());
    expect((string) $xml->Record['playBeep'])->toBe('true');
    $callback = (string) $xml->Record['recordingStatusCallback'];
    $recording = ['CallSid' => $form['CallSid'], 'AccountSid' => $this->account, 'RecordingSid' => 'RE'.str_repeat('4', 32), 'RecordingDuration' => '19', 'RecordingStatus' => 'completed'];
    ($this->hook)($callback, array_replace($recording, ['CallSid' => 'CA'.str_repeat('5', 32)]))->assertForbidden();
    ($this->hook)($callback, $recording)->assertNoContent();
    ($this->hook)($callback, $recording)->assertNoContent();
    $item = SupportMessage::sole();
    expect($item->sender)->toBe('Anonymous caller')->and($item->body)->toContain('19 seconds')->and($item->media)->toBe([$recording['RecordingSid']]);
    ($this->hook)((string) $xml->Record['action'], $form)->assertOk()->assertSee('Goodbye');
});

test('moving the number can isolate marketplace credentials and process HELP without new subscriptions', function () {
    $url = 'https://marketsandmakers.test/phone/texts';
    $form = ['AccountSid' => $this->account, 'MessageSid' => 'SM'.str_repeat('4', 32), 'From' => '+18645550131', 'To' => $this->number, 'Body' => 'HELP'];
    $transport = app(\App\Services\Marketplace\MarketplaceAlertTransport::class);
    config(['marketplace_alerts.account' => 'AC'.str_repeat('b', 32), 'marketplace_alerts.token' => null,
        'marketplace_alerts.sms_enabled' => true, 'marketplace_alerts.messaging_service' => 'MG'.str_repeat('3', 32)]);
    expect($transport->smsReady())->toBeFalse();
    ($this->hook)($url, $form)->assertForbidden();
    $form['AccountSid'] = config('marketplace_alerts.account');
    $this->secret = 'isolated-number';
    config(['marketplace_alerts.token' => $this->secret]);
    expect($transport->smsReady())->toBeTrue();
    ($this->hook)($url, $form)->assertOk()->assertSee('https://marketsandmakers.test/help');
    ($this->hook)($url, $form + ['OptOutType' => 'HELP'])->assertOk()->assertDontSee('<Message>', false);
    ($this->hook)($url, array_replace($form, ['Body' => 'START']))->assertOk();
    $this->assertDatabaseCount('marketplace_alert_phones', 0);
    $this->assertDatabaseCount('marketplace_support_messages', 0);
    Http::assertNothingSent();
});

test('a signed receipt for another message cannot mark a member text delivered', function () {
    $id = \App\Models\Marketplace\Identity::create(['email' => 'receiver@example.test', 'active' => true])->id;
    $ref = (string) \Illuminate\Support\Str::uuid();
    $sid = 'SM'.str_repeat('7', 32);
    $url = 'https://marketsandmakers.test/phone/event-alerts/'.$ref;
    $form = ['AccountSid' => $this->account, 'From' => $this->number, 'MessageSid' => $sid, 'MessageStatus' => 'delivered'];
    $delivery = \Illuminate\Support\Facades\DB::table('marketplace_alert_deliveries');
    $delivery->insert(['identity_id' => $id, 'delivery_key' => 'event-test', 'delivery_ref' => $ref, 'channel' => 'sms',
        'state' => 'accepted', 'maker_ids' => '[]', 'provider_id' => $sid, 'created_at' => now(), 'updated_at' => now()]);
    ($this->hook)($url, $form, false)->assertForbidden();
    ($this->hook)($url, array_replace($form, ['From' => '+18645550131']))->assertForbidden();
    ($this->hook)($url, array_replace($form, ['MessageSid' => 'SM'.str_repeat('d', 32)]))->assertOk();
    expect($delivery->value('state'))->toBe('accepted');
    ($this->hook)($url, $form)->assertOk();
    ($this->hook)($url, array_replace($form, ['MessageStatus' => 'failed']))->assertOk();
    expect($delivery->value('state'))->toBe('delivered');
    Http::assertNothingSent();
});

test('a reminder receipt requires a signed callback for the same sending number and provider message', function (): void {
    $member = \App\Models\Marketplace\Identity::create(['active' => true, 'email' => 'rsvp@example.test']);
    $delivery = \Illuminate\Support\Facades\DB::table('marketplace_alert_deliveries');
    $ref = (string) \Illuminate\Support\Str::uuid();
    $sid = 'SM'.str_repeat('d', 32);
    $delivery->insert(['delivery_ref' => $ref, 'delivery_key' => 'event-7-2027-02-01', 'channel' => 'sms',
        'provider_id' => $sid, 'identity_id' => $member->id, 'maker_ids' => '[]', 'state' => 'accepted']);
    $url = 'https://marketsandmakers.test/phone/event-alerts/'.$ref;
    $form = ['AccountSid' => $this->account, 'MessageSid' => $sid, 'MessageStatus' => 'delivered', 'From' => $this->number];
    ($this->hook)($url, $form, false)->assertForbidden();
    ($this->hook)($url, ['From' => '+12025550122'] + $form)->assertForbidden();
    ($this->hook)($url, ['MessageSid' => 'SM'.str_repeat('b', 32)] + $form)->assertOk();
    expect($delivery->value('state'))->toBe('accepted');
    ($this->hook)($url, $form)->assertOk();
    ($this->hook)($url, $form)->assertOk();
    expect($delivery->sole()->state)->toBe('delivered');
});
