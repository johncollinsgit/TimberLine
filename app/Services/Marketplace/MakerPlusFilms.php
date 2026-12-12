<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\MarketOrganizer;
use Illuminate\Support\Facades\Storage;

class MakerPlusFilms
{
    public const TYPES = [
        'video' => ['mp4', 'video/mp4'],
        'poster' => ['jpg', 'image/jpeg'],
        'captions' => ['vtt', 'text/vtt; charset=utf-8'],
    ];

    public function organizes(Identity $identity): bool
    {
        return MarketOrganizer::where('identity_id', $identity->id)->where('status', 'approved')
            ->whereHas('market', fn ($q) => $q->where('status', 'published')
                ->whereNull('superseded_by_market_id')->where('ends_at', '>', now()))->exists();
    }

    public function path(string $file): string
    {
        return Storage::disk('marketplace_video')->path('maker-plus/'.$file);
    }

    /** The manifest is the release marker. Never expose a partial upload or trust paths from it. */
    public function catalog(): array
    {
        $manifest = $this->path('catalog.json');
        if (! is_file($manifest) || is_link($manifest) || filesize($manifest) > 256 * 1024) {
            return [];
        }

        $rows = json_decode((string) @file_get_contents($manifest), true, 8);
        if (! is_array($rows) || ! array_is_list($rows) || count($rows) !== 20) {
            return [];
        }

        $films = [];
        foreach ($rows as $row) {
            $id = $row['id'] ?? null;
            $duration = $row['duration'] ?? null;
            if (! is_int($id) || $id < 91 || $id > 110 || isset($films[$id])
                || ! is_string($row['title'] ?? null) || blank($row['title']) || ! is_string($row['caption'] ?? null)
                || (! is_float($duration) && ! is_int($duration)) || ! is_finite($duration) || $duration <= 0) {
                return [];
            }
            foreach (self::TYPES as [$extension]) {
                $path = $this->path($id.'.'.$extension);
                if (is_link($path) || ! is_file($path) || ! is_readable($path) || ! filesize($path)) {
                    return [];
                }
            }
            $films[$id] = $row;
        }

        return $films;
    }
}
