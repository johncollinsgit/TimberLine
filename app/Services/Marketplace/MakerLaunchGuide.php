<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Operation;
use Illuminate\Support\Str;

/** A read-only handoff. Checkout and publication continue to be decided by their existing gates. */
final class MakerLaunchGuide
{
    public function __construct(private ShopIntake $intake, private SellerLaunch $launch) {}

    public function selection(Maker $maker): ?array
    {
        $record = $this->intake->draft($maker);
        if (! $record->exists || ! in_array($record->payload['type'] ?? null, ['website', 'csv'], true)) {
            return null;
        }
        $chosen = count($record->result['selected'] ?? []);

        return [
            'step' => $chosen ? 'Review '.$chosen.' selected '.Str::plural('option', $chosen) : 'Choose products',
            'url' => route('marketplace.public.bring', ['id' => $maker->id] + ($chosen ? ['review' => 1] : [])),
            'selected' => $chosen,
        ];
    }

    public function report(Maker $maker, Identity $owner): array
    {
        $dashboard = route('marketplace.public.maker.dashboard', $maker->id);
        $setup = route('marketplace.public.maker.setup', $maker->id);
        $catalog = $dashboard.'?tab=products';
        $approved = $maker->status === 'approved';
        $options = $maker->listings()->whereIn('status', ['draft', 'pending', 'approved']);
        $saved = (clone $options)->count();
        $published = $maker->listings()->publiclyVisible()->count();
        $stocked = $maker->listings()->publiclyVisible()->inStock()->count();
        $selection = $this->selection($maker);
        $plan = $this->launch->plan($maker);
        $path = $plan['path'] ?? null;
        $tasks = [];
        $pickupGap = null;
        if ($selection) {
            $tasks[] = [$selection['step'], $selection['url']];
        } elseif (! $saved && ! in_array($path, ['shopify', 'community'], true)) {
            $tasks[] = ['Add products', route('marketplace.public.bring', $maker->id)];
        }
        if (! $approved) {
            $tasks[] = ['Shop approval', null];
        }
        if (! $path) {
            $tasks[] = ['Choose how to sell', $setup];
        }
        if ($saved > 0 && $path !== 'community' && $path !== 'shopify') {
            if (! $published) {
                $tasks[] = ['Review private products', $catalog];
            }
        }
        if (in_array($path, ['marketplace', 'both'], true)) {
            $methods = array_intersect_key($this->launch->methods($maker, $plan), array_flip(['pickup', 'shipping']));
            if (! $methods) {
                $tasks[] = ['Set up pickup or shipping', route('marketplace.public.maker.delivery', $maker->id)];
            }
            $pickupGap = isset($methods['pickup']) && ! $this->launch->passed($maker, $plan, 'pickup')
                ? $this->launch->pickupGap($maker) : null;
            if ($methods && $saved && (! $pickupGap || isset($methods['shipping']))
                && (! (clone $options)->inStock()->exists() || ($published && ! $stocked))
                && (clone $options)->where('status', '!=', 'draft')->exists()) {
                $tasks[] = ['Delivery & stock', route('marketplace.public.maker.delivery', ['id' => $maker->id, 'step' => 'items'])];
            }
            foreach ($methods as $key => $label) {
                if (! $this->launch->passed($maker, $plan, $key)) {
                    if ($key === 'pickup' && $pickupGap) {
                        $tasks[] = $pickupGap === 'location' ? ['Find a pickup market', $dashboard.'?tab=markets'] : ['Pickup address review', null];
                        $tasks[] = ['Change delivery', route('marketplace.public.maker.delivery', $maker->id)];

                        continue;
                    }
                    $tested = ($plan['tests'][$key]['signature'] ?? null) === $this->launch->signature($maker, $key);
                    $tasks[] = $tested && isset($plan['submitted']) ? [$label.' approval', null] : ['Review '.strtolower($label), $setup];
                }
            }
            if ($approved) {
                $payouts = app(MakerStripeOnboarding::class);
                $status = $payouts->status($maker, $owner);
                if (! $payouts->destination($maker->id)) {
                    $tasks[] = match ($status) {
                        'offline', 'platform_blocked', 'expired' => ['Payout access', null],
                        'verifying' => ['Stripe verification', null],
                        'managed' => ['Payouts managed separately', null],
                        'new' => ['Set up payouts', $dashboard.'?tab=earnings#payout-setup'],
                        default => ['Review payouts', $dashboard.'?tab=earnings#payout-setup'],
                    };
                }
                if (app(MakerAgreement::class)->requiresReview($maker)) {
                    $tasks[] = ['Review maker agreement', $dashboard.'?tab=agreements'];
                }
            }
            if (! config('marketplace.checkout_enabled') || ! \App\Models\Marketplace\Setting::whereKey(1)->value('checkout_enabled')) {
                $tasks[] = ['Checkout paused', null];
            } elseif (app(MarketplacePilotAccess::class)->active()) {
                $tasks[] = ['Checkout limited to invited buyers', null];
            }
        }
        if ($path === 'shopify' || $path === 'both') {
            if (! $this->launch->passed($maker, $plan, 'shopify')) {
                $tasks[] = ['Review Shopify connection', $setup];
            }
        }
        if (! $pickupGap && $path !== 'community' && ! isset($plan['submitted']) && $path) {
            $tasks[] = ['Finish shop setup', $setup];
        }
        $next = collect($tasks)->first(fn ($task) => $task[1] !== null);

        return compact('saved', 'published', 'stocked', 'selection', 'tasks', 'next');
    }

