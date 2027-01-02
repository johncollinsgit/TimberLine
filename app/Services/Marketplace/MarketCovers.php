<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Market;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MarketCovers
{
    public const SIZES = ['card' => [680, 425], 'hero' => [1280, 600]];

    public function attach(Collection $markets): void
    {
        if ($markets->isEmpty()) {
            return;
        }
        $markets->loadMissing('source');
        $venues = $markets->map(fn ($m) => $m->source?->venue_slug)->filter()->unique();
        $names = $markets->pluck('name')->unique();
        $shared = Market::where('status', 'published')->whereNull('superseded_by_market_id')->whereNotNull('cover_photo')
            ->where('cover_photo->scope', 'market')
            ->where(fn ($q) => $q->whereIn('name', $names)->orWhereHas('source', fn ($source) => $source->whereIn('venue_slug', $venues)))
            ->with('source')->orderByDesc('updated_at')->orderByDesc('id')->get();
        foreach ($markets as $market) {
            $donor = $shared->first(fn ($other) => $this->sameMarket($market, $other));
            $market->setRelation('sharedCover', $donor);
        }
    }

    private function sameMarket(Market $event, Market $other): bool
    {
        if (! $event->source || ! $other->source) {
            return false;
        }

        return ($event->source->venue_slug && $event->source->venue_slug === $other->source->venue_slug
                && Str::before($event->source->source_key, ':') === Str::before($other->source->source_key, ':'))
            || ($event->name === $other->name && $event->address === $other->address
                && parse_url($event->source->source_url, PHP_URL_HOST) === parse_url($other->source->source_url, PHP_URL_HOST));
    }

    public function instagram(Market $market, bool $profile = false): ?array
    {
        if (array_key_exists('instagram', $market->cover_photo ?? [])) {
            return $market->cover_photo['instagram'];
        }
        $key = $market->source?->source_key;
        foreach (config('marketplace_event_instagram') as $post) {
            // A prior season's post can be available in the feed without headlining a new date.
            $events = $profile ? ($post['profile_events'] ?? $post['events']) : $post['events'];
            if (in_array($key, $events, true)) {
                return $post;
            }
        }

        return null;
    }

    public function display(Market $market, string $size): array
    {
        $owner = isset($market->cover_photo['version']) ? $market : null;
        $curated = config('marketplace_event_photos.'.$market->source?->source_key);
        if (! $owner && $curated) {
            return $curated;
        }
        if (! $owner && $market->image_url) {
            return ['src' => $market->image_url, 'alt' => $market->name, 'scope' => 'event'];
        }
        $owner ??= $market->relationLoaded('sharedCover') ? $market->getRelation('sharedCover') : null;
        if ($owner) {
            $cover = $owner->cover_photo;

            return ['src' => route('marketplace.public.event-cover', [$owner->id, $cover['version'], $size]),
                'alt' => $cover['alt'], 'credit' => $cover['credit'], 'source' => $cover['source'], 'scope' => $cover['scope']];
        }

        if ($market->source?->venue_slug === TravelersRest::VENUE) {
            return ['src' => '/images/marketplace/tr/pavilion.webp', 'alt' => 'Travelers Rest Farmers Market pavilion', 'scope' => 'venue'];
        }

        return config('marketplace_venue_photos')[$market->address]
            ?? ['src' => asset('images/marketplace/welcome/market.webp'), 'alt' => '', 'scope' => 'artwork'];
    }

    public function prepare(UploadedFile $photo, int $marketId, int $focusX, int $focusY): string
    {
        $path = $photo->getRealPath();
        [$width, $height] = getimagesize($path);
        if ($width * $height > 16000000 || ! function_exists('imagecreatefromstring')
            || ! ($original = @imagecreatefromstring(file_get_contents($path)))) {
            throw ValidationException::withMessages(['photo' => 'Choose a JPEG, PNG or WebP under 16 megapixels.']);
        }
        if (function_exists('exif_read_data') && $photo->getMimeType() === 'image/jpeg') {
            $orientation = (int) (@exif_read_data($path)['Orientation'] ?? 1);
            if (in_array($orientation, [2, 4, 5, 7], true)) {
                imageflip($original, IMG_FLIP_HORIZONTAL);
            }
            $angle = match ($orientation) {
                3, 4 => 180, 5, 8 => 90, 6, 7 => -90, default => 0
            };
            if ($angle) {
                $original = imagerotate($original, $angle, 0);
                [$width, $height] = [imagesx($original), imagesy($original)];
            }
        }
        $version = (string) Str::uuid();
        $prefix = $this->prefix($marketId, $version);
        $disk = Storage::disk('local');
        // Store original bytes on a private disk; public responses contain resized pixels only.
        try {
            abort_unless($disk->putFileAs($prefix, $photo, 'original'), 503, 'Photo storage is unavailable.');
            foreach (self::SIZES as $name => [$targetWidth, $targetHeight]) {
                $scale = min($width / $targetWidth, $height / $targetHeight);
                $cropWidth = max(1, (int) round($targetWidth * $scale));
                $cropHeight = max(1, (int) round($targetHeight * $scale));
                $target = imagecreatetruecolor($targetWidth, $targetHeight);
                imagefill($target, 0, 0, imagecolorallocate($target, 255, 255, 255));
                imagecopyresampled($target, $original, 0, 0, (int) round(($width - $cropWidth) * $focusX / 100),
                    (int) round(($height - $cropHeight) * $focusY / 100), $targetWidth, $targetHeight, $cropWidth, $cropHeight);
                ob_start();
                imagejpeg($target, null, 84);
                $bytes = ob_get_clean();
                abort_unless($disk->put($prefix.'/'.$name.'.jpg', $bytes), 503, 'Photo storage is unavailable.');
            }
        } catch (\Throwable $e) {
            $disk->deleteDirectory($prefix);
            throw $e;
        }

        return $version;
    }

    public function prefix(int $marketId, string $version): string
    {
        return 'marketplace/event-covers/'.$marketId.'/'.$version;
    }
}
