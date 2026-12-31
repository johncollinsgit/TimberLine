<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Optional files from the marketplace team. A delivery is never a maker post. */
final class MakerStudioKit
{
    private function __construct(
        public readonly string $folder,
        public readonly array $clips,
        public readonly string $domain,
        public readonly array $copy,
        public readonly ?string $introduction,
    ) {}

    public static function folder(Maker $maker, Identity $owner): string
    {
        return 'studio-kits/'.$maker->getKey().'/'.hash('sha256', $maker->slug.'|'.$owner->getKey());
    }

    public static function forOwner(Request $request, Maker $maker): ?self
    {
        if ($maker->status !== 'approved' || $request->attributes->has('studio_maker')
            || ! ($owner = app(MarketplaceAccess::class)->identity($request))) {
            return null;
        }
        $folder = self::folder($maker, $owner);
        $disk = Storage::disk('marketplace_video');
        $file = $folder.'/kit.json';
        if (! $disk->exists($file) || ! MakerVideo::invited($maker->id)
            || ! $maker->memberships()->where('identity_id', $owner->id)->where('active', true)->where('role', 'owner')->exists()) {
            return null;
        }
        $kit = json_decode($disk->get($file), true);
        $clips = [];
        foreach (array_slice((array) ($kit['clips'] ?? []), 0, 3) as $index => $clip) {
            $slot = count($clips) + 1;
            if ($index !== $slot - 1 || ! is_string($clip['title'] ?? null)
                || ! is_string($clip['description'] ?? null) || ! isset(MakerVideo::THEMES[$clip['theme'] ?? ''])
                || ! preg_match('/^[a-f0-9]{64}$/D', $clip['sha256'] ?? '')
                || ! $disk->exists($folder."/clip-$slot.mp4") || ! $disk->exists($folder."/clip-$slot.jpg")
                || ! $disk->exists($folder."/clip-$slot.vtt")) {
                return null;
            }
            $clips[$slot] = $clip;
        }

        $introduction = is_string($kit['introduction'] ?? null) ? mb_substr(trim($kit['introduction']), 0, 3000) : null;

        return $clips ? new self($folder, $clips, (string) ($kit['domain'] ?? ''), (array) ($kit['copy'] ?? []), $introduction) : null;
    }

    public function reviewed(array $source, array $selected): array
    {
        $host = strtolower((string) parse_url($source['url'] ?? '', PHP_URL_HOST));
        if (($source['type'] ?? '') !== 'website' || $this->domain === '' || ! in_array($host, [$this->domain, 'www.'.$this->domain], true)) {
            return $source;
        }
        foreach ($this->copy as $edit) {
            if (! in_array($edit['key'], $selected, true)) {
                continue;
            }
            foreach ($source['items'] as $i => $item) {
                if ($item['key'] === $edit['key'] && $item['title'] === $edit['title']
                    && hash_equals($edit['original'], hash('sha256', $item['description'] ?? ''))) {
                    $source['items'][$i]['description'] = $edit['description'];
                }
            }
        }

        return $source;
    }

    public function asset(string $name): string
    {
        abort_unless(in_array($name, ['banner.png', 'logo.jpg', 'phone.jpg', 'desktop.jpg'], true)
            || (preg_match('/^clip-([1-3])\.(mp4|jpg|vtt)$/D', $name, $match) && isset($this->clips[$match[1]])), 404);
        $disk = Storage::disk('marketplace_video');
        $key = $this->folder.'/'.$name;
        abort_unless($disk->exists($key), 404);

        return $disk->path($key);
    }
}
