<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Maker;
use Illuminate\Support\Str;

/** Derive a storefront without publishing drafts or copying product URLs into the profile. */
final class ShopWindow
{
    public function __construct(private MakerProfile $profile) {}

    public function frame(Maker $maker, ?string $photo, bool $wide): array
    {
        $settings = $maker->private_details['public_profile']['banner'] ?? [];
        $style = config('marketplace-makers.'.$maker->slug.'.window', []);
        $line = $settings['line'] ?? $style['line'] ?? '';
        if (! $line && ! array_key_exists('line', $settings)) {
            $story = Str::squish($this->profile->biography($maker)['practice'] ?? $maker->story ?? '');
            $first = preg_split('/(?<=[.!?])\s+/u', $story, 2)[0];
            $line = mb_strlen($first) <= 76 ? $first : '';
        }

        return [
            'src' => $photo, 'wide' => $wide,
            'line' => $line, 'town' => $this->profile->biography($maker)['location'] ?? null,
            'side' => ($settings['side'] ?? '') === 'right' ? 'right' : 'left',
            'focus' => max(0, min(100, (int) ($settings['focus'] ?? $style['focus'] ?? 50))),
            'height' => max(0, min(100, (int) ($settings['height'] ?? 50))),
        ];
    }

    /** Owner-only preview. Gallery routes and unpublished photos never pass into the public renderer. */
    public function preview(Maker $maker): array
    {
        $id = $this->profile->coverPhotoId($maker);
        $features = $maker->status === 'approved' && MakerFeatures::visible($maker, null);
        $photo = $id ? route('marketplace.public.maker.photos.preview', [$maker->id, $id])
            : $this->profile->shopBanner($maker, (bool) $features);
        $wide = $photo && $photo !== $maker->image_url;
        if (! $wide) {
            $first = $maker->listings()->whereIn('status', ['draft', 'pending', 'approved'])
                ->whereNotNull('images')->orderByRaw("case when status = 'approved' then 0 else 1 end")
                ->orderBy('id')->limit(16)->get()->first(fn ($row) => ! empty($row->images[0]));
            $photo = $first?->editorImages()[0] ?? $photo;
        }

        return $this->frame($maker, $photo, $wide);
    }

    public function introduction(Maker $maker): string
    {
        $town = trim((string) $this->profile->biography($maker)['location']);
        $line = trim((string) ($this->profile->biography($maker)['practice'] ?? $maker->story));
        $opening = 'Hello'.($town ? ', '.$town : '').'! Welcome to '.$maker->name.'.';

        return implode("\n\n", array_filter([$opening, $line, 'What would you like to see at our next market?']));
    }
}
