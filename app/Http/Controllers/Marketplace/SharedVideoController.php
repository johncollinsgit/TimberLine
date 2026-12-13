<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\MakerVideo;
use Illuminate\Support\Facades\Storage;

class SharedVideoController extends Controller
{
    public function __invoke(int $videoId, string $key, ?string $asset = null)
    {
        $video = MakerVideo::with('maker')->where('status', 'unlisted')->where('publish_at', '<=', now())
            ->whereNotNull('render_path')->where('source_type', '!=', MakerVideo::YOUTUBE)
            ->whereHas('maker', fn ($maker) => $maker->where('status', 'approved'))->findOrFail($videoId);
        abort_unless($video->releaseStatus() === 'unlisted' && hash_equals($video->shareKey(), $key), 404);
        $headers = ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag' => 'noindex, nofollow, noarchive', 'X-Content-Type-Options' => 'nosniff'];
        if (! $asset) {
            return response()->view('marketplace.videos.shared', compact('video', 'key'), 200, $headers);
        }
        if ($asset === 'captions') {
            abort_unless($video->captions, 404);

            return response($video->captions, 200, ['Content-Type' => 'text/vtt; charset=UTF-8', ...$headers]);
        }
        $path = $video->render_path.($asset === 'poster' ? '.jpg' : '');
        $disk = Storage::disk('marketplace_video');
        abort_unless($disk->exists($path), 404);

        return response()->file($disk->path($path), ['Content-Type' => $asset === 'poster' ? 'image/jpeg' : 'video/mp4', ...$headers]);
    }
}
