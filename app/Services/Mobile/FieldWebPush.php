<?php

namespace App\Services\Mobile;

use App\Models\EverbranchMobilePushDevice;
use App\Models\FieldServiceJobNotification;
use App\Models\TeamMessage;
use App\Models\Tenant;
use App\Models\TenantMemberPreference;
use App\Models\User;
use App\Services\FieldService\FieldServiceAccessService;
use App\Services\FieldService\TeamCommunicationService;
use App\Services\Tenancy\TenantModuleAccessResolver;
use App\Support\Auth\CollinsField;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Minishlink\WebPush\MessageSentReport;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Symfony\Component\HttpKernel\Exception\HttpException;

class FieldWebPush
{
    public const PLATFORM = 'field_web';

    private const HOSTS = ['web.push.apple.com', 'fcm.googleapis.com', 'push.services.mozilla.com', 'notify.windows.com'];

    public function __construct(private FieldServiceAccessService $access) {}

    public function publicKey(): ?string
    {
        $public = $this->decode(config('field_push.public_key'), 65);
        $private = $this->decode(config('field_push.private_key'), 32);
        $subject = config('field_push.subject');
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

        return hash_equals($public, $derived) ? config('field_push.public_key') : null;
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
        $sessionId = (int) $user->currentAccessToken()?->getKey();
        abort_unless($sessionId && $user->tokens()->whereKey($sessionId)->exists(), 403);
        $details = [
            'session_id' => $sessionId,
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
                abort_if($device->notifications_enabled && ($saved['tenant_id'] ?? null) !== (int) $tenant->id, 409, 'This phone is connected to a different workspace. Turn alerts off there first.');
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

        return ($details['tenant_id'] ?? null) === (int) $tenant->id
            && ($details['session_id'] ?? null) === (int) $user->currentAccessToken()?->getKey() && ($details['application_key'] ?? null) === hash('sha256', $public);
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

    public function test(Tenant $tenant, User $user, string $endpoint): bool
    {
        if (! $this->registered($tenant, $user, $endpoint)) {
            return false;
        }
        $device = $this->owned($user, $endpoint)->where('notifications_enabled', true)->first();

        return $device && $this->deliver($device, $tenant, 'test', 0) === 'accepted';
    }

    /** The job carries IDs only. Resolve permissions, the session and the destination again at send time. */
    public function deliver(EverbranchMobilePushDevice $device, Tenant $tenant, string $kind, int $id): string
    {
        $details = $this->envelope($device);
        $public = $this->publicKey();
        if ($tenant->slug !== CollinsField::SLUG || $device->platform !== self::PLATFORM || ! $device->notifications_enabled || ! $public
            || ($details['tenant_id'] ?? null) !== (int) $tenant->id || ! $this->validEndpoint($details['endpoint'] ?? '')
            || ($details['application_key'] ?? null) !== hash('sha256', $public)) {
            return 'suppressed';
        }
        $user = $device->user;
        if (! $user || ! $user->is_active || $this->access->role($user, $tenant) === ''
            || ! app(TenantModuleAccessResolver::class)->canAccess($tenant->id, 'field_service')) {
            return 'suppressed';
        }
        $session = $user->tokens()->find($details['session_id'] ?? 0);
        if (! $session || $session->expires_at?->isPast() || ! $session->can('mobile:read')
            || (config('sanctum.expiration') && $session->created_at->lt(now()->subMinutes(config('sanctum.expiration'))))) {
            return 'suppressed';
        }
        $pref = TenantMemberPreference::query()->forTenantId((int) $tenant->id)->where('user_id', $user->id)->first();
        if ($kind !== 'test' && $pref && ! $pref->push_enabled) {
            return 'suppressed';
        }

        $body = 'Test alert received. Open Field to see your updates.';
        $targetId = 0;
        if ($kind === 'message') {
            $message = TeamMessage::query()->forTenantId((int) $tenant->id)->whereNull('deleted_at')->find($id);
            $channel = $message?->channel;
            if (! $channel || (int) $message->created_by_user_id === (int) $user->id || $pref?->team_message_notifications === false
                || $device->created_at->gt($message->created_at)) {
                return 'suppressed';
            }
            try {
                app(TeamCommunicationService::class)->assertAccess($tenant, $user, $channel);
            } catch (HttpException) {
                return 'suppressed';
            }
            $member = $channel->members()->whereKey($user->id)->first()?->pivot;
            if ($member?->muted_at || ($member?->last_read_at && $message->created_at->lte($member->last_read_at))) {
                return 'suppressed';
            }
            $body = 'New message from your team.';
            $targetId = (int) $channel->id;
        } elseif ($kind === 'alert') {
            $alert = FieldServiceJobNotification::query()->forTenantId((int) $tenant->id)
                ->where('user_id', $user->id)->where('channel', 'in_app')->whereNull('read_at')->find($id);
            if (! $alert?->job || ! $this->access->canAccessJob($user, $tenant, $alert->job)
                || $device->created_at->gt($alert->created_at) || ($alert->event_type === 'upcoming_job' && $pref?->upcoming_job_notifications === false)
                || ($alert->event_type === 'comment' && $pref?->job_comment_notifications === 'none')) {
                return 'suppressed';
            }
            if ($alert->event_type === 'comment' && $pref?->job_comment_notifications === 'mentions'
                && ! DB::table('field_service_job_note_mentions')->where('tenant_id', $tenant->id)
                    ->where('field_service_job_note_id', $alert->field_service_job_note_id)->where('user_id', $user->id)->exists()) {
                return 'suppressed';
            }
            $body = match ($alert->event_type) {
                'material_requested' => 'New material request.',
                'material_claimed' => 'A buyer claimed a material request.',
                'material_purchased' => 'Materials purchased.',
                'material_received' => 'Materials received on site.',
                'comment' => 'New job note.',
                default => 'You have a job update.',
            };
            $targetId = (int) $alert->id;
        } elseif ($kind !== 'test') {
            return 'suppressed';
        }

        // Never include a customer name, address, note, or message text on a lock screen.
        $message = ['title' => 'Everbranch Field', 'body' => $body, 'kind' => $kind, 'id' => $targetId,
            'workspace' => $tenant->slug, 'viewer' => (int) $user->id,
            'tag' => 'field-'.$tenant->id.'-'.$kind.'-'.$id];
        try {
            $report = $this->send($details, $message);
        } catch (\Throwable $error) {
            Log::warning('Field push transport unavailable', ['kind' => $kind, 'error' => $error::class]);

            return 'retry';
        }
        $code = $report->getResponse()?->getStatusCode();
        if ($report->isSuccess() && $code >= 200 && $code < 300) {
            return 'accepted';
        }
        if ($report->isSubscriptionExpired()) {
            DB::transaction(function () use ($device, $details, $tenant) {
                $current = EverbranchMobilePushDevice::whereKey($device->id)->lockForUpdate()->first();
                if ($current && ($this->envelope($current)['revision'] ?? null) === $details['revision']) {
                    $this->disable($current, $tenant->id);
                }
            });

            return 'expired';
        }
        Log::warning('Field push declined', ['kind' => $kind, 'status' => $code]);

        return ! $code || in_array($code, [408, 429], true) || $code >= 500 ? 'retry' : 'rejected';
    }

    protected function send(array $details, array $message): MessageSentReport
    {
        $push = new WebPush(['VAPID' => ['subject' => config('field_push.subject'), 'publicKey' => config('field_push.public_key'),
            'privateKey' => config('field_push.private_key')]], ['TTL' => 3600, 'urgency' => 'high'], 10, ['allow_redirects' => false]);

        return $push->sendOneNotification(Subscription::create($details), json_encode($message, JSON_THROW_ON_ERROR));
    }

    private function authorize(Tenant $tenant, User $user): void
    {
        abort_unless($tenant->slug === CollinsField::SLUG && $user->is_active && $this->access->role($user, $tenant) !== ''
            && app(TenantModuleAccessResolver::class)->canAccess($tenant->id, 'field_service'), 403);
    }

    private function owned(User $user, string $endpoint)
    {
        return EverbranchMobilePushDevice::where('platform', self::PLATFORM)->where('user_id', $user->id)
            ->where('device_token_hash', $this->endpointHash($endpoint));
    }

    private function endpointHash(string $endpoint): string
    {
        return hash('sha256', "field-web\0".$endpoint);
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
