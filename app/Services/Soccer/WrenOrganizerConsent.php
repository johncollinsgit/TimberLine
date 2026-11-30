<?php

namespace App\Services\Soccer;

use App\Models\Tenant;
use App\Models\User;
use App\Services\Community\CommunityAccess;
use App\Services\Marketing\MarketingSmsEligibilityService;
use App\Services\Marketing\MessagingContactChannelStateService;
use App\Support\Marketing\MarketingIdentityNormalizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WrenOrganizerConsent
{
    public const VERSION = 'wren-organizer-signups-2026-11-30';

    public const TEXT = 'I confirm that I own this mobile number and agree to receive automated organizer texts from Wren Family Soccer / Watershed Fellowship Upstate LLC when a family signs up for soccer or Watershed classes. Message frequency varies with signups. Message and data rates may apply. Reply STOP to unsubscribe or HELP for help. Consent is optional. I can use the rosters and register without subscribing.';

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

    public function activeRevision(int $tenantId, string $phone): ?int
    {
        $latest = $this->latest($tenantId);
        if (! $latest || $latest['action'] !== 'grant' || $latest['version'] !== self::VERSION || $latest['phone'] !== $phone) {
            return null;
        }
        $tenant = Tenant::find($tenantId);
        $user = User::find($latest['user_id']);

        return $tenant && $user && $this->eligible($tenant, $user) && ! $this->blocked($tenantId, $phone) ? $latest['revision'] : null;
    }

    public function grant(Tenant $tenant, User $user, string $entered): void
    {
        DB::transaction(function () use ($tenant, $user, $entered) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            abort_unless($this->eligible($tenant, $user), 403);
            $phone = $this->configuredPhone($tenant->id);
            if ($this->normalizer->toE164($entered) !== $phone) {
                throw ValidationException::withMessages(['mobile' => 'Enter the organizer mobile number on your verified Wren account.']);
            }
            if ($this->blocked($tenant->id, $phone)) {
                throw ValidationException::withMessages(['mobile' => 'Text delivery to this number is blocked. Contact the program for help.']);
            }
            if (! $this->activeRevision($tenant->id, $phone)) {
                $this->append($tenant->id, $user->id, $phone, 'grant', 'community_form', $user->id);
            }
        });
    }

    public function revoke(int $tenant, string $phone, ?User $user = null): void
    {
        DB::transaction(function () use ($tenant, $phone, $user) {
            $workspace = Tenant::whereKey($tenant)->lockForUpdate()->firstOrFail();
            if ($user) {
                abort_unless($this->eligible($workspace, $user), 403);
            }
            $latest = $this->latest($tenant);
            if ($latest && $latest['action'] === 'grant' && $latest['phone'] === $phone) {
                $this->append($tenant, $latest['user_id'], $phone, 'revoke', $user ? 'community_form' : 'twilio_stop', $user?->id);
            }
        });
    }

    private function append(int $tenant, int $user, string $phone, string $action, string $source, ?int $actor): void
    {
        $now = now();
        DB::table('wren_organizer_sms_consents')->insert([
            'tenant_id' => $tenant,
            'evidence' => $this->store->encrypt([
                'tenant_id' => $tenant, 'user_id' => $user, 'phone' => $phone, 'action' => $action, 'source' => $source, 'actor_user_id' => $actor,
                'version' => self::VERSION, 'text' => self::TEXT, 'recorded_at' => $now->toIso8601String(),
            ]),
            'created_at' => $now,
        ]);
    }
}
