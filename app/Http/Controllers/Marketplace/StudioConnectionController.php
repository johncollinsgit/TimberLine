<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use App\Models\Marketplace\MakerVideoTag;
use App\Services\Marketplace\MakerVideoCaptions;
use App\Services\Marketplace\MakerVideoCatalog;
use App\Services\Marketplace\MakerVideoSales;
use App\Services\Marketplace\MarketplaceAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StudioConnectionController extends Controller
{
    public function grant(Request $request, int $id, MarketplaceAccess $access)
    {
        $access->maker($request, $id);
        abort_unless(MakerVideo::invited($id), 403);
        $revoke = $request->boolean('revoke');
        $key = $revoke ? null : bin2hex(random_bytes(32));
        DB::transaction(function () use ($access, $request, $id, $key) {
            $maker = Maker::where('status', 'approved')->lockForUpdate()->findOrFail($id);
            $details = $maker->private_details ?? [];
            if ($key) {
                $details['studio_grant'] = ['hash' => hash('sha256', $key), 'owner' => $access->identity($request)->id,
                    'submit_for_review' => $request->boolean('submit_for_review'),
                    'publish' => $maker->videoTrustVersion() && $request->boolean('publish')];
            } else {
                unset($details['studio_grant']);
            }
            $maker->forceFill(['private_details' => $details])->save();
        });

        return response()->view('marketplace.videos.connection', compact('key', 'id'))->header('Cache-Control', 'no-store');
    }

    public function account(Request $request, int $id, MakerVideoSales $sales)
    {
        $maker = $request->attributes->get('studio_maker');
        $published = MakerVideo::published()->where('maker_id', $id);
        $tags = MakerVideoTag::whereIn('video_id', (clone $published)->select('id'));
        $orders = $sales->summary($maker, (clone $tags)->pluck('id')->all());

        return response()->json(['id' => $maker->id, 'slug' => $maker->slug, 'liveEnabled' => app(\App\Services\Marketplace\MakerLiveStream::class)->configured(),
            'youtubeChannel' => app(\App\Services\Marketplace\MakerYouTubeLive::class)->channel($maker), 'name' => $maker->name,
            'canSubmitForReview' => $maker->private_details['studio_grant']['submit_for_review'] ?? false,
            'canPublishDirectly' => $maker->videoTrustVersion() && ! empty($maker->private_details['studio_grant']['publish']),
            'videos' => $published->count(), 'views' => (int) $published->sum('views'),
            'productClicks' => (int) $tags->sum('clicks'), 'orders' => $orders['orders']])->header('Cache-Control', 'no-store');
    }

    public function draft(Request $request, int $id, MarketplaceAccess $access, MakerVideoCatalog $catalog, MakerVideoCaptions $captions)
    {
        $request->validate(['source_upload_id' => 'required|uuid', 'source' => 'prohibited', 'source_sha256' => ['required', 'regex:/^[a-f0-9]{64}$/D']]);
        $request->validate(['delivery' => 'sometimes|required|in:draft,review,public']);
        $submit = $request->input('delivery') === 'review';
        $publish = $request->input('delivery') === 'public';
        $maker = $request->attributes->get('studio_maker');
        abort_if($submit && empty($maker->private_details['studio_grant']['submit_for_review']), 403);
        abort_if($publish && (! $maker->videoTrustVersion() || empty($maker->private_details['studio_grant']['publish'])), 403);
        $request->merge(['action' => $publish ? 'publish' : ($submit ? 'submit' : 'draft'), 'revision' => 0]);
        $response = app(MakerVideoController::class)->save($request, $id, $access, $catalog, $captions);
        $url = $response->getTargetUrl();

        $video = MakerVideo::where('maker_id', $id)->findOrFail((int) basename(parse_url($url, PHP_URL_PATH)));

        return response()->json(['id' => $video->id, 'editor' => $url, 'status' => $video->status]);
    }
}
