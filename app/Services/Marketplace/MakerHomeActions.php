<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\ChannelVariant;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Read-only actions for a single authorized dashboard, in the order the maker needs them. */
final class MakerHomeActions
{
    public function __construct(
        private ApplicationHandoff $handoff,
        private MarketplaceAccess $access,
        private DirectShopifyCatalog $shopify,
        private ShopIntake $intake,
        private SellerLaunch $launch,
    ) {}

    public function forMaker(Maker $maker, array $home, Request $request): array
    {
        $actions = [];
        $approved = $maker->status === 'approved';
        $owner = ! $request->attributes->has('studio_maker') && in_array($maker->status, ['pending', 'approved'], true)
            ? $this->access->identity($request) : null;
        $base = route('marketplace.public.maker.dashboard', $maker->id);
        $market = $home['market'];
        $packing = $home['packingMarket'];
        if ($packing) {
            $count = $home['pickups'];
            $actions[] = $this->action('packing', $count.' '.Str::plural('pickup', $count).' to pack',
                'Review orders', $base.'?tab=orders&pack='.$packing->id, 'bag', $this->when($packing), $this->where($packing));
        }
        if ($home['orders'] > $home['pickups']) {
            $count = $home['orders'];
            $actions[] = $this->action('orders', $count.' open '.Str::plural('order', $count),
                'Review orders', $base.'?tab=orders&open=1', 'orders', 'Paid orders');
        }

        $resume = $owner ? $this->handoff->resume($request, $maker) : null;
        foreach ($home['tasks'] as $task) {
            $event = isset($task['starts']);
            if ($event && ! $owner) {
                continue;
            }
            $actions[] = $this->action($event ? 'deadline' : 'review', $task['title'] ?? $task['label'],
                $task['button'] ?? 'Review details', $task['url'], $event ? 'markets' : 'bag',
                $task['note'] ?? ($event ? 'Your markets' : 'Up next'), $task['detail'] ?? null);
        }
        if ($owner && $approved && ($due = app(ApplicationTracker::class)->upcoming($maker, $owner->id))) {
            $actions[] = $this->action('application', $due['name'], 'Review application', $due['url'], 'markets',
                'Apply by '.\Carbon\CarbonImmutable::parse($due['due'])->format('M j'));
        }
        if ($resume) {
            $actions[] = $this->action('application', 'Finish your application', 'Continue application',
                $resume['url'], 'markets', 'Your markets', $resume['label']);
        }
        if ($owner && ($message = $home['conversation'])) {
            $count = $home['replies'];
            $actions[] = $this->action('reply', $count.' '.Str::plural('conversation', $count).' awaiting a reply',
                'Reply', $message['url'], 'audience', $message['name'] ?: 'Customer message', $message['excerpt']);
        }

        $progress = null;
        if ($owner) {
            [$setup, $progress] = $this->setup($maker, $owner->id, $base);
            $actions = [...$actions, ...$setup];
        }
        if ($approved) {
            if ($market) {
                $actions[] = $this->action('market', $market->today ? 'Market day' : 'Prepare for market',
                    'Market details', route('marketplace.public.markets.show', $market->slug), 'markets',
                    $this->when($market), $this->where($market));
            } elseif (! $actions) {
                $actions[] = $this->action('discover', 'Find your next market', 'Browse markets', $base.'?tab=markets',
                    'markets', 'Upcoming events', $maker->city ? 'Explore markets near '.$maker->city.'.' : 'Explore upcoming events.');
            }
            if (count($actions) < 3) {
                $actions[] = $this->action('booth', 'Show your booth QR code', 'Booth QR', route('marketplace.public.booth', $maker->id), 'qr');
            }
            if (count($actions) < 3) {
                $actions[] = $this->action('product', 'Add a new product', 'Add product', $base.'?tab=products&new=1#new-product', 'plus');
            }
        }
        if (! $actions) {
            $actions[] = $this->action('account', ucfirst($maker->status), 'My account', route('marketplace.public.account'), 'home');
        }

        $actions = collect($actions)->unique('url');
        $next = $actions->shift();
        $secondary = $actions->take(3)->values()->all();

        return compact('next', 'secondary', 'progress');
    }

    private function when(Market $event): string
    {
        $start = $event->starts_at->timezone($event->timezone);
        if ($start->lte(now())) {
            $end = $event->ends_at->timezone($event->timezone);

            return 'Market open until '.$end->format($end->isToday() ? 'g:i a T' : 'D, g:i a T');
        }

        return ($start->isToday() ? 'Today' : $start->format('D, M j')).' · '.$start->format('g:i a T');
    }

    private function where(Market $event): string
    {
        $booth = trim((string) $event->booth);

        return $event->name.($booth === '' ? '' : ' · '.(preg_match('/^booth\b/i', $booth) ? $booth : 'Booth '.$booth));
    }

