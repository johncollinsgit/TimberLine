<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Audit;
use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\CommunityPhoto;
use App\Services\Marketplace\CommunityAuthors;
use App\Services\Marketplace\MarketplaceNotifications;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CommunityReviewController extends Controller
{
    public function index(Request $request)
    {
        $filter = $request->validate(['filter' => 'nullable|in:pending,reported,published'])['filter'] ?? 'pending';
        $entries = CommunityEntry::with('photo')
            ->when($filter === 'reported', fn ($q) => $q->whereNotNull('reported_at')->where('status', 'published'), fn ($q) => $q->where('status', $filter))
            ->latest('id')->paginate(20)->withQueryString();

        return view('marketplace.community.review', compact('entries', 'filter'));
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
                abort_unless($item->status === 'pending', 409);
                if ($action === 'approve') {
                    $owner = $item->identity()->where('active', true)->firstOrFail();
                    $key = match ($item->actor_kind) {
                        'customer' => 'customer', 'maker' => 'maker:'.$item->maker_id, 'market' => 'market:'.$item->market_id,
                    };
                    abort_unless($authors->choices($owner)->has($key), 409, 'The author no longer represents this page.');
                    abort_if($item->parent_id && ! CommunityEntry::visible()->whereKey($item->parent_id)->exists(), 409, 'The original post is unavailable.');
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
            }
            Audit::create(['actor_user_id' => $request->user()->id, 'action' => 'community.'.$action, 'subject_id' => $item->id]);
        });

        return back()->with('status', 'Moderation decision saved.');
    }
}
