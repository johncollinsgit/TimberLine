<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Services\Billing\TenantStripeConnectionService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class MakerStripeOnboarding
{
    private const KIND = 'mm_maker_recipient';

    private const INITIAL_SETUP = ['reserved', 'incomplete', 'verifying', 'bank_schedule'];

    public function __construct(private MarketplaceStripePlatform $platform, private MakerStripeRecipientV2 $recipient) {}

    // The operation stores the original request, never the one-time link, KYC or bank details.
    private function key(int $makerId): string
    {
        $mode = $this->platform->live() ? 'live' : 'test';

        return Uuid::uuid5(Uuid::NAMESPACE_URL, "mm:recipient:{$mode}:{$this->platform->accountId()}:{$makerId}")->toString();
    }

    private function operation(int $makerId): ?Operation
    {
        return Operation::where('uuid', $this->key($makerId))->where('kind', self::KIND)->where('subject_id', $makerId)->first();
    }

    private function v2(Operation $operation): bool
    {
        $family = $operation->payload['api_family'] ?? 'accounts_v1';
        abort_unless(in_array($family, ['accounts_v1', 'accounts_v2'], true), 409);

        return $family === 'accounts_v2';
    }

    private function client(Operation $operation, ?PendingRequest $v1 = null): PendingRequest
    {
        return $this->v2($operation) ? $this->platform->v2Client() : ($v1 ?? $this->platform->client());
    }

    private function canReplay(Operation $operation): bool
    {
        // Leave a margin within Stripe's 30-day v2 and 24-hour v1 idempotency windows.
        return $this->v2($operation)
            ? $operation->created_at->gt(now()->subDays(29))
                && ($operation->payload['api_version'] ?? null) === TenantStripeConnectionService::ACCOUNTS_V2_VERSION
            : $operation->created_at->gt(now()->subHours(23));
    }

    private function metadata(int $makerId): array
    {
        return [
            'marketplace_maker_id' => (string) $makerId,
            'marketplace_platform_id' => $this->platform->accountId(),
            'marketplace_mode' => $this->platform->live() ? 'live' : 'test',
        ];
    }

    private function validRecipientId(mixed $id): bool
    {
        return is_string($id) && preg_match('/^acct_[a-zA-Z0-9]+$/D', $id)
            && $id !== $this->platform->accountId() && $id !== config('services.stripe.account_id');
    }

    /** Enrollment must work before the first listing, sale or transfer is enabled. */
    private function canCreateRecipient(int $makerId, int $ownerId): bool
    {
        // Enrollment alone never admits a shop to checkout or settlement.
        return ! $this->platform->live() || MarketplacePilotParticipants::permitsPayout($makerId, true)
            || in_array($makerId.':'.$ownerId, MarketplacePilotParticipants::entries('enrollment_pairs', 2), true);
    }

    /** Offline state only. The transfer service rechecks the recipient at Stripe immediately before sending. */
    public function destination(int $makerId): ?string
    {
        if (! $this->platform->enabled()) {
            return null;
        }
        $operation = $this->operation($makerId);
        if ($operation?->status !== 'ready' || ($operation->payload['request']['metadata'] ?? null) !== $this->metadata($makerId)) {
            return null;
        }

        $id = $operation->result['account'] ?? null;

        return $this->validRecipientId($id) && $this->stillOwned($operation) ? $id : null;
    }

    private function stillOwned(Operation $operation): bool
    {
        return Membership::where('maker_id', $operation->subject_id)->where('identity_id', $operation->payload['owner_id'])
            ->whereHas('maker', fn ($query) => $query->where('status', 'approved'))
            ->where('role', 'owner')->where('active', true)->whereHas('identity', fn ($query) => $query->where('active', true))->exists();
    }

    public function verifyDestination(PendingRequest $client, int $makerId, string $expected): void
    {
        abort_unless($this->destination($makerId) === $expected, 409);
        $operation = $this->operation($makerId);
        abort_unless($operation && ($operation->result['account'] ?? null) === $expected
            && $this->account($this->client($operation, $client), $operation) === $expected && $operation->status === 'ready', 409);
    }

    // Recover a missed browser return or Stripe review without creating accounts or payment links.
    public function refreshPending(int $limit = 20): int
    {
        if (! $this->platform->enabled()) {
            return 0;
        }

        $checked = 0;
        $pending = Operation::where('kind', self::KIND)->whereIn('status', ['incomplete', 'verifying'])
            ->oldest('updated_at')->orderBy('id')->limit($limit)->get();
        foreach ($pending as $operation) {
            if ($operation->uuid !== $this->key($operation->subject_id) || ! $this->stillOwned($operation)
                || empty($operation->result['account'])) {
                // Rotate obsolete records past the batch limit, without querying another platform.
                $operation->touch();

                continue;
            }
            try {
                Cache::lock('mm-payouts-'.$operation->uuid, 90)->get(function () use ($operation, &$checked) {
                    $this->account($this->client($operation), $operation->refresh());
                    $checked++;
                });
            } catch (ConnectionException|HttpExceptionInterface) {
                // Keep the existing status and let the next reconciliation retry this account.
                $operation->touch();
            }
        }

        return $checked;
    }

    public function status(Maker $maker, Identity $owner): string
    {
        if ($maker->status !== 'approved') {
            return 'unapproved';
        }
        if (! $this->platform->enabled()) {
            return 'offline';
        }

        $operation = $this->operation($maker->id);
        if (! $operation && config('marketplace.supplier_transfers.accounts.'.$maker->id)) {
            return 'managed';
        }
        if (empty($operation?->result['account']) && ! $this->canCreateRecipient($maker->id, $owner->id)) {
            return 'offline';
        }
        if (! $operation) {
            return 'new';
        }
        if ($operation->payload['owner_id'] !== $owner->id) {
            return 'managed';
        }
        if ($operation->status === 'reserved') {
            if (! $this->canReplay($operation)) {
                return 'expired';
            }
            if (in_array($operation->result['blocked'] ?? null, ['platform_profile', 'connect_registration'], true)) {
                return 'platform_blocked';
            }
        }

        return $operation->status;
    }

    public function supportReference(Maker $maker, Identity $owner): ?string
    {
        $operation = $this->operation($maker->id);
        if ($operation?->status !== 'reserved' || ($operation->payload['owner_id'] ?? null) !== $owner->id) {
            return null;
        }

        return $operation->result['support_reference'] ?? null;
    }

    public function setupAction(Maker $maker, Identity $owner): ?array
    {
        if (! $owner->active || ! $maker->memberships()->where('identity_id', $owner->id)
            ->where('role', 'owner')->where('active', true)->exists()) {
            return null;
        }

        return match ($this->status($maker, $owner)) {
            'new' => ['action' => 'start', 'label' => 'Set up payouts'],
            'reserved', 'incomplete' => ['action' => 'start', 'label' => 'Continue in Stripe'],
            default => null,
        };
    }

    private function reserve(Maker $maker, Identity $owner): Operation
    {
        return DB::transaction(function () use ($maker, $owner) {
            $operation = Operation::create([
                'kind' => self::KIND,
                'subject_id' => $maker->id,
                'uuid' => $this->key($maker->id),
                'status' => 'reserved',
                'payload' => [
                    'owner_id' => $owner->id,
                    'api_family' => 'accounts_v2',
                    'api_version' => TenantStripeConnectionService::ACCOUNTS_V2_VERSION,
                    'request' => $this->recipient->request($maker, $owner, $this->metadata($maker->id)),
                ],
            ]);
            Audit::create(['action' => 'maker.payouts_requested', 'identity_id' => $owner->id,
                'subject_id' => $maker->id, 'details' => ['operation' => $operation->uuid, 'live' => $this->platform->live()]]);

            return $operation;
        });
    }

    private function account(PendingRequest $client, Operation $operation, bool $setup = false): string
    {
        $v2 = $this->v2($operation);
        $endpoint = ($v2 ? MakerStripeRecipientV2::API : MarketplaceSupplierTransfers::API).'accounts';
        $id = $operation->result['account'] ?? null;
        if (! $id) {
            // A reserved retry can still create an account. Recheck eligibility at dispatch.
            abort_unless($this->canCreateRecipient($operation->subject_id, $operation->payload['owner_id']), 403);
            // An interrupted creation may have succeeded. Replay only the immutable, unexpired request.
            abort_unless($setup && $operation->status === 'reserved' && $this->canReplay($operation), 409);
            $response = (clone $client)->withHeaders(['Idempotency-Key' => $operation->uuid])
                ->post($endpoint, $operation->payload['request']);
            if ($v2 && $response->clientError()) {
                $blocked = match ($response->json('error.code')) {
                    'platform_registration_required' => 'connect_registration',
                    'account_creation_losses_collector_unavailable' => 'platform_profile',
                    default => null,
                };
                if ($blocked !== null) {
                    // The maker can resume the original request after the platform resolves the prerequisite.
                    $operation->update(['result' => [
                        'blocked' => $blocked,
                        'support_reference' => $operation->result['support_reference'] ?? 'MM-'.Str::upper(Str::random(10)),
                    ]]);
                }
            }
        } else {
            abort_unless($this->validRecipientId($id), 409);
            $response = $client->get($endpoint.'/'.$id, $v2 ? ['include' => MakerStripeRecipientV2::INCLUDE] : []);
        }

        if (! $response->successful()) {
            throw new MakerPayoutProviderFailure($id ? 'retrieve_account' : 'create_account', $response);
        }

        $account = $response->json();
        $accountId = $account['id'] ?? '';
        abort_unless($this->validRecipientId($accountId) && ($id === null || $accountId === $id), 502);
        foreach ($this->metadata($operation->subject_id) as $field => $value) {
            abort_unless(($account['metadata'][$field] ?? null) === $value, 502);
        }

        $status = $v2
            ? $this->recipient->status($account, $setup, in_array($operation->status, self::INITIAL_SETUP, true))
            : $this->legacyStatus($account);
        $operation->update(['status' => $status, 'result' => ['account' => $accountId]]);

        return $accountId;
    }

    private function legacyStatus(array $account): string
    {
        abort_unless(($account['object'] ?? null) === 'account' && ($account['type'] ?? null) === 'express'
            && ($account['country'] ?? null) === 'US' && ($account['livemode'] ?? $this->platform->live()) === $this->platform->live(), 502);

        return match (true) {
            str_starts_with((string) ($account['requirements']['disabled_reason'] ?? ''), 'rejected.') => 'support',
            ($account['details_submitted'] ?? false) !== true, ! empty($account['requirements']['currently_due']),
            ! empty($account['requirements']['past_due']) => 'incomplete',
            ($account['capabilities']['transfers'] ?? null) !== 'active', ($account['payouts_enabled'] ?? false) !== true,
            ! empty($account['requirements']['disabled_reason']), ! empty($account['requirements']['pending_verification']) => 'verifying',
            ($account['settings']['payouts']['schedule']['interval'] ?? null) !== 'daily' => 'support',
            default => 'ready',
        };
    }

    /** A callback refreshes provider evidence. Only an explicit signed-in POST can start enrollment. */
    public function open(Maker $maker, Identity $owner, string $action, string $callback): ?string
    {
        abort_unless($this->platform->enabled() && $maker->status === 'approved' && $owner->active
            && $maker->memberships()->where('identity_id', $owner->id)->where('role', 'owner')->where('active', true)->exists(), 403);
        abort_if(DB::transactionLevel() && ! app()->runningUnitTests(), 409);
        $lock = Cache::lock('mm-payouts-'.$this->key($maker->id), 150);
        abort_unless($lock->get(), 409, 'payout_setup_in_progress');
        try {
            $status = $this->status($maker, $owner);
            abort_if(in_array($status, ['offline', 'managed', 'expired'], true) || ($status === 'support' && $action !== 'check'), 403);
            $operation = $this->operation($maker->id);
            if (! $operation) {
                abort_unless($action === 'start', 409);
                $operation = $this->reserve($maker, $owner);
            }

            abort_unless($operation->payload['owner_id'] === $owner->id && $operation->payload['request']['metadata'] === $this->metadata($maker->id), 403);
            abort_if($operation->status === 'reserved' && $action !== 'start', 409);

            $client = $this->client($operation);
            $setup = in_array($action, ['start', 'return'], true) && in_array($operation->status, self::INITIAL_SETUP, true);
            $id = $this->account($client, $operation, $setup);
            if ($action === 'return' || $action === 'check') {
                return null;
            }
            if ($this->v2($operation)) {
                $dashboard = $action === 'manage' && $operation->status === 'ready';

                return $dashboard || $operation->status === 'incomplete' ? $this->recipient->link($client, $id, $dashboard, $callback) : null;
            }
            if ($action === 'manage' && $operation->status === 'ready') {
                $object = 'login_link';
                $path = 'express';
                $link = $client->post(MarketplaceSupplierTransfers::API.'accounts/'.$id.'/login_links');
            } elseif ($operation->status === 'incomplete') {
                $object = 'account_link';
                $path = 'setup';
                $link = $client->post(MarketplaceSupplierTransfers::API.'account_links', [
                    'account' => $id, 'type' => 'account_onboarding',
                    'return_url' => str_replace('{action}', 'return', $callback),
                    'refresh_url' => str_replace('{action}', 'refresh', $callback),
                ]);
            } else {
                return null;
            }

            if (! $link->successful()) {
                throw new MakerPayoutProviderFailure('create_account_link', $link);
            }

            $url = $link->json('url');
            abort_unless($link->json('object') === $object && is_string($url)
                && preg_match('~\Ahttps://connect\.stripe\.com/'.$path.'/[^\s\\\\]+\z~D', $url), 502);

            return $url;
        } finally {
            $lock->release();
        }
    }
}