    /** Current native catalog issues, separate from the historical acquisition funnel. */
    public function attention(): array
    {
        $failures = app(PilotReviews::class)->failedImports()->get(['subject_id', 'created_at'])->keyBy('subject_id');
        $shops = Maker::whereIn('status', ['pending', 'approved'])
            ->whereIntegerNotInRaw('id', config('marketplace_watch.test_maker_ids', []))
            ->where(fn ($q) => $q->where('created_at', '>=', now()->subDays(30))
                ->orWhereIn('id', $failures->keys())
                ->orWhereIn('id', Operation::where('kind', 'mm_bring_draft')->select('subject_id')))
            ->withCount(['listings as saved' => fn ($q) => $q->whereIn('status', ['draft', 'pending', 'approved']),
                'listings as shown' => fn ($q) => $q->publiclyVisible(),
                'listings as stocked' => fn ($q) => $q->publiclyVisible()->inStock()])
            ->withMax('listings', 'updated_at')->latest('created_at')->limit(100)->get();
        $selections = Operation::where('kind', 'mm_bring_draft')->whereIn('subject_id', $shops->modelKeys())
            ->get(['subject_id', 'payload', 'result', 'updated_at'])->keyBy('subject_id');
        $plans = Operation::where('kind', 'seller_launch')->whereIn('subject_id', $shops->modelKeys())
            ->get(['subject_id', 'payload', 'updated_at'])->keyBy('subject_id');
        $rows = [];
        foreach ($shops as $shop) {
            if ($failure = $failures->get($shop->id)) {
                $rows[] = ['id' => $shop->id, 'name' => $shop->name, 'step' => 'Import failed', 'who' => 'Support', 'since' => $failure->created_at->diffForHumans()];

                continue;
            }
            $draft = $selections->get($shop->id);
            $plan = $plans->get($shop->id);
            if ($draft && ! in_array($draft->payload['type'] ?? null, ['website', 'csv'], true)) {
                $draft = null;
            }
            $last = max($shop->created_at, $plan?->updated_at, $draft?->updated_at, $shop->listings_max_updated_at ? \Illuminate\Support\Carbon::parse($shop->listings_max_updated_at) : null);
            if ($last->isAfter(now()->subDay())) {
                continue;
            }
            $step = match (true) {
                $draft && ! empty($draft->result['selected']) => 'Selection awaiting confirmation',
                (bool) $draft => 'Product selection started',
                $shop->status === 'pending' => 'Shop awaiting review',
                in_array($plan?->payload['path'] ?? '', ['community', 'shopify'], true) => null,
                ! $shop->saved => 'No marketplace listings',
                ! $shop->shown => 'Products still private',
                ! $shop->stocked => 'No public stock',
                default => null,
            };
            if ($step) {
                $rows[] = ['id' => $shop->id, 'name' => $shop->name, 'step' => $step,
                    'who' => $step === 'Shop awaiting review' ? 'Markets & Makers' : 'Maker',
                    'since' => $last->diffForHumans()];
            }
        }

        return $rows;
    }
}
