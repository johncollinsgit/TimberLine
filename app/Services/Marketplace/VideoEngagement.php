<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\MakerVideo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class VideoEngagement
{
    // The callers supply already-authorized public films. Fetch totals for a
    // whole feed in two queries, including the viewer's own state, never names.
    public function summary(Collection $videos, ?Identity $viewer): array
    {
        if ($videos->isEmpty()) {
            return [];
        }
        $ids = $videos->pluck('id')->all();
        $likes = DB::table('marketplace_video_likes as likes')
            ->join('marketplace_identities as member', 'member.id', '=', 'likes.identity_id')
            ->where('member.active', true)->whereIn('video_id', $ids)
            ->groupBy('video_id', 'video_revision')
            ->selectRaw('video_id, video_revision, count(*) as total, max(case when identity_id = ? then 1 else 0 end) as mine', [$viewer?->id ?? 0])
            ->get()->keyBy(fn ($row) => $row->video_id.':'.$row->video_revision);
        $comments = CommunityEntry::published($ids)->forParticipant($viewer)->selectRaw('video_id, video_revision, count(*) as total')
            ->groupBy('video_id', 'video_revision')->get()->keyBy(fn ($row) => $row->video_id.':'.$row->video_revision);

        return $videos->mapWithKeys(function (MakerVideo $video) use ($likes, $comments, $viewer) {
            $key = $video->id.':'.$video->revision;
            $row = $likes->get($key);

            return [$video->id => [
                'likes' => (int) ($row->total ?? 0),
                'liked' => (bool) ($row->mine ?? false),
                'signedIn' => (bool) $viewer,
                'comments' => $video->commentsEnabled() ? (int) ($comments->get($key)->total ?? 0) : null,
            ]];
        })->all();
    }
}
