<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Operation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

final class OpeningAnnouncement
{
    public const SHOPPER_OPENING = 'Market opens to shoppers in late January 2027';

    private const CAMPAIGN = 'marketplace/january-2027';

    private const SIGNUP = 'mm_opening_email';

    private function campaignId(): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, self::CAMPAIGN)->toString();
    }

    private function campaign()
    {
        return Operation::where('kind', 'mm_opening')->where('uuid', $this->campaignId());
    }

    private function locked(): Operation
    {
        $this->campaign()->firstOrCreate(['uuid' => $this->campaignId()], [
            'kind' => 'mm_opening', 'subject_id' => 0, 'status' => 'early', 'payload' => ['revision' => 0],
        ]);

        return $this->campaign()->lockForUpdate()->firstOrFail();
    }

    // A missed launch date must never open checkout or leave a stale January banner.
    private function expired(): bool
    {
        return now('America/New_York')->format('Y-m-d') >= '2027-02-01';
    }

    public function visible(): bool
    {
        return ! $this->expired() && ($this->campaign()->value('status') ?? 'early') === 'early';
    }

    public function status(): array
    {
        $record = $this->campaign()->first();

        return [
            'mode' => $record?->status ?? 'early',
            'expired' => $this->expired(),
            'revision' => $record?->payload['revision'] ?? 0,
            'signups' => $record ? Operation::where('kind', self::SIGNUP)->where('subject_id', $record->id)->count() : 0,
        ];
    }

    public function change(string $mode, int $revision, ?int $actor): void
    {
        DB::transaction(function () use ($mode, $revision, $actor) {
            $record = $this->locked();
            if (! in_array($mode, ['early', 'live'], true) || ($mode === 'early' && $this->expired())) {
                throw ValidationException::withMessages(['announcement' => 'The January announcement cannot be restored.']);
            }
            if ($record->status === $mode) {
                return;
            }
            if ($revision !== $record->payload['revision']) {
                throw ValidationException::withMessages(['announcement' => 'The announcement changed. Refresh before trying again.']);
            }
            Audit::create([
                'action' => 'opening.'.$mode, 'actor_user_id' => $actor, 'subject_id' => $record->id,
                'details' => ['from' => $record->status, 'revision' => $revision + 1, 'via' => $actor ? 'operator' : 'artisan'],
            ]);
            $record->update(['status' => $mode, 'actor_user_id' => $actor, 'payload' => ['revision' => $revision + 1]]);
        }, 3);
    }

    public function subscribe(string $email): bool
    {
        return DB::transaction(function () use ($email) {
            $record = $this->locked();
            if ($record->status !== 'early' || $this->expired()) {
                return false;
            }

            $email = mb_strtolower(trim($email));
            $key = hash_hmac('sha256', $email, config('app.key'));
            Operation::firstOrCreate(['uuid' => Uuid::uuid5(Uuid::NAMESPACE_URL, self::CAMPAIGN.'/'.$key)->toString()], [
                'kind' => self::SIGNUP, 'subject_id' => $record->id, 'status' => 'requested',
                'payload' => ['email' => $email, 'consent' => 'One email when the marketplace opens.', 'brand' => MarketplaceBrand::name()],
            ]);

            return true;
        }, 3);
    }
}
