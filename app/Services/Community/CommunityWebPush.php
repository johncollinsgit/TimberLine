<?php

namespace App\Services\Community;

use App\Models\EverbranchMobilePushDevice;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Minishlink\WebPush\MessageSentReport;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

class CommunityWebPush
{
    private const PLATFORM = 'community_web';

    private const HOSTS = ['web.push.apple.com', 'fcm.googleapis.com', 'push.services.mozilla.com', 'notify.windows.com'];

    public function __construct(private CommunityAccess $access) {}

    public function publicKey(): ?string
    {
        $public = $this->decode(config('community.public_key'), 65);
        $private = $this->decode(config('community.private_key'), 32);
        $subject = config('community.subject');
        if (! $public || $public[0] !== "\x04" || ! $private || ! is_string($subject)
            || ! (str_starts_with($subject, 'https://') && filter_var($subject, FILTER_VALIDATE_URL)
                || str_starts_with($subject, 'mailto:') && filter_var(substr($subject, 7), FILTER_VALIDATE_EMAIL))) {
            return null;
        }
        // Compare the actual public point derived from the signing key before offering it to a browser.
        $key = @openssl_pkey_new(['ec' => ['curve_name' => 'prime256v1', 'd' => $private]]);
        $ec = $key ? (openssl_pkey_get_details($key)['ec'] ?? []) : [];
        if (empty($ec['x']) || empty($ec['y'])) {
            return null;
        }
        $derived = "\x04".str_pad($ec['x'], 32, "\0", STR_PAD_LEFT).str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);

