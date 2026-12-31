<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\ChannelVariant;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use App\Models\Marketplace\Market;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class PublicDiscovery
{
    public function matchingMakers(string $term): Builder
    {
        return Maker::where('status', 'approved')
            ->when($term !== '', fn ($q) => $q->where(fn ($q) => $q->whereLike('name', "%$term%")->orWhereLike('city', "%$term%")));
    }

    public function makers(string $term, int $page = 1, int $limit = 24): Paginator
    {
        return $this->matchingMakers($term)->orderBy('name')->orderBy('id')->simplePaginate($limit, page: $page);
    }

    public function makerDirectory(string $term, string $view, ?Identity $viewer): array
    {
        $town = $viewer ? trim((string) DB::table('marketplace_customer_profiles')->where('identity_id', $viewer->id)->value('town')) : '';
        $view = $view === 'local' && $town === '' ? 'all' : $view;
        $blocked = $viewer ? app(MakerCommunity::class)->blockedShops($viewer) : [];
        $directory = fn (string $search) => $this->matchingMakers($search)->whereNotIn('id', $blocked)
            ->with(['listings' => fn ($query) => $query->publiclyVisible()->whereJsonLength('images', '>', 0)
                ->select('id', 'maker_id', 'title', 'images')->latest('id')->limit(1)]);

        $matches = $directory($term);
        if ($view === 'local') {
            $matches->whereRaw('lower(city) = lower(?)', [$town]);
        }
        if ($view === 'new') {
            $matches->recentlyOpened()->latest('approved_at');
        }
        $makers = $matches->orderBy('name')->orderBy('id')->paginate(8)
            ->appends(['q' => $term === '' ? null : $term, 'view' => $view === 'all' ? null : $view]);

        $suggested = collect();
        if ($makers->onFirstPage() && $makers->count() < 3 && ($term !== '' || ($view === 'local' && $makers->isEmpty()))) {
            $suggested = $directory('')->recentlyOpened()->whereNotIn('id', $makers->getCollection()->modelKeys())
                ->when($town !== '', fn ($query) => $query->orderByRaw('case when lower(city) = lower(?) then 0 else 1 end', [$town]))
                ->latest('approved_at')->latest('id')->limit(3)->get();
        }

        return ['makers' => $makers, 'suggested' => $suggested, 'term' => $term, 'view' => $view, 'hasTown' => $town !== ''];
    }

    public function matchingMarkets(string $term): Builder
    {
        $venues = MarketVenueSearch::matchingSlugs($term);

        return Market::whereNull('superseded_by_market_id')->where('status', 'published')->where('ends_at', '>=', now())
            ->when($term !== '', fn ($q) => $q->where(fn ($q) => $q->whereLike('name', "%$term%")->orWhereLike('address', "%$term%")
                ->when($venues, fn ($q) => $q->orWhereHas('source', fn ($source) => $source->whereIn('venue_slug', $venues)))));
    }

    public function markets(string $term, int $page = 1, int $limit = 36): Paginator
    {
        $rows = $this->matchingMarkets($term)->with('source')->orderBy('starts_at')->orderBy('id')->simplePaginate($limit, page: $page);
        $covers = app(MarketCovers::class);
        $covers->attach($rows->getCollection());
        app(MarketNotices::class)->attach($rows->getCollection());

        return $rows;
    }

    public function videos(string $term, int $page = 1, ?string $format = null, int $limit = 20, ?Identity $viewer = null): array
    {
        $rows = MakerVideo::published()->withoutBlockedShops($viewer)->with('maker')->when($format, fn ($q) => $q->where('format', $format))
            ->when($term !== '', fn ($q) => $q->where(fn ($q) => $q->whereLike('title', "%$term%")
                ->orWhereHas('maker', fn ($q) => $q->whereLike('name', "%$term%"))))
            ->latest('publish_at')->latest('id')->simplePaginate($limit, page: $page);
        $visible = $rows->getCollection()->filter(fn ($v) => $v->releaseStatus() === 'approved' && ($v->source_type === MakerVideo::YOUTUBE
            ? $v->youtubeFilm() !== null : Storage::disk('marketplace_video')->exists($v->render_path)));

        return [$visible, $rows->hasMorePages()];
    }

    public function products(string $term, int $page = 1): array
    {
        $matching = fn ($q) => $q->where(fn ($q) => $q->whereLike('title', "%$term%")
            ->orWhereHas('maker', fn ($q) => $q->whereLike('name', "%$term%")));
        $rows = Listing::publiclyVisible()->with('maker')->when($term !== '', $matching)->latest('id')->simplePaginate(12, page: $page);
        $store = app(StoreProductCards::class)->paginate(ChannelVariant::publiclyVisible()->when($term !== '', $matching), 0, $page);
        $editorial = app(EditorialShopCatalog::class)->items()->filter(fn ($item) => $term === ''
            || Str::contains($item['title'].' '.$item['maker_name'], $term, ignoreCase: true));

        return [$rows, $store, $editorial];
    }
}
