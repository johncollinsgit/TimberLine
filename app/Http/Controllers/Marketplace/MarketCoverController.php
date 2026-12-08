<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Services\Marketplace\MarketCovers;
use App\Services\Marketplace\MarketplaceAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class MarketCoverController extends Controller
{
    public function update(Request $request, int $marketId, MarketplaceAccess $access, MarketCovers $covers)
    {
        $identity = $access->identity($request);
        abort_unless($identity, 403);
        $assignment = fn () => $this->assignment($identity->id, $marketId);
        abort_unless($assignment()->exists(), 403);
        $remove = $request->boolean('remove');
        $data = $remove ? [] : $request->validate([
            'photo' => 'required|file|mimes:jpg,jpeg,png,webp|max:6144|dimensions:max_width=7000,max_height=7000',
            'alt' => 'required|string|max:200', 'credit' => 'required|string|max:160', 'source' => 'required|url:https|max:1000',
            'permission' => 'accepted', 'scope' => 'required|in:event,market',
            'focus_x' => 'required|integer|between:0,100', 'focus_y' => 'required|integer|between:0,100',
        ]);
        $version = $remove ? null : $covers->prepare($request->file('photo'), $marketId, $data['focus_x'], $data['focus_y']);
        try {
            $oldVersion = DB::transaction(function () use ($assignment, $marketId, $identity, $version, $data): ?string {
                $assignment()->lockForUpdate()->firstOrFail();
                $market = Market::whereNull('superseded_by_market_id')->lockForUpdate()->findOrFail($marketId);
                $old = $market->cover_photo['version'] ?? null;
                $cover = Arr::only($market->cover_photo ?? [], ['instagram']);
                $cover += $version ? [
                    'version' => $version, 'alt' => $data['alt'], 'credit' => $data['credit'], 'source' => $data['source'],
                    'scope' => $data['scope'], 'focus_x' => $data['focus_x'], 'focus_y' => $data['focus_y'],
                    'granted_by' => $identity->id, 'granted_at' => now()->toIso8601String(),
                ] : [];
                $market->update(['cover_photo' => $cover ?: null]);
                Audit::create(['identity_id' => $identity->id, 'action' => $version ? 'market.cover_uploaded' : 'market.cover_removed',
                    'subject_id' => $marketId, 'details' => ['version' => $version]]);

                return $old;
            });
        } catch (\Throwable $e) {
            if ($version) {
                Storage::disk('local')->deleteDirectory($covers->prefix($marketId, $version));
            }
            throw $e;
        }
        if ($oldVersion) {
            Storage::disk('local')->deleteDirectory($covers->prefix($marketId, $oldVersion));
        }

        return back()->with('status', $version ? 'Market photo updated.' : 'Market photo removed.');
    }

    public function instagram(Request $request, int $marketId, MarketplaceAccess $access)
    {
        $identity = $access->identity($request);
        abort_unless($identity && $this->assignment($identity->id, $marketId)->exists(), 403);
        $post = null;
        if (! $request->boolean('remove')) {
            $data = $request->validate([
                'permalink' => ['required', 'string', 'max:1000', 'regex:~\Ahttps://(?:www\.)?instagram\.com/(p|reel)/[A-Za-z0-9_-]{1,32}/?(?:\?[^\s#]*)?\z~iD'],
                'handle' => ['required', 'string', 'regex:/^@?[a-z0-9._]{1,30}$/iD'], 'title' => 'required|string|max:120', 'official' => 'accepted',
            ]);
            [$type, $code] = explode('/', trim(parse_url($data['permalink'], PHP_URL_PATH), '/'));
            $post = ['type' => strtolower($type), 'post' => $code, 'handle' => ltrim($data['handle'], '@'), 'title' => $data['title'],
                'granted_by' => $identity->id, 'granted_at' => now()->toIso8601String()];
        }
        DB::transaction(function () use ($marketId, $identity, $post): void {
            $this->assignment($identity->id, $marketId)->lockForUpdate()->firstOrFail();
            $market = Market::whereNull('superseded_by_market_id')->lockForUpdate()->findOrFail($marketId);
            $market->update(['cover_photo' => [...($market->cover_photo ?? []), 'instagram' => $post]]);
            Audit::create(['identity_id' => $identity->id, 'action' => $post ? 'market.instagram_updated' : 'market.instagram_removed',
                'subject_id' => $marketId, 'details' => ['post' => $post['post'] ?? null]]);
        });

        return back()->with('status', $post ? 'Instagram post updated.' : 'Instagram post removed.');
    }

    private function assignment(int $identityId, int $marketId): Builder
    {
        return MarketOrganizer::where(['identity_id' => $identityId, 'market_id' => $marketId, 'status' => 'approved']);
    }

    public function show(int $marketId, string $version, string $size, MarketCovers $covers)
    {
        $market = Market::where('status', 'published')->whereNull('superseded_by_market_id')->findOrFail($marketId, ['cover_photo']);
        abort_unless(($market->cover_photo['version'] ?? null) === $version && isset(MarketCovers::SIZES[$size]), 404);
        $disk = Storage::disk('local');
        $file = $covers->prefix($marketId, $version).'/'.$size.'.jpg';
        abort_unless($disk->exists($file), 404);

        return $disk->response($file, null, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'no-cache', 'X-Content-Type-Options' => 'nosniff']);
    }
}
