<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Maker;
use App\Services\Marketplace\MakerFeatures;
use App\Services\Marketplace\MarketplaceAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class MakerFeatureController extends Controller
{
    public function show(Request $request, string $slug, string $clip, MarketplaceAccess $access)
    {
        $maker = Maker::where('slug', $slug)->where('status', 'approved')->firstOrFail();
        $clips = MakerFeatures::products($maker, $access->identity($request));
        $item = $clips[$clip] ?? abort(404);
        abort_unless(isset($item['duration']), 404);

        return response()->view('marketplace.videos.feature', compact('maker', 'item', 'clips', 'clip'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function preview(Request $request, string $slug, string $clip, MarketplaceAccess $access)
    {
        $maker = Maker::where('slug', $slug)->where('status', 'approved')->firstOrFail();
        $identity = $access->identity($request);
        $item = MakerFeatures::products($maker, $identity)[$clip] ?? abort(404);
        if ($item['native']) {
            return redirect()->to($item['url'])->header('Cache-Control', 'private, no-store');
        }
        $isFollowing = $identity && DB::table('marketplace_maker_follows')->where(['maker_id' => $maker->id, 'identity_id' => $identity->id])->exists();

        return response()->view('marketplace.videos.product-preview', compact('maker', 'identity', 'isFollowing', 'item', 'clip'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function asset(Request $request, string $slug, string $name, MarketplaceAccess $access)
    {
        $maker = Maker::where('slug', $slug)->where('status', 'approved')->firstOrFail();
        $clips = MakerFeatures::visible($maker, $access->identity($request));
        $isArt = in_array($name, ['banner.webp', 'logo.webp'], true);
        abort_unless($clips && ($isArt || (preg_match('/^([a-z0-9-]+)\.(mp4|jpg|vtt)$/D', $name, $match) && isset($clips[$match[1]]['duration']))), 404);
        $type = match (pathinfo($name, PATHINFO_EXTENSION)) {
            'mp4' => 'video/mp4', 'jpg' => 'image/jpeg', 'webp' => 'image/webp', 'vtt' => 'text/vtt',
        };
        $disk = Storage::disk('marketplace_video');
        $key = MakerFeatures::folder($maker).'/'.$name;
        abort_unless($disk->exists($key), 404);
        $response = response()->file($disk->path($key), ['Content-Type' => $type, 'X-Content-Type-Options' => 'nosniff']);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response->setContentDisposition($request->boolean('download') ? 'attachment' : 'inline', $name);
    }

    public function visibility(Request $request, int $id, string $clip, MarketplaceAccess $access)
    {
        $request->validate(['visible' => 'required|boolean']);
        abort_if($request->attributes->has('studio_maker'), 403);
        DB::transaction(function () use ($request, $id, $clip, $access) {
            $owner = $access->identity($request) ?? abort(403);
            $maker = Maker::lockForUpdate()->findOrFail($id);
            abort_unless($maker->memberships()->where('identity_id', $owner->id)->where('active', true)
                ->where('role', 'owner')->lockForUpdate()->first(), 403);
            abort_unless(isset(MakerFeatures::available($maker)[$clip]), 404);
            $details = $maker->private_details ?? [];
            if ($request->boolean('visible')) {
                unset($details['hidden_features'][$clip]);
            } else {
                $details['hidden_features'][$clip] = true;
            }
            $maker->update(['private_details' => $details]);
            Audit::create(['subject_id' => $id, 'identity_id' => $owner->id, 'action' => 'shop.feature.visibility',
                'details' => ['clip' => $clip, 'visible' => $request->boolean('visible')]]);
        });

        return redirect()->route('marketplace.public.maker.videos', $id)->withFragment('features')
            ->with('status', $request->boolean('visible') ? 'Shown on your shop.' : 'Hidden from your shop.');
    }
}
