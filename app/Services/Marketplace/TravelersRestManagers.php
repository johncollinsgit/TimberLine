<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Operation;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

final class TravelersRestManagers
{
    private const KIND = 'tr_roster_manager';

    private function key(int $assignmentId): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, 'marketsandmakers.com/Tr/manager/'.$assignmentId)->toString();
    }

    /** A date assignment by itself does not confer control of the entire TR directory. */
    private function eligible()
    {
        return MarketOrganizer::query()->where('status', 'approved')
            ->whereHas('identity', fn ($q) => $q->where('active', true))
            ->whereIn('market_id', app(TravelersRest::class)->dates()->where('ends_at', '>', now())->select('id'));
    }

    public function allowed(?Identity $member, bool $writing = false): bool
    {
        if (! $member) {
            return false;
        }
        $assigned = $this->eligible()->where('identity_id', $member->id)
            ->when($writing, fn ($q) => $q->lockForUpdate())->pluck('id');

        return $assigned->isNotEmpty() && Operation::where('kind', self::KIND)->whereIn('subject_id', $assigned)
            ->whereIn('uuid', $assigned->map(fn ($id) => $this->key($id)))
            ->where('status', 'active')->when($writing, fn ($q) => $q->lockForUpdate())->get()
            ->contains(fn ($access) => (int) ($access->payload['member'] ?? 0) === $member->id);
    }

    public function choices()
    {
        $grants = Operation::where('kind', self::KIND)->where('status', 'active')->pluck('subject_id');

        return $this->eligible()->with(['identity', 'market'])->orderBy('id')->get()
            ->map(fn ($assignment) => ['id' => $assignment->id, 'name' => $assignment->identity->email,
                'date' => $assignment->market->dateLabel(), 'active' => $grants->contains($assignment->id)]);
    }

    public function grant(int $assignmentId, bool $active, int $userId): void
    {
        DB::transaction(function () use ($assignmentId, $active, $userId) {
            $assignment = $this->eligible()->lockForUpdate()->findOrFail($assignmentId);
            if (! $active) {
                $this->revokeForAssignment($assignment, $userId);

                return;
            }
            Operation::updateOrCreate(['kind' => self::KIND, 'uuid' => $this->key($assignmentId)], [
                'subject_id' => $assignmentId, 'actor_user_id' => $userId,
                'status' => 'active', 'payload' => ['member' => $assignment->identity_id],
            ]);
            Audit::create(['actor_user_id' => $userId, 'action' => 'tr.manager_granted',
                'subject_id' => $assignmentId, 'details' => ['market_id' => $assignment->market_id]]);
        }, 3);
    }

    /** Called under the assignment lock. A later approval can reuse the same assignment ID. */
    public function revokeForAssignment(MarketOrganizer $assignment, int $userId): void
    {
        $changed = Operation::where('uuid', $this->key($assignment->id))->where('kind', self::KIND)->where('subject_id', $assignment->id)
            ->where('status', 'active')->update(['status' => 'revoked', 'actor_user_id' => $userId]);
        if ($changed) {
            Audit::create(['actor_user_id' => $userId, 'action' => 'tr.manager_revoked',
                'subject_id' => $assignment->id, 'details' => ['market_id' => $assignment->market_id]]);
        }
    }
}