        return hash_equals($public, $derived) ? config('community.public_key') : null;
    }

    public function register(Tenant $tenant, User $user, array $subscription): void
    {
        $this->authorize($tenant, $user);
        $public = $this->publicKey();
        abort_unless($public, 503, 'Device notifications are unavailable.');
        $endpoint = $subscription['endpoint'] ?? '';
        $p256dh = data_get($subscription, 'keys.p256dh');
        $auth = data_get($subscription, 'keys.auth');
        $key = $this->decode($p256dh, 65);
        $encoding = $subscription['contentEncoding'] ?? 'aes128gcm';
        if (! $this->validEndpoint($endpoint) || ! $this->validPoint($key) || ! $this->decode($auth, 16)
            || ! in_array($encoding, ['aes128gcm', 'aesgcm'], true)) {
            throw ValidationException::withMessages(['subscription' => 'Use the subscription created by this browser.']);
        }
        $details = [
            'tenant_id' => (int) $tenant->id, 'endpoint' => $endpoint, 'keys' => ['p256dh' => $p256dh, 'auth' => $auth],
            'contentEncoding' => $encoding, 'application_key' => hash('sha256', $public),
        ];
        DB::transaction(function () use ($tenant, $user, $endpoint, $details) {
            // The tenant lock also serializes two first-time claims for the same browser endpoint.
            Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $hash = $this->endpointHash($endpoint);
            $device = EverbranchMobilePushDevice::where('device_token_hash', $hash)->lockForUpdate()->first();
            if ($device) {
                abort_unless($device->platform === self::PLATFORM && (int) $device->user_id === (int) $user->id, 409, 'This browser subscription belongs to another account.');
                $saved = $this->envelope($device);
                abort_if($saved && ($saved['tenant_id'] ?? null) !== (int) $tenant->id, 409);
                if ($device->notifications_enabled && collect($saved)->except(['revision'])->all() === $details) {
                    return;
                }
            } else {
                $device = new EverbranchMobilePushDevice(['user_id' => $user->id, 'platform' => self::PLATFORM, 'device_token_hash' => $hash]);
            }
            $device->fill(['device_token' => json_encode([...$details, 'revision' => (string) Str::uuid()], JSON_THROW_ON_ERROR),
                'notifications_enabled' => true, 'last_seen_at' => now()])->save();
        }, 3);
    }

    public function registered(Tenant $tenant, User $user, string $endpoint): bool
    {
        $this->authorize($tenant, $user);
        if (! $this->validEndpoint($endpoint) || ! ($public = $this->publicKey())) {
            return false;
        }
        $device = $this->owned($user, $endpoint)->where('notifications_enabled', true)->first();
        $details = $device ? $this->envelope($device) : [];

        return ($details['tenant_id'] ?? null) === (int) $tenant->id && ($details['application_key'] ?? null) === hash('sha256', $public);
    }

    public function deactivate(Tenant $tenant, User $user, string $endpoint): void
    {
        $this->authorize($tenant, $user);
        if ($this->validEndpoint($endpoint)) {
            DB::transaction(function () use ($tenant, $user, $endpoint) {
                $device = $this->owned($user, $endpoint)->lockForUpdate()->first();
                if ($device && ($this->envelope($device)['tenant_id'] ?? null) === (int) $tenant->id) {
                    $this->disable($device, $tenant->id);
                }
            });
        }
    }

    public function recipients(int $tenant, string $program): array
    {
        try {
            $public = $this->publicKey();
            $workspace = Tenant::whereKey($tenant)->where('slug', 'wren-family-soccer')->first();
            if (! $public || ! $workspace || ! in_array($program, ['soccer', 'watershed'], true)) {
                return [];
            }
            $users = $workspace->users()->where('users.is_active', true)->wherePivot('membership_active', true)->get()->keyBy('id');
            $devices = EverbranchMobilePushDevice::where('platform', self::PLATFORM)->where('notifications_enabled', true)->whereIn('user_id', $users->keys())->get();
            $rows = [];
            foreach ($devices as $device) {
                $details = $this->envelope($device);
                if (($details['tenant_id'] ?? null) === $tenant && ($details['application_key'] ?? null) === hash('sha256', $public)
                    && $this->access->allows($workspace, $users[$device->user_id], $program)) {
                    $rows[] = ['subscription_id' => (int) $device->id, 'user_id' => (int) $device->user_id, 'revision' => $details['revision']];
                }
            }

            return $rows;
        } catch (\Throwable $error) {
            Log::warning('Community push recipients unavailable', ['tenant_id' => $tenant, 'exception_type' => $error::class]);

            return [];
        }
    }

    public function deliver(int $tenant, string $program, array $payload, string $deliveryKey): array
    {
        $workspace = Tenant::whereKey($tenant)->where('slug', 'wren-family-soccer')->first();
        $user = User::find($payload['user_id'] ?? null);
        $public = $this->publicKey();
        if (! $public || ! $workspace || ! $user || ! in_array($program, ['soccer', 'watershed'], true) || ! $this->access->allows($workspace, $user, $program)) {
            return ['status' => 'suppressed', 'error' => 'community_access_unavailable'];
        }
        $device = EverbranchMobilePushDevice::whereKey($payload['subscription_id'] ?? null)->where('platform', self::PLATFORM)
            ->where('user_id', $user->id)->where('notifications_enabled', true)->first();
        $details = $device ? $this->envelope($device) : [];
        if (($details['tenant_id'] ?? null) !== $tenant || ($details['revision'] ?? null) !== ($payload['revision'] ?? null)
            || ($details['application_key'] ?? null) !== hash('sha256', $public) || ! $this->validEndpoint($details['endpoint'] ?? '')) {
            return ['status' => 'suppressed', 'error' => 'community_subscription_changed'];
        }
        $url = '/watershed?tenant=wren-family-soccer#class-rosters';
        if ($program === 'soccer') {
            $url = '/soccer/players?tenant=wren-family-soccer';
            if (Str::isUuid($payload['season'] ?? '')) {
                $url .= '&season='.$payload['season'];
            }
        }
        $message = [
            'title' => 'Everbranch Community', 'body' => $program === 'soccer' ? 'New soccer signup.' : 'New class signup.',
            'program' => $program, 'tag' => 'community-'.substr(hash('sha256', $deliveryKey), 0, 32),
            'url' => $url,
        ];
        try {
            $report = $this->send($details, $message);
        } catch (\Throwable) {
            return ['status' => 'uncertain', 'error' => 'community_push_uncertain'];
        }
        $code = $report->getResponse()?->getStatusCode();
        if ($report->isSuccess() && $code >= 200 && $code < 300) {
            return ['status' => 'accepted', 'error' => null];
        }
        if ($report->isSubscriptionExpired()) {
            DB::transaction(function () use ($device, $details, $tenant) {
                $current = EverbranchMobilePushDevice::whereKey($device->id)->lockForUpdate()->first();
                if ($current && ($this->envelope($current)['revision'] ?? null) === $details['revision']) {
                    $this->disable($current, $tenant);
                }
            });

            return ['status' => 'suppressed', 'error' => 'community_subscription_expired'];
        }

        return ['status' => match (true) {
            $code === 429 => 'failed',
            $code >= 300 && $code < 500 && $code !== 408 => 'rejected',
            default => 'uncertain',
        }, 'error' => $code ? 'push_http_'.$code : 'community_push_uncertain'];
    }

    protected function send(array $details, array $message): MessageSentReport
    {
        $push = new WebPush(['VAPID' => ['subject' => config('community.subject'), 'publicKey' => config('community.public_key'),
            'privateKey' => config('community.private_key')]], ['TTL' => 86400], 10, ['allow_redirects' => false]);

        return $push->sendOneNotification(Subscription::create($details), json_encode($message, JSON_THROW_ON_ERROR));
    }

    private function authorize(Tenant $tenant, User $user): void
    {
        abort_unless($tenant->slug === 'wren-family-soccer' && $this->access->programs($tenant, $user) !== [], 403);
    }

    private function owned(User $user, string $endpoint)
    {
        return EverbranchMobilePushDevice::where('platform', self::PLATFORM)->where('user_id', $user->id)
            ->where('device_token_hash', $this->endpointHash($endpoint));
    }

    private function endpointHash(string $endpoint): string
    {
        return hash('sha256', "community-web\0".$endpoint);
    }

    private function disable(EverbranchMobilePushDevice $device, int $tenant): void
    {
        $device->update(['notifications_enabled' => false, 'device_token' => json_encode(['tenant_id' => $tenant], JSON_THROW_ON_ERROR)]);
    }

    private function envelope(EverbranchMobilePushDevice $device): array
    {
        try {
            $data = json_decode($device->device_token, true, flags: JSON_THROW_ON_ERROR);

            return is_array($data) ? $data : [];
        } catch (DecryptException|\JsonException) {
            return [];
        }
    }

    private function validEndpoint(mixed $endpoint): bool
    {
        if (! is_string($endpoint) || strlen($endpoint) > 4096 || preg_match('/[\x00-\x20\x7f\\\\]/', $endpoint)) {
            return false;
        }
        $parts = parse_url($endpoint);
        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['port']) || isset($parts['fragment']) || strlen($parts['path'] ?? '') < 2) {
            return false;
        }
        $host = $parts['host'] ?? '';
        foreach (self::HOSTS as $allowed) {
            if ($host === $allowed || str_ends_with($host, '.'.$allowed)) {
                return true;
            }
        }

        return false;
    }

    private function decode(mixed $value, int $length): ?string
    {
        if (! is_string($value) || strlen($value) > 96 || ! preg_match('/^[A-Za-z0-9_-]+={0,2}$/D', $value)) {
            return null;
        }
        $bytes = base64_decode(strtr($value, '-_', '+/'), true);

        return is_string($bytes) && strlen($bytes) === $length ? $bytes : null;
    }

    private function validPoint(?string $point): bool
    {
        if (! $point || $point[0] !== "\x04") {
            return false;
        }
        $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200').$point;

        return (bool) openssl_pkey_get_public("-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END PUBLIC KEY-----\n");
    }
}
