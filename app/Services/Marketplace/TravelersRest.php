<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Operation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;

final class TravelersRest
{
    public const VENUE = 'travelers-rest-farmers-market';

    public const ENTRY = 'tr_directory';

    public const CLAIM = 'tr_maker_claim';

    public function dates()
    {
        return Market::where('status', 'published')->whereNull('superseded_by_market_id')
            ->whereHas('source', fn ($q) => $q->where('venue_slug', self::VENUE));
    }

    public function seed(User $operator): int
    {
        abort_unless(app(MarketplaceAccess::class)->canConfirmOrganizer($operator), 403);
        $rows = json_decode(file_get_contents(resource_path('data/marketplace/tr-directory.json')), true, 512, JSON_THROW_ON_ERROR);

        return DB::transaction(function () use ($rows, $operator) {
            $created = 0;
            foreach ($rows as $row) {
                $uuid = Uuid::uuid5(Uuid::NAMESPACE_URL, 'marketsandmakers.com/Tr/2026/'.$row['slug'])->toString();
                if (Operation::where('uuid', $uuid)->lockForUpdate()->exists()) {
                    continue;
                }
                $slug = $row['i'] === 64 ? $row['slug'] : 'tr-'.$row['slug'];
                $matches = Maker::where('slug', $slug)->orWhere('slug', $row['slug'])->orWhere('name', $row['name'])->lockForUpdate()->get();
                if ($matches->count() > 1) {
                    throw new \RuntimeException('Multiple marketplace matches for '.$row['name']);
                }
                $maker = $matches->first();
                if ($maker && (! in_array($maker->slug, [$slug, $row['slug']], true) && strcasecmp($maker->name, $row['name']) !== 0 || Str::slug($maker->name) !== Str::slug($row['name']))) {
                    throw new \RuntimeException('Review the existing slug for '.$row['name']);
                }
                if (! $maker) {
                    if ($row['i'] === 64) {
                        throw new \RuntimeException('Connect the existing Modern Forestry profile before importing.');
                    }
                    $maker = Maker::create(['slug' => $slug, 'name' => $row['name'], 'city' => '', 'story' => $row['detail'], 'image_url' => $row['photo'] ?: null, 'status' => 'unclaimed']);
                    $created++;
                }
                Operation::create(['kind' => self::ENTRY, 'uuid' => $uuid, 'status' => 'listed', 'subject_id' => $maker->id, 'actor_user_id' => $operator->id, 'payload' => $row]);
                Audit::create(['actor_user_id' => $operator->id, 'action' => 'tr.maker_listed', 'subject_id' => $maker->id, 'details' => ['season' => 2026]]);
            }

            return $created;
        }, 3);
    }

    public function entries()
    {
        return Operation::where('kind', self::ENTRY)->where('status', 'listed');
    }

    public function roster()
    {
        $entries = $this->entries()->orderBy('id')->get();
        $makers = Maker::whereIn('status', ['unclaimed', 'pending', 'approved'])->whereIn('id', $entries->pluck('subject_id'))
            ->withExists(['memberships as has_owner' => fn ($q) => $q->where('role', 'owner')->where('active', true)])->get()->keyBy('id');

        return $entries->map(function ($entry) use ($makers) {
            $maker = $makers->get($entry->subject_id);
            if (! $maker) {
                return null;
            }
            $unclaimed = $maker->status === 'unclaimed' && ! $maker->has_owner && ! $maker->tenant_id;

            return [...$entry->payload, 'id' => $maker->id, 'slug' => $maker->slug, 'name' => $maker->name, 'unclaimed' => $unclaimed, 'approved' => $maker->status === 'approved'];
        })->filter()->values();
    }

    public function available(int $id): Maker
    {
        $maker = Maker::where('status', 'unclaimed')->whereNull('tenant_id')->whereNull('connected_by')->whereDoesntHave('memberships')->findOrFail($id);
        abort_unless($this->entries()->where('subject_id', $id)->exists(), 404);

        return $maker;
    }

    public function request(int $id, Identity $member, array $data): void
    {
        DB::transaction(function () use ($id, $member, $data) {
            Maker::lockForUpdate()->findOrFail($id);
            $this->available($id);
            $member = Identity::where('active', true)->lockForUpdate()->findOrFail($member->id);
            $claims = Operation::where(['kind' => self::CLAIM, 'status' => 'requested', 'subject_id' => $id])->lockForUpdate()->get();
            if ($claims->contains(fn ($claim) => $claim->payload['identity_id'] === $member->id)) {
                return;
            }
            $claim = Operation::create(['kind' => self::CLAIM, 'uuid' => (string) Str::uuid(), 'status' => 'requested', 'subject_id' => $id,
                'payload' => [...$data, 'identity_id' => $member->id, 'email' => $member->email]]);
            Audit::create(['identity_id' => $member->id, 'action' => 'tr.claim_requested', 'subject_id' => $id, 'details' => ['claim' => $claim->id]]);
        }, 3);
    }

    public function decide(int $id, User $operator, string $decision): void
    {
        abort_unless(app(MarketplaceAccess::class)->canConfirmOrganizer($operator), 403);
        $claims = Operation::where('kind', self::CLAIM);
        $makerId = (clone $claims)->findOrFail($id)->subject_id;
        DB::transaction(function () use ($makerId, $operator, $decision, $claims, $id) {
            $maker = Maker::lockForUpdate()->findOrFail($makerId);
            $claim = (clone $claims)->where('subject_id', $makerId)->lockForUpdate()->findOrFail($id);
            abort_unless($claim->status === 'requested', 409);
            $data = $claim->payload;
            if ($decision === 'approved') {
                $this->available($makerId);
                $identity = Identity::where('active', true)->where('email', $data['email'])->lockForUpdate()->findOrFail($data['identity_id']);
                abort_if(strcasecmp($identity->email, $operator->email) === 0, 403);
                $entry = $this->entries()->where('subject_id', $makerId)->lockForUpdate()->firstOrFail();
                if (filled($data['website'] ?? null)) {
                    $entry->update(['payload' => [...$entry->payload, 'url' => $data['website']]]);
                }
                $maker->memberships()->create(['identity_id' => $identity->id, 'role' => 'owner', 'active' => true]);
                // Ownership is distinct from seller approval and checkout activation.
                $details = $maker->private_details ?? [];
                unset($details['directory_invitation_email']);
                $maker->update(['status' => 'pending', 'private_details' => $details]);
                $claims->where('subject_id', $makerId)->where('status', 'requested')->whereKeyNot($id)->update(['status' => 'superseded', 'actor_user_id' => $operator->id]);
            }
            $claim->update(['status' => $decision, 'actor_user_id' => $operator->id]);
            Audit::create(['actor_user_id' => $operator->id, 'identity_id' => $data['identity_id'], 'action' => 'tr.claim_'.$decision, 'subject_id' => $makerId, 'details' => ['claim' => $id]]);
        }, 3);
    }
}
