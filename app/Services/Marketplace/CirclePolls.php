<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\Identity;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CirclePolls
{
    public const HOURS = 48;

    public static function validate(Request $request, ?int $circleId): ?array
    {
        $data = $request->validate([
            'poll_options' => ['nullable', 'array', 'max:4', 'list'],
            'poll_options.*' => ['nullable', 'string', 'max:80'],
        ]);
        $choices = collect($data['poll_options'] ?? [])->map(fn ($text) => trim((string) $text))
            ->filter(fn ($text) => $text !== '')->values();
        if ($choices->isEmpty()) {
            return null;
        }
        if (! $circleId || ! $request->filled('body')) {
            throw ValidationException::withMessages(['poll_options' => 'Add a question to a Circle post.']);
        }
        if ($choices->count() < 2 || $choices->unique(fn ($text) => mb_strtolower($text))->count() !== $choices->count()) {
            throw ValidationException::withMessages(['poll_options' => 'Enter at least two different choices.']);
        }

        return $choices->all();
    }

    public static function attach(CommunityEntry $item, ?array $options): void
    {
        if ($options === null) {
            return;
        }
        abort_if($item->parent_id || ! DB::table('marketplace_circle_posts')
            ->where('entry_id', $item->id)->whereNull('poll_options')
            ->update(['poll_options' => json_encode($options, JSON_THROW_ON_ERROR)]), 409);
    }

    /** For moderation and idempotency checks on a previously authorized post. */
    public static function options(CommunityEntry $item): ?array
    {
        $json = DB::table('marketplace_circle_posts')->where('entry_id', $item->id)->value('poll_options');

        return $json ? json_decode($json, true, flags: JSON_THROW_ON_ERROR) : null;
    }

    /** Batch-load polls and bylines for the current page of already-visible entries. */
    public static function prepare(Collection $entries, ?Identity $viewer): void
    {
        $items = $entries->filter(fn ($entry) => $entry instanceof CommunityEntry && $entry->id && ! $entry->video_id);
        if ($items->isEmpty()) {
            return;
        }
        $roots = $items->map(fn ($item) => $item->parent_id ?: $item->id)->unique();
        $contexts = DB::table('marketplace_circle_posts as p')->join('marketplace_circles as c', 'c.id', '=', 'p.circle_id')
            ->whereIn('p.entry_id', $roots)
            ->whereIn('p.circle_id', app(MakerCircles::class)->readable($viewer)->select('id'))
            ->get(['p.entry_id', 'p.circle_id', 'p.poll_options', 'c.visibility', 'c.name', 'c.founder_identity_id'])->keyBy('entry_id');
        if ($contexts->isEmpty()) {
            return;
        }
        $people = CirclePeople::profiles($items->filter(fn ($entry) => $entry->linksToProfile &&
            $contexts->has($entry->parent_id ?: $entry->id))->pluck('identity_id'), $viewer);
        $ids = $contexts->whereNotNull('poll_options')->keys()->intersect($items->pluck('id'));
        $removed = $viewer && $ids->isNotEmpty() ? DB::table('marketplace_circle_members')
            ->whereIn('circle_id', $contexts->pluck('circle_id'))->where(['actor_kind' => 'person', 'actor_id' => $viewer->id, 'status' => 'removed'])
            ->pluck('circle_id')->flip() : collect();
        $counts = $mine = collect();
        if ($ids->isNotEmpty()) {
            // Re-check seats at read time. A removed member's vote must not be
            // distinguishable from no vote, including in a very small Circle.
            $votes = DB::table('marketplace_circle_votes as v')
                ->join('marketplace_circle_posts as p', 'p.entry_id', '=', 'v.entry_id')
                ->join('marketplace_circles as c', 'c.id', '=', 'p.circle_id')
                ->leftJoin('marketplace_circle_members as m', fn ($join) => $join
                    ->on('m.circle_id', '=', 'c.id')->on('m.actor_id', '=', 'v.identity_id')->where('m.actor_kind', 'person'))
                ->whereIn('v.entry_id', $ids)
                ->whereIn('v.identity_id', Identity::where('active', true)->select('id'))
                ->when($viewer, fn ($q) => $q->whereNotIn('v.identity_id', app(MakerCommunity::class)->blockedPeople($viewer)))
                ->where(fn ($q) => $q->where('m.status', 'member')
                    ->orWhere(fn ($q) => $q->where('c.visibility', 'public')
                        ->where(fn ($q) => $q->whereNull('m.status')->orWhere('m.status', '!=', 'removed'))));
            $counts = (clone $votes)->groupBy('v.entry_id', 'v.choice')
                ->selectRaw('v.entry_id, v.choice, count(*) as votes')->get()->groupBy('entry_id');
            if ($viewer) {
                $mine = $votes->where('v.identity_id', $viewer->id)->pluck('v.choice', 'v.entry_id');
            }
        }
        foreach ($items as $item) {
            $context = $contexts->get($item->parent_id ?: $item->id);
            if (! $context) {
                continue;
            }
            $item->setRelation('circleContext', $context);
            if ($item->linksToProfile && ($person = $people->get($item->identity_id)) && $person->public_name === $item->public_name) {
                $item->setRelation('circlePerson', $person);
            }
            if (! $context->poll_options || $item->parent_id || ! $item->published_at) {
                continue;
            }
            $results = $counts->get($item->id, collect())->pluck('votes', 'choice');
            $item->setRelation('circlePoll', [
                'removed' => $removed->has($context->circle_id),
                'options' => json_decode($context->poll_options, true, flags: JSON_THROW_ON_ERROR),
                'counts' => $results, 'total' => $results->sum(),
                'choice' => (int) $mine->get($item->id),
                'ends' => $item->published_at->copy()->addHours(self::HOURS),
            ]);
        }
    }

    /** A ballot belongs to a person. The same choice remains safe to retry. */
    public function vote(Identity $voter, int $entry, int $choice): CommunityEntry
    {
        DB::transaction(function () use ($voter, $entry, $choice) {
            $item = CommunityEntry::visible($voter)->forParticipant($voter)->whereNull('parent_id')->lockForUpdate()->findOrFail($entry);
            $circle = DB::table('marketplace_circle_posts')->where('entry_id', $entry)->whereNotNull('poll_options')->firstOrFail();
            abort_unless(app(MakerCircles::class)->canContribute($circle->circle_id, $voter), 403);
            abort_if(! $item->published_at || $item->published_at->copy()->addHours(self::HOURS)->isPast(), 409, 'Voting has closed.');
            if ($choice > count(json_decode($circle->poll_options, true, flags: JSON_THROW_ON_ERROR))) {
                throw ValidationException::withMessages(['choice' => 'Choose an option from this poll.']);
            }
            $key = ['entry_id' => $entry, 'identity_id' => $voter->id];
            $votes = DB::table('marketplace_circle_votes');
            if ($choice === 0) {
                $votes->where($key)->delete();
            } else {
                $votes->upsert([$key + ['choice' => $choice, 'created_at' => now(), 'updated_at' => now()]],
                    ['entry_id', 'identity_id'], ['choice', 'updated_at']);
            }
        }, 3);

        $post = CommunityEntry::forFeed($voter)->findOrFail($entry);
        abort_unless($post->relationLoaded('circlePoll'), 404);

        return $post;
    }
}
