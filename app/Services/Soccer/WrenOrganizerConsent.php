<?php

namespace App\Services\Soccer;

use App\Models\Tenant;
use App\Models\User;
use App\Services\Community\CommunityAccess;
use App\Services\Marketing\MarketingSmsEligibilityService;
use App\Services\Marketing\Messaging\TenantMessagingAccountResolver;
use App\Services\Marketing\MessagingContactChannelStateService;
use App\Support\Marketing\MarketingIdentityNormalizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WrenOrganizerConsent
{
    public const VERSION = 'wren-organizer-signups-2026-11-30';

    public const CONFIRMATION = "Wren Family Soccer / Watershed Fellowship: You're signed up for organizer signup alerts. Message frequency varies. Message and data rates may apply. Reply HELP for help or STOP to unsubscribe.";

    public const TEXT = 'I confirm that I own this mobile number and agree to receive a confirmation text and automated organizer alerts from Wren Family Soccer / Watershed Fellowship Upstate LLC when a family signs up for soccer or Watershed classes. Message frequency varies with signups. Message and data rates may apply. Reply STOP to unsubscribe or HELP for help. Consent is optional. I can use the rosters and register without subscribing.';

    public function __construct(private SoccerStore $store, private MarketingIdentityNormalizer $normalizer, private CommunityAccess $access) {}

    public function configuredPhone(int $tenant): ?string
    {
        return $this->normalizer->toE164($this->store->settings($tenant)['roster_signup_sms_phone'] ?? null);
    }

    public function eligible(Tenant $tenant, User $user): bool
    {
        if (! $this->access->allows($tenant, $user, 'watershed')) {
            return false;
        }
        $phone = $this->configuredPhone($tenant->id);
        if (! $phone) {
            return false;
        }
        $owners = $this->store->query('families', $tenant->id)->whereIn('email', config('watershed.leaders'))
            ->whereNotNull('verified_at')->get(['email', 'profile'])->filter(
                fn ($family) => $this->normalizer->toE164($this->store->decrypt($family->profile)['phone'] ?? null) === $phone,
            );

        return $owners->count() === 1 && strtolower($owners->first()->email) === strtolower($user->email);
    }

    public function blocked(int $tenant, string $phone): bool
    {
        $state = app(MessagingContactChannelStateService::class)->resolveSmsStatus($tenant, null, $phone);

        return in_array($state, ['unsubscribed', 'suppressed', 'bounced'], true)
            || app(MarketingSmsEligibilityService::class)->recordedOptOutPhones($tenant, [$phone]) !== [];
    }

    private function latest(int $tenant): ?array
    {
        $row = DB::table('wren_organizer_sms_consents')->where('tenant_id', $tenant)->latest('id')->first();

        return $row ? ['revision' => (int) $row->id, ...$this->store->decrypt($row->evidence)] : null;
    }

    public function senderReady(int $tenant): bool
    {
        return app(TenantMessagingAccountResolver::class)->resolveWrenSignupSms($tenant) !== null;
    }

    public function enrollment(int $tenantId, string $phone): ?array
    {
        $latest = $this->latest($tenantId);
        if (! $latest || $latest['action'] !== 'grant' || $latest['version'] !== self::VERSION || $latest['phone'] !== $phone
            || $this->configuredPhone($tenantId) !== $phone) {
            return null;
        }
        $tenant = Tenant::find($tenantId);
        $user = User::find($latest['user_id']);
        if (! $tenant || ! $user || ! $this->eligible($tenant, $user)) {
            return null;
        }

        return ['revision' => $latest['revision'], 'confirmation_status' => app(WrenOrganizerConfirmation::class)->status($tenantId, $latest['revision'])];
    }

    public function activeRevision(int $tenantId, string $phone): ?int
    {
        $enrollment = $this->enrollment($tenantId, $phone);

        return ($enrollment['confirmation_status'] ?? null) === 'accepted' && ! $this->blocked($tenantId, $phone) ? $enrollment['revision'] : null;
    }

    public function confirm(int $tenant, int $revision): void
    {
        app(WrenOrganizerConfirmation::class)->confirm($tenant, $revision);
    }

    public function grant(Tenant $tenant, User $user, string $entered): int
    {
        return DB::transaction(function () use ($tenant, $user, $entered) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            abort_unless($this->eligible($tenant, $user), 403);
            $phone = $this->configuredPhone($tenant->id);
            if ($this->normalizer->toE164($entered) !== $phone) {
                throw ValidationException::withMessages(['mobile' => 'Enter the organizer mobile number on your verified Wren account.']);
            }
            if ($this->blocked($tenant->id, $phone)) {
                throw ValidationException::withMessages(['mobile' => 'Text delivery to this number is blocked. Contact the program for help.']);
            }
            if ($existing = $this->enrollment($tenant->id, $phone)) {
                return $existing['revision'];
            }
            $route = app(TenantMessagingAccountResolver::class)->resolveWrenSignupSms($tenant->id);
            if (! $route) {
                throw ValidationException::withMessages(['consent' => 'The organizer text sender is awaiting approval. Check back to opt in.']);
            }
            $revision = $this->append($tenant->id, $user->id, $phone, 'grant', 'community_form', $user->id);
            app(WrenOrganizerConfirmation::class)->enqueue($tenant->id, $user->id, $revision, $phone, $route['sender']);

            return $revision;
        });
    }

    public function revoke(int $tenant, string $phone, ?User $user = null): bool
    {
        return DB::transaction(function () use ($tenant, $phone, $user) {
            $workspace = Tenant::whereKey($tenant)->lockForUpdate()->firstOrFail();
            if ($user) {
                abort_unless($this->eligible($workspace, $user), 403);
            }
            $latest = $this->latest($tenant);
            if (! $latest || $latest['phone'] !== $phone) {
                return false;
            }
            if ($latest['action'] === 'grant') {
                $this->append($tenant, $latest['user_id'], $phone, 'revoke', $user ? 'community_form' : 'twilio_stop', $user?->id);
            }

            return true;
        });
    }

    private function append(int $tenant, int $user, string $phone, string $action, string $source, ?int $actor): int
    {
        $now = now();

        return DB::table('wren_organizer_sms_consents')->insertGetId([
            'tenant_id' => $tenant,
            'evidence' => $this->store->encrypt([
                'tenant_id' => $tenant, 'user_id' => $user, 'phone' => $phone, 'action' => $action, 'source' => $source, 'actor_user_id' => $actor,
                'version' => self::VERSION, 'text' => self::TEXT, 'recorded_at' => $now->toIso8601String(),
            ]),
            'created_at' => $now,
        ]);
    }
}
