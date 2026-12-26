<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\Identity;
use Illuminate\Database\Eloquent\Builder;

final class TopComment
{
    public static function thread(int $post, ?Identity $viewer = null): ?int
    {
        return self::winner(CommunityEntry::visible($viewer)->where('parent_id', $post)->whereNull('reply_to_id'), $viewer);
    }

    public static function video(int $video, int $revision, ?Identity $viewer = null): ?int
    {
        return self::winner(CommunityEntry::published($video, false)->where('video_revision', $revision)->whereNull('parent_id'), $viewer);
    }

    // Recompute against the published discussion so reports, blocks and withdrawals
    // never leave a stale award on a profile. Each identity has one vote per entry.
    private static function winner(Builder $comments, ?Identity $viewer): ?int
    {
        $eligible = static function ($votes) {
            $author = 'marketplace_community_entries.identity_id';
            $voter = 'marketplace_community_likes.identity_id';
            $votes->whereColumn($author, '<>', $voter)
                ->whereIn($voter, Identity::where('active', true)->select('id'))
                ->whereNotExists(fn ($blocks) => $blocks->selectRaw('1')->from('marketplace_friendships as f')
                    ->where('f.actor_kind', 'person')
                    ->where(fn ($q) => $q->where('f.low_blocked', true)->orWhere('f.high_blocked', true))
                    ->where(fn ($q) => $q
                        ->where(fn ($pair) => $pair->whereColumn('f.low_id', $author)->whereColumn('f.high_id', $voter))
                        ->orWhere(fn ($pair) => $pair->whereColumn('f.low_id', $voter)->whereColumn('f.high_id', $author))));
        };

        $winner = $comments->whereNull('reported_at')->select('id', 'identity_id')
            ->whereHas('likes', $eligible)->withCount(['likes as votes' => $eligible])
            ->orderByDesc('votes')->oldest('published_at')->oldest('id')->first();

        // A hidden winner leaves the badge empty rather than awarding a different person.
        return $viewer && $winner && VideoComments::blocked($viewer->id, $winner->identity_id) ? null : $winner?->id;
    }
}
