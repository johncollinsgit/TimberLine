<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\MakerVideo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class StoryDiscussions
{
    /** Only feed cards, never the video embedded in a Community post. Each owns its discussion. */
    public function previews(Collection $cards, ?Identity $viewer): Collection
    {
        $posts = $cards->where('kind', 'community')->pluck('record')->whereNull('reported_at')->pluck('id');
        $films = $cards->where('kind', 'video')->pluck('record')
            ->filter(fn (MakerVideo $film) => $film->commentsEnabled() && $film->isPlayable())->keyBy('id');
        $previews = collect();
        $visible = CommunityEntry::forParticipant($viewer)->select('id', 'parent_id', 'video_id', 'video_revision', 'public_name', 'body');

        if ($posts->isNotEmpty()) {
            $comments = CommunityEntry::visible()->whereIn('parent_id', $posts)->whereNull('reply_to_id')
                ->whereNotIn('parent_id', DB::table('marketplace_circle_posts')->select('entry_id'));
            foreach ((clone $visible)->whereIn('id', TopComment::leaders($comments))->with('photo')->get() as $comment) {
                $previews->put('community-'.$comment->parent_id, $comment);
            }
        }
        if ($films->isNotEmpty()) {
            $comments = VideoComments::visible()->whereIn('video_id', $films->keys())->whereNull('parent_id')
                ->when($viewer, fn ($q) => $q->whereHas('video', fn ($v) => $v->withoutBlockedShops($viewer)));
            foreach ($visible->whereIn('id', TopComment::leaders($comments))->get() as $comment) {
                if ($films->get($comment->video_id)?->revision === $comment->video_revision) {
                    $previews->put('video-'.$comment->video_id, $comment);
                }
            }
        }

        return $previews;
    }
}
