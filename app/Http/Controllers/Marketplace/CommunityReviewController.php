<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Audit;
use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\CommunityPhoto;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use App\Models\Marketplace\ProductReview;
use App\Services\Marketplace\CommunityPublishing;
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

    public function decide(Request $request, int $entry, CommunityPublishing $publishing, MarketplaceNotifications $notifications)
    {
        $action = $request->validate(['action' => 'required|in:approve,reject,hide,dismiss,feature,unfeature'])['action'];
        DB::transaction(function () use ($request, $entry, $action, $publishing, $notifications): void {
            $item = CommunityEntry::lockForUpdate()->findOrFail($entry);
            if (in_array($action, ['approve', 'reject'], true)) {
                abort_unless($request->integer('story_version') === ($item->story_context['version'] ?? 0), 409,
                    'The author edited this post. Refresh to review the latest version.');
                abort_unless($item->status === 'pending', 409);
                if ($action === 'approve') {
                    $publishing->publish($item, $request->user()->id);
                } else {
                    $item->update(['status' => 'rejected', 'published_at' => null, 'reviewed_by' => $request->user()->id]);
                }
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
            if (in_array($action, ['reject', 'hide'], true)) {
                $notifications->communityReviewed($item);
            }
            Audit::create(['actor_user_id' => $request->user()->id, 'action' => 'community.'.$action, 'subject_id' => $item->id]);
        });

        return back()->with('status', 'Moderation decision saved.');
    }
}
