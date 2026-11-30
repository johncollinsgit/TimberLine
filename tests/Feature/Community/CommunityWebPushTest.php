<?php

use App\Models\EverbranchMobilePushDevice;
use App\Models\Tenant;
use App\Models\TenantAccessProfile;
use App\Models\TenantModuleState;
use App\Models\User;
use App\Services\Community\CommunityAccess;
use App\Services\Community\CommunityWebPush;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Validation\ValidationException;
use Minishlink\WebPush\MessageSentReport;
use Minishlink\WebPush\VAPID;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    $pair = VAPID::createVapidKeys();
    config(['community.public_key' => $pair['publicKey'], 'community.private_key' => $pair['privateKey'],
        'community.subject' => 'mailto:organizer@example.com', 'soccer.enabled' => true]);
    $this->workspace = Tenant::create(['name' => 'Wren', 'slug' => 'wren-family-soccer']);
    TenantAccessProfile::create(['tenant_id' => $this->workspace->id, 'plan_key' => 'starter', 'operating_mode' => 'direct', 'metadata' => ['workspace_focus' => 'soccer']]);
    TenantModuleState::create(['tenant_id' => $this->workspace->id, 'module_key' => 'soccer', 'enabled_override' => true]);
    $this->admin = User::factory()->create(['is_active' => true, 'email_verified_at' => now(), 'approved_at' => now()]);
    $this->admin->tenants()->attach($this->workspace, ['role' => 'admin', 'membership_active' => true]);
    $this->subscription = ['endpoint' => 'https://web.push.apple.com/example-endpoint',
        'keys' => ['auth' => rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '='), 'p256dh' => VAPID::createVapidKeys()['publicKey']]];
    $this->service = new class(app(CommunityAccess::class)) extends CommunityWebPush
    {
        public ?int $nextStatus = 201;

        public array $sent = [];

        protected function send(array $details, array $message): MessageSentReport
        {
            $this->sent[] = $message;

            return new MessageSentReport(new Request('POST', $details['endpoint']), $this->nextStatus ? new Response($this->nextStatus) : null, in_array($this->nextStatus, [201, 302], true));
        }
    };
});

it('requires a matching VAPID pair and valid browser keys on supported push services', function () {
    expect($this->service->publicKey())->toBe(config('community.public_key'));
    foreach (['http://web.push.apple.com/path', 'https://web.push.apple.com.bad.example/path', 'https://example.com@web.push.apple.com/path',
        'https://web.push.apple.com:88/path', 'https://127.0.0.1/path', 'https://web.push.apple.com/path#fragment'] as $invalid) {
        expect(fn () => $this->service->register($this->workspace, $this->admin, [...$this->subscription, 'endpoint' => $invalid]))->toThrow(ValidationException::class);
    }
    $invalidKeys = [...$this->subscription['keys'], 'p256dh' => rtrim(strtr(base64_encode("\x04".str_repeat("\0", 64)), '+/', '-_'), '=')];
    expect(fn () => $this->service->register($this->workspace, $this->admin, [...$this->subscription, 'keys' => $invalidKeys]))->toThrow(ValidationException::class);
    config(['community.private_key' => VAPID::createVapidKeys()['privateKey']]);
    expect($this->service->publicKey())->toBeNull()->and($this->service->recipients($this->workspace->id, 'soccer'))->toBe([]);
});

it('binds one encrypted browser subscription to its organizer and revokes queued deliveries on rotation or opt-out', function () {
    $service = $this->service;
    $tenant = $this->workspace;
    $service->register($tenant, $this->admin, $this->subscription);
    $snapshot = $service->recipients($tenant->id, 'soccer')[0];
    $service->register($tenant, $this->admin, $this->subscription);
    expect($service->recipients($tenant->id, 'soccer'))->toBe([$snapshot])
        ->and(EverbranchMobilePushDevice::sole()->getRawOriginal('device_token'))->not->toContain($this->subscription['endpoint']);
    $other = User::factory()->create(['is_active' => true, 'approved_at' => now(), 'email_verified_at' => now()]);
    $other->tenants()->attach($tenant, ['role' => 'admin', 'membership_active' => true]);
    expect(fn () => $service->register($tenant, $other, $this->subscription))->toThrow(HttpException::class);
    $service->deactivate($tenant, $other, $this->subscription['endpoint']);
    expect($service->registered($tenant, $this->admin, $this->subscription['endpoint']))->toBeTrue()
        ->and($service->registered($tenant, $other, $this->subscription['endpoint']))->toBeFalse();
    $this->subscription['keys']['auth'] = rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=');
    $service->register($tenant, $this->admin, $this->subscription);
    $new = $service->recipients($tenant->id, 'soccer')[0];
    expect($new['revision'])->not->toBe($snapshot['revision'])
        ->and($service->deliver($tenant->id, 'soccer', $snapshot, 'event-1')['status'])->toBe('suppressed')
        ->and($service->deliver($tenant->id, 'soccer', [...$new, 'user_id' => $other->id], 'event-1')['status'])->toBe('suppressed');
    $service->deactivate($tenant, $this->admin, $this->subscription['endpoint']);
    expect($service->deliver($tenant->id, 'soccer', $new, 'event-2')['status'])->toBe('suppressed')
        ->and($service->recipients($tenant->id, 'soccer'))->toBe([])
        ->and($service->sent)->toBeEmpty();
});

it('classifies actual push responses and disables only the expired subscription', function () {
    $service = $this->service;
    $tenant = $this->workspace;
    $service->register($tenant, $this->admin, $this->subscription);
    $recipient = $service->recipients($tenant->id, 'soccer')[0];
    $season = '47e87e8c-d8d0-46a9-b1ed-1052eb331782';
    $event = [...$recipient, 'season' => $season];
    expect($service->deliver($tenant->id, 'soccer', $event, 'event-a')['status'])->toBe('accepted')
        ->and($service->sent[0]['url'])->toBe('/soccer/players?tenant=wren-family-soccer&season='.$season)
        ->and($service->sent[0]['body'])->toBe('New soccer signup.');
    foreach ([[429, 'failed'], [302, 'rejected'], [400, 'rejected'], [503, 'uncertain'], [null, 'uncertain'], [410, 'suppressed']] as [$http, $status]) {
        $service->nextStatus = $http;
        expect($service->deliver($tenant->id, 'soccer', $event, 'event-b')['status'])->toBe($status);
    }
    expect($service->registered($tenant, $this->admin, $this->subscription['endpoint']))->toBeFalse()
        ->and($service->recipients($tenant->id, 'soccer'))->toBe([]);
});

it('checks current tenant membership and program authorization before delivering', function () {
    $service = $this->service;
    $tenant = $this->workspace;
    $service->register($tenant, $this->admin, $this->subscription);
    $recipient = $service->recipients($tenant->id, 'soccer')[0];
    $this->admin->tenants()->updateExistingPivot($tenant->id, ['membership_active' => false]);
    expect($service->recipients($tenant->id, 'soccer'))->toBe([])
        ->and($service->deliver($tenant->id, 'soccer', $recipient, 'event')['status'])->toBe('suppressed')
        ->and($service->deliver($tenant->id, 'unknown', $recipient, 'event')['status'])->toBe('suppressed')
        ->and($service->sent)->toBeEmpty();
});
