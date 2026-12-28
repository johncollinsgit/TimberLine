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
use App\Services\Marketplace\NightWatchAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CommunityReviewController extends Controller
{
    public function index(Request $request, NightWatchAccess $access)
    {
        $data = $request->validate(['filter' => 'nullable|in:pending,reported,published', 'case' => 'nullable|integer|min:1']);
        $filter = $data['filter'] ?? 'pending';
        $case = $data['case'] ?? null;
        $owner = $access->allows($request->user());
        $base = CommunityEntry::query()
            ->when($filter === 'reported', fn ($q) => $q->whereNotNull('reported_at')->where('status', 'published'), fn ($q) => $q->where('status', $filter));

        // Show the owner only case identifiers until a specific item is opened.
        $privateCases = null;
        if ($case) {
            abort_if($filter === 'published', 404);
            $base->forModeration($owner)->whereKey($case)
                ->when($filter === 'pending', fn ($rows) => $rows->whereNotNull('report_reason'));
        } else {
            if ($owner && $filter !== 'published') {
                $privateCases = (clone $base)->restrictedCircle()->forModeration()->oldest('id')
                    ->paginate(12, ['id'], 'case_page')->withQueryString();
            }
            $base->circleAccess(null);
        }
        $entries = $base->with(['photo', 'question' => fn ($question) => $question->visible()->with('photo')])
            ->latest('id')->paginate(20)->withQueryString();
        if ($case) {
            abort_if($entries->isEmpty(), 404);
            $this->recordAccess($request, $entries->first(), 'entry');

            return response()->view('marketplace.community.review', compact('entries', 'filter', 'case', 'privateCases'))
                ->header('Cache-Control', 'private, no-store');
        }

        $reports = CommunityReports::reviewable($owner)->whereNull('reviewed_at')->orderBy('id')
            ->paginate(12, ['*'], 'social_page')->withQueryString();
        foreach ($reports->where('target_kind', 'circle') as $report) {
            Audit::create(['actor_user_id' => $request->user()->id, 'action' => 'community.circle_report_opened',
                'subject_id' => $report->id, 'details' => ['reason' => 'member_report']]);
        }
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

        return response()->view('marketplace.community.review', compact('productReviews', 'profiles', 'entries', 'filter', 'reports', 'videos', 'businesses', 'privateCases', 'case'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function resolveReport(Request $request, int $report, CommunityReports $reports)
    {
        $data = $request->validate([
            'action' => 'nullable|in:review,dismiss,hide_video,hide_profile',
            'note' => 'required_if:action,hide_video,hide_profile|nullable|string|max:1000',
        ]);
        $reports->resolve($report, $request->user()->id, $data['action'] ?? 'review', $data['note'] ?? null, app(NightWatchAccess::class)->allows($request->user()));

        return back()->with('status', 'Report reviewed.');
    }

    private function recordAccess(Request $request, CommunityEntry $item, string $resource): void
    {
        Audit::create(['actor_user_id' => $request->user()->id, 'action' => 'community.case_opened', 'subject_id' => $item->id,
            'details' => ['resource' => $resource, 'reason' => $item->reported_at ? 'member_report' : 'safety_flag']]);
    }

    public function photo(Request $request, int $entry, NightWatchAccess $access)
    {
        $item = CommunityEntry::forModeration($access->allows($request->user()))->findOrFail($entry);
        $photo = CommunityPhoto::findOrFail($entry);
        if ($item->reported_at || ($item->status === 'pending' && $item->report_reason)) {
            $this->recordAccess($request, $item, 'photo');
        }

        return response(base64_decode($photo->jpeg), 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function decide(Request $request, int $entry, CommunityPublishing $publishing, MarketplaceNotifications $notifications)
    {
        $action = $request->validate(['action' => 'required|in:approve,reject,hide,dismiss,feature,unfeature'])['action'];
        $privateFilter = DB::transaction(function () use ($request, $entry, $action, $publishing, $notifications): ?string {
            $item = CommunityEntry::forModeration(app(NightWatchAccess::class)->allows($request->user()))->lockForUpdate()->findOrFail($entry);
            $private = CommunityEntry::restrictedCircle()->whereKey($entry)->exists();
            $filter = $item->reported_at ? 'reported' : 'pending';
            if (in_array($action, ['approve', 'reject'], true)) {
                abort_unless($request->integer('story_version') === ($item->story_context['version'] ?? 0), 409,
                    'The author edited this post. Refresh to review the latest version.');
                abort_unless($item->status === 'pending', 409);
                if ($action === 'approve') {
                    $publishing->publish($item, $request->user()->id);
                } else {
                    $item->update(['status' => 'rejected', 'published_at' => null, 'reviewed_by' => $request->user()->id, 'report_reason' => null]);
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

            return $private || $request->boolean('from_case') ? $filter : null;
        });

        return ($privateFilter ? redirect()->route('marketplace.operator.community', ['filter' => $privateFilter]) : back())
            ->with('status', 'Moderation decision saved.');
    }
}
