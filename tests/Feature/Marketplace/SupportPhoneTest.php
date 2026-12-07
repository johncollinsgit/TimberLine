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
