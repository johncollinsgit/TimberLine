<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use App\Models\Marketplace\Market;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class VideoStudioOptions
{
    public function taggableMarkets(?int $id = null): Collection
    {
        $markets = Market::where('status', 'published')->whereNull('superseded_by_market_id')
            ->when($id !== null, fn ($query) => $query->whereKey($id))
            ->orderByDesc('starts_at')->get();
        app(MarketNotices::class)->attach($markets);

        return $markets->reject->hasCancellationNotice;
    }

    public function read(Request $request, Maker $maker, bool $submit): array
    {
        $data = $request->validate([
            'visibility' => 'nullable|in:public,unlisted',
            'timing' => 'nullable|in:now,schedule',
            'publish_at' => 'exclude_unless:timing,schedule|required|date_format:Y-m-d\TH:i',
            'market_id' => 'nullable|integer|min:1',
            'playlist' => 'nullable|string|max:80', 'keywords' => 'nullable|string|max:500',
            'recorded_on' => 'nullable|date_format:Y-m-d', 'location' => 'nullable|string|max:100',
            'language' => 'nullable|in:en,es,fr,de,pt,it,other',
            'comments' => 'nullable|boolean', 'children' => 'nullable|boolean', 'paid' => 'nullable|boolean', 'altered' => 'nullable|boolean',
            'related' => 'nullable|integer|min:1',
            'cover' => 'nullable|file|mimes:jpg,jpeg,png,webp|max:750|dimensions:min_width=120,min_height=90,max_width=4096,max_height=4096',
            'remove_cover' => 'nullable|boolean',
        ]);
        if (isset($data['market_id']) && $this->taggableMarkets((int) $data['market_id'])->isEmpty()) {
            throw ValidationException::withMessages(['market_id' => 'This market is unavailable. Change or remove the tag.']);
        }
        $publish = null;
        if (isset($data['publish_at'])) {
            $publish = Carbon::createFromFormat('!Y-m-d\TH:i', $data['publish_at'], config('marketplace.timezone'));
            if ($publish->format('Y-m-d\TH:i') !== $data['publish_at'] || ($submit && ! $publish->isFuture()) || $publish->year > 2037) {
                throw ValidationException::withMessages(['publish_at' => 'Choose a valid future time in the market time zone, before 2038.']);
            }
        }
        if (! empty($data['related']) && ! MakerVideo::published()->where('maker_id', $maker->id)
            ->whereKeyNot((int) $request->route('videoId'))->whereKey($data['related'])->exists()) {
            throw ValidationException::withMessages(['related' => 'Choose a different public video from your own shop.']);
        }

        return [
            'visibility' => $data['visibility'] ?? 'public', 'scheduled_at' => $publish?->utc()->toIso8601String(),
            'market_id' => $request->integer('market_id') ?: null,
            'playlist' => $data['playlist'] ?? null, 'keywords' => $data['keywords'] ?? null,
            'recorded_on' => $data['recorded_on'] ?? null, 'location' => $data['location'] ?? null,
            'language' => $data['language'] ?? 'en', 'comments' => $request->boolean('comments', true),
            'children' => $request->boolean('children'), 'paid' => $request->boolean('paid'), 'altered' => $request->boolean('altered'),
            'related' => $request->integer('related') ?: null,
        ];
    }

    public function thumbnail(Request $request, Maker $maker): ?string
    {
        if (! $request->hasFile('cover')) {
            return null;
        }
        $image = @imagecreatefromstring($request->file('cover')->get());
        if (! $image) {
            throw ValidationException::withMessages(['cover' => 'Choose a readable JPG, PNG or WebP image.']);
        }
        $width = min(1280, imagesx($image));
        $height = max(1, (int) round($width * imagesy($image) / imagesx($image)));
        $out = imagecreatetruecolor($width, $height);
        imagecopyresampled($out, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));
        ob_start();
        try {
            imagejpeg($out, null, 88);
            $bytes = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        $path = 'covers/'.$maker->id.'/'.Str::uuid().'.jpg';
        if (! $bytes || ! Storage::disk('marketplace_video')->put($path, $bytes)) {
            throw ValidationException::withMessages(['cover' => 'Could not save the thumbnail.']);
        }

        return $path;
    }
}
