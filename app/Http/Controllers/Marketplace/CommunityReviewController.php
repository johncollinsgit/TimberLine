<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Audit;
use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\CommunityPhoto;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use App\Models\Marketplace\ProductReview;
use App\Services\Marketplace\CommunityAuthors;
use App\Services\Marketplace\CommunityReports;
use App\Services\Marketplace\MarketplaceNotifications;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CommunityReviewController extends Controller
{
    public function index(Request $request)
    {
        $filter = $request->validate(['filter' => 'nullable|in:pending,reported,published'])['filter'] ?? 'pending';
        $entries = CommunityEntry::with(['photo', 'question' => fn ($question) => $question->visible()->with('photo')])
            ->when($filter === 'reported', fn ($q) => $q->whereNotNull('reported_at')->where('status', 'published'), fn ($q) => $q->where('status', $filter))
            ->latest('id')->paginate(20)->withQueryString();

        $reports = DB::table('marketplace_social_reports')->whereNull('reviewed_at')->orderBy('id')
            ->paginate(12, ['*'], 'social_page')->withQueryString();
        $videos = MakerVideo::published()->whereIn('id', $reports->where('target_kind', 'video')->pluck('target_id'))
            ->get(['id', 'title', 'revision'])->keyBy('id');
        $businesses = Maker::whereIn('id', $reports->where('target_kind', 'maker')->pluck('target_id'))
            ->get(['id', 'slug', 'name', 'status'])->keyBy('id');

        $profiles = DB::table('marketplace_social_people')->where('discoverable', true)
            ->whereIn('identity_id', $reports->where('target_kind', 'person')->pluck('target_id'))
            ->pluck('profile_revision', 'identity_id');

        $productReviews = config('marketplace.product_reviews') ? ProductReview::with([
            'listing.maker', 'latestDecision', 'reports' => fn ($q) => $q->whereNull('resolved_at'),
        ])->when($filter === 'reported', fn ($q) => $q->where('status', 'published')
            ->whereHas('reports', fn ($reports) => $reports->whereNull('resolved_at')), fn ($q) => $q->where('status', $filter))
            ->oldest('id')->paginate(12, ['*'], 'product_page')->withQueryString() : null;

        return view('marketplace.community.review', compact('productReviews', 'profiles', 'entries', 'filter', 'reports', 'videos', 'businesses'));
    }

    public function resolveReport(Request $request, int $report, CommunityReports $reports)
    {
        $data = $request->validate([
            'action' => 'nullable|in:review,dismiss,hide_video,hide_profile',
            'note' => 'required_if:action,hide_video,hide_profile|nullable|string|max:1000',
        ]);
        $reports->resolve($report, $request->user()->id, $data['action'] ?? 'review', $data['note'] ?? null);

        return back()->with('status', 'Report reviewed.');
    }

    public function photo(int $entry)
    {
        $photo = CommunityPhoto::findOrFail($entry);

        return response(base64_decode($photo->jpeg), 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function decide(Request $request, int $entry, CommunityAuthors $authors, MarketplaceNotifications $notifications)
    {
        $action = $request->validate(['action' => 'required|in:approve,reject,hide,dismiss,feature,unfeature'])['action'];
        DB::transaction(function () use ($request, $entry, $action, $authors, $notifications): void {
            $item = CommunityEntry::lockForUpdate()->findOrFail($entry);
            if (in_array($action, ['approve', 'reject'], true)) {
                abort_unless($request->integer('story_version') === ($item->story_context['version'] ?? 0), 409,
                    'The author edited this post. Refresh to review the latest version.');
                abort_unless($item->status === 'pending', 409);
                if ($action === 'approve') {
                    app(\App\Services\Marketplace\StudioStories::class)->check($item);
                    if ($item->video_id !== null) {
                        abort_unless($item->video()->published()->where('revision', $item->video_revision)->exists(), 409, 'This video edition is no longer public.');
                    }
                    $owner = $item->identity()->where('active', true)->firstOrFail();
                    $key = match ($item->actor_kind) {
                        'customer' => 'customer', 'maker' => 'maker:'.$item->maker_id, 'market' => 'market:'.$item->market_id,
                    };
                    abort_unless($authors->choices($owner)->has($key), 409, 'The author no longer represents this page.');
                    $circlePost = DB::table('marketplace_circle_posts')->where('entry_id', $item->id)->first();
                    if ($circlePost) {
                        $groups = app(\App\Services\Marketplace\MakerCircles::class);
                        abort_unless($groups->circles()->where('id', $circlePost->circle_id)->exists()
                            && $groups->seat($circlePost->circle_id, $item->actor_kind === 'customer' ? 'person' : 'maker', $item->maker_id ?? $item->identity_id)->where('status', 'member')->exists(), 409, 'The author is no longer a circle member.');
                        if ($item->actor_kind === 'customer') {
                            abort_unless(app(\App\Services\Marketplace\MakerCommunity::class)->names('person', [$item->identity_id])->isNotEmpty(), 409, 'The community profile is no longer public.');
                        }
                    }
                    if ($item->parent_id && $item->video_id) {
                        $parent = CommunityEntry::published($item->video_id)->whereNull('parent_id')->find($item->parent_id);
                        abort_if(! $parent || ! $item->video->commentsEnabled() ||
                            \App\Services\Marketplace\VideoComments::blocked($item->identity_id, $parent->identity_id), 409);
                    } elseif ($item->parent_id) {
                        $parent = CommunityEntry::visible()->whereNull('parent_id')->find($item->parent_id);
                        abort_if(! $parent || \App\Services\Marketplace\VideoComments::blocked($item->identity_id, $parent->identity_id),
                            409, 'The original post is unavailable.');
                        if ($item->reply_to_id) {
                            abort_unless(CommunityEntry::visible()->forParticipant($owner)
                                ->where('parent_id', $item->parent_id)->whereNull('reply_to_id')
                                ->lockForUpdate()->find($item->reply_to_id), 409, 'The comment is unavailable.');
                        }
                    }
                }
                $item->update(['status' => $action === 'approve' ? 'published' : 'rejected', 'published_at' => $action === 'approve' ? now() : null, 'reviewed_by' => $request->user()->id]);
            } elseif ($action === 'hide' || $action === 'dismiss') {
                abort_unless($item->status === 'published', 409);
                if ($action === 'hide') {
                    $item->status = 'hidden';
                    $item->photo()->update(['featured_at' => null]);
                } else {
                    abort_unless($item->reported_at, 409);
                }
                $item->fill(['reported_at' => null, 'report_reason' => null, 'reviewed_by' => $request->user()->id])->save();
            } else {
                abort_unless(CommunityEntry::visible()->whereKey($item->id)->exists(), 409);
                $photo = $item->photo()->lockForUpdate()->firstOrFail();
                abort_if($action === 'feature' && ! $photo->feature_consented_at, 409, 'The owner has not granted permission to feature this photo.');
                $photo->update(['featured_at' => $action === 'feature' ? ($photo->featured_at ?? now()) : null]);
            }
            if (in_array($action, ['approve', 'reject', 'hide'], true)) {
                $notifications->communityReviewed($item);
                if ($action === 'approve') {
                    $recommendation = DB::table('marketplace_circle_posts')->where('entry_id', $item->id)->whereNotNull('recommended_maker_id')->first();
                    if ($recommendation) {
                        app(\App\Services\Marketplace\MakerCommunity::class)->notify('maker', $recommendation->recommended_maker_id, 'recommendation', (string) $item->id, $item->id, 'A circle member recommended your shop.');
                    }
                }
            }
            Audit::create(['actor_user_id' => $request->user()->id, 'action' => 'community.'.$action, 'subject_id' => $item->id]);
        });

        return back()->with('status', 'Moderation decision saved.');
    }
}