    private function setup(Maker $maker, int $ownerId, string $base): array
    {
        $pending = $maker->status === 'pending';
        $plan = $this->launch->plan($maker);
        $path = $plan['path'] ?? null;
        $native = in_array($path, ['marketplace', 'both'], true);
        $actions = [];
        $stores = $this->shopify->connections($maker, $ownerId)->latest('id')->get();
        $picker = $stores->isNotEmpty() ? $this->picker($maker, $stores) : null;
        $selection = app(MakerLaunchGuide::class)->selection($maker);
        if ($selection) {
            $actions[] = $this->action('import-review', $selection['step'], $selection['selected'] ? 'Review picks' : 'Choose products',
                $selection['url'], 'bag', 'Private selection');
        } elseif ($picker) {
            $actions[] = $picker;
        }
        $setupUrl = route('marketplace.public.maker.setup', $maker->id);
        $canInstall = app(EvergroveChannelInstallation::class)->canStartInstall();
        $connect = route('marketplace.public.channel.setup', $maker->id);
        $add = $base.'?tab=products&new=1#new-product';
        $first = $pending || $native || ! $path ? $maker->listings()->oldest('id')->first(['id', 'title', 'images', 'status']) : null;
        $progress = $pending ? ['Shop profile' => 'Saved'] + match (true) {
            $picker !== null => ['Shopify' => 'Connected'],
            $path === 'community' => ['Review' => 'Pending'],
            $path === 'shopify' && $canInstall => ['Shopify' => 'Next'],
            default => ['First product' => $first ? ($first->status === 'draft' ? 'Draft' : 'Saved') : 'Next'],
        } + ['Visibility' => 'Private'] : null;
        $prepared = isset($plan['submitted']) || $path === 'community';
        if (! $prepared && $path !== 'shopify' && ! $picker && ! $selection) {
            if (! $first && ($pending || $native)) {
                $actions[] = $this->action('first-product', 'Add your first product', 'Add product', $add,
                    'plus', 'Set up your shop', 'Start with a photo and a price.');
            } elseif ($first?->status === 'draft' && ! $first->images) {
                $actions[] = $this->action('photo', 'Add a product photo', 'Add photos',
                    $base.'?tab=products&detail=product-'.$first->id.'#edit-product-'.$first->id,
                    'plus', 'Finish your first product', $first->title);
            }
        }
        if ($canInstall && ! $prepared && in_array($path, ['shopify', 'both'], true) && $stores->isEmpty()
            && StoreOrderChannels::connections($maker)->isEmpty()) {
            $actions[] = $this->action('shopify', 'Link your Shopify store', 'Connect Shopify', $connect, 'orders', 'Set up your shop');
        }
        if (! $prepared && ! $actions && ($pending || $path)) {
            $actions[] = $this->action('setup', 'Finish shop setup', 'Continue setup', $setupUrl,
                'markets', $pending ? 'Page in review' : 'Your shop');
        }
        if ($pending) {
            if ($canInstall && $stores->isEmpty() && $path !== 'community') {
                $actions[] = $this->action('import', 'Import from Shopify', 'Connect Shopify', $connect, 'orders');
            }
            $actions[] = $this->action('profile', 'Edit your shop profile', 'Edit your page',
                route('marketplace.public.maker.profile.edit', $maker->id), 'markets', 'Page in review');
        }

        return [$actions, $progress];
    }

    /** Resume an accessible private selection, never a different owner's or a disconnected store. */
    private function picker(Maker $maker, Collection $stores): ?array
    {
        $draft = $this->intake->draft($maker);
        $source = $draft->payload;
        $saved = ($source['type'] ?? null) === 'shopify';
        if ($draft->exists && ! $saved) {
            return null;
        }
        $store = $saved ? $stores->find($source['install_id'] ?? null) : $stores->firstWhere('status', 'preview');
        if (! $store && ! $saved && $maker->status === 'approved') {
            $shared = ChannelVariant::where('maker_id', $maker->id)->whereIn('channel_installation_id', $stores->modelKeys())
                ->where('visible', true)->distinct()->pluck('channel_installation_id');
            $store = $stores->first(fn ($row) => ! isset($row->payload['catalog_scope']) && ! $shared->contains($row->id));
        }
        if (! $store || (int) ($store->payload['maker_id'] ?? 0) !== $maker->id
            || ($store->status === 'connected' && ($maker->status !== 'approved' || ! ChannelAgreement::current($store->payload)))
            || ($saved && (($source['label'] ?? null) !== $store->payload['domain']
                || ($source['installed_at'] ?? null) !== ($store->payload['installed_at'] ?? null)))) {
            return null;
        }

        if ($store->payload['catalog_pending'] ?? false) {
            return $this->action('shopify', 'Shopify products are syncing', 'Check connection',
                route('marketplace.public.channel.setup', $maker->id), 'orders', 'Shopify connected');
        }
        $review = $saved && ! empty($draft->result['selected']);
        $url = route('marketplace.public.bring', ['id' => $maker->id, 'store' => $store->id] + ($review ? ['review' => 1] : []));

        return $this->action('shopify', $review ? 'Review your Shopify products' : 'Choose your Shopify products',
            $review ? 'Review products' : 'Choose products', $url, 'orders', 'Shopify connected',
            $maker->status === 'pending' ? 'Your selection stays private during review.' : 'Share only the items you choose.');
    }

    private function action(string $kind, string $title, string $button, string $url, string $glyph,
        string $note = '', ?string $detail = null): array
    {
        return compact('kind', 'title', 'button', 'url', 'glyph', 'note', 'detail');
    }
}
