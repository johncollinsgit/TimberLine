<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use App\Models\Marketplace\Market;
use App\Services\Marketplace\MarketCovers;
use App\Services\Marketplace\PublicDiscovery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class GuestBrowseController extends Controller
{
    public function __construct(private PublicDiscovery $discovery) {}

    public function __invoke(Request $request): JsonResponse
    {
        $input = $request->validate([
            'section' => 'nullable|in:makers,products,markets,videos', 'q' => 'nullable|string|max:100',
            'page' => 'nullable|integer|between:1,1000', 'format' => 'nullable|in:short,long',
        ]);
        $section = $input['section'] ?? 'makers';
        $term = trim($input['q'] ?? '');
        $page = (int) ($input['page'] ?? 1);
        [$items, $more] = match ($section) {
            'makers' => $this->makers($term, $page),
            'products' => $this->products($term, $page),
            'markets' => $this->markets($term, $page),
            'videos' => $this->videos($term, $page, $input['format'] ?? null),
        };

        return response()->json(['version' => 1, 'section' => $section, 'page' => $page,
            'next' => $more && $page < 1000 ? $page + 1 : null, 'items' => $items->values()]);
    }

    private function makers(string $term, int $page): array
    {
        $rows = $this->discovery->makers($term, $page);

        return [$rows->getCollection()->map(fn (Maker $maker) => [
            'id' => 'maker-'.$maker->id, 'title' => $maker->name, 'subtitle' => (string) $maker->city,
            'detail' => Str::limit(strip_tags((string) $maker->story), 450),
            'image' => $this->image($maker->avatarUrl()), 'path' => route('marketplace.public.maker', $maker->slug, false),
        ]), $rows->hasMorePages()];
    }

    private function markets(string $term, int $page): array
    {
        $rows = $this->discovery->markets($term, $page);
        $covers = app(MarketCovers::class);

        return [$rows->getCollection()->map(fn (Market $market) => [
            'id' => 'market-'.$market->id, 'title' => $market->name, 'subtitle' => $market->dateLabel(),
            'detail' => (string) $market->address, 'image' => $this->image($covers->display($market, 'card')['src']),
            'path' => route('marketplace.public.markets.show', $market->slug, false),
            'latitude' => is_numeric($market->source?->latitude) ? (float) $market->source->latitude : null,
            'longitude' => is_numeric($market->source?->longitude) ? (float) $market->source->longitude : null,
        ]), $rows->hasMorePages()];
    }

    private function products(string $term, int $page): array
    {
        [$rows, $store, $editorial] = $this->discovery->products($term, $page);
        $items = $rows->getCollection()->map(fn (Listing $listing) => [
            'id' => 'listing-'.$listing->id, 'title' => $listing->title, 'subtitle' => $listing->maker->name,
            'priceCents' => $listing->price_cents, 'image' => $this->image($listing->images[0] ?? null),
            'path' => route('marketplace.public.product', $listing->slug, false),
        ]);

        // Keep variant choices together and hand off to the web product card. No checkout or referral is started here.
        foreach ($store as $card) {
            if (! ($variant = $card['selected'])) {
                continue;
            }
            $items->push([
                'id' => $card['anchor'], 'title' => $variant->title, 'subtitle' => $variant->maker->name,
                'priceCents' => isset($variant->snapshot['price_cents']) ? (int) $variant->snapshot['price_cents'] : null,
                'image' => $this->image($variant->snapshot['photo'] ?? null),
                'path' => route('marketplace.public.shop', ['store_page' => $page, 'q' => $term ?: null], false).'#'.$card['anchor'],
            ]);
        }

        foreach ($editorial->forPage($page, 12) as $item) {
            $items->push([
                'id' => 'goods-'.$item['id'], 'title' => $item['title'], 'subtitle' => $item['maker_name'],
                'priceCents' => isset($item['price_cents']) ? (int) $item['price_cents'] : null, 'image' => $this->image($item['photo_url']),
                'path' => route('marketplace.public.shop.good', [$item['maker_slug'], $item['slug']], false),
            ]);
        }

        return [$items, $rows->hasMorePages() || $store->hasMorePages() || $editorial->count() > $page * 12];
    }

    private function videos(string $term, int $page, ?string $format): array
    {
        [$visible, $more] = $this->discovery->videos($term, $page, $format);

        return [$visible->map(fn (MakerVideo $clip) => [
            'id' => 'video-'.$clip->id, 'title' => $clip->title, 'subtitle' => $clip->maker->name, 'format' => $clip->format,
            'image' => route('marketplace.public.watch.poster', $clip->id, false),
            'path' => route('marketplace.public.watch.show', $clip->id, false),
            'stream' => $clip->source_type === MakerVideo::YOUTUBE ? null : route('marketplace.public.watch.file', $clip->id, false),
        ]), $more];
    }

    private function image(mixed $src): ?string
    {
        if (! is_string($src) || Str::contains(rawurldecode($src), ['\\', '/../'])) {
            return null;
        }
        if (Str::startsWith($src, ['/images/marketplace/', '/storage/marketplace/'])) {
            return parse_url($src, PHP_URL_PATH) ?: null;
        }
        $url = parse_url($src);
        if (($url['scheme'] ?? null) !== 'https' || isset($url['user']) || isset($url['port'])) {
            return null;
        }
        $host = strtolower($url['host'] ?? '');
        $path = $url['path'] ?? '';
        if ($host === config('marketplace.host') && Str::startsWith($path, ['/event-covers/', '/images/marketplace/', '/storage/marketplace/'])) {
            return $path;
        }

        return in_array($host, ['cdn.shopify.com', 'theforestrystudio.com'], true) ? $src : null;
    }
}
