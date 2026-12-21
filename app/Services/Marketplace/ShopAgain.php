<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class ShopAgain
{
    public function __construct(
        private VerifiedPurchase $purchase,
        private MarketplaceCheckout $checkout,
        private BagDelivery $delivery,
        private MarketplacePilotAccess $pilot,
        private MarketplaceRates $rates,
    ) {}

    public function available(Order $order, Identity $buyer): bool
    {
        return config('marketplace.shop_again') && (int) $order->identity_id === $buyer->id
            && $order->checkout && $order->checkout->provider !== MarketplaceHostedShopify::PROVIDER
            && $this->purchase->eligibleOrder($order)
            && $this->eligibleLines($order, $buyer)->isNotEmpty();
    }

    private function eligibleLines(Order $order, Identity $buyer): Collection
    {
        $mine = $buyer->memberships()->pluck('maker_id');

        return $order->lines->filter($this->purchase->eligibleLine(...))
            ->reject(fn ($line) => $mine->contains($line->maker_id))->unique('listing_id');
    }

    public function page(Request $request, Order $order, Identity $buyer): array
    {
        $this->checkout->cleanPaidGroups($request);
        $cart = $request->session()->get('marketplace_cart', []);
        $inBag = array_column($cart, 'listing_id');
        $lines = $this->eligibleLines($order, $buyer);
        $source = collect($order->checkout->snapshot['lines'] ?? [])->keyBy('listing_id');
        $listings = Listing::publiclyVisible()->with('maker', 'levels')
            ->whereIn('id', $lines->pluck('listing_id'))->get()->keyBy('id')
            ->filter(function (Listing $listing) use ($lines, $source) {
                $snapshot = $source->get($listing->id);
                $line = $lines->firstWhere('listing_id', $listing->id);

                return $line && $line->maker_id === $listing->maker_id
                    && (int) ($snapshot['maker_id'] ?? 0) === (int) $listing->maker_id
                    && (empty($snapshot['variant_gid']) || $snapshot['variant_gid'] === $listing->shopify_variant_gid);
            });
        $ready = $this->checkout->blockers() === [];
        $settings = app(MarketplaceAccess::class)->settings()->readiness ?? [];
        $eligible = $ready ? $listings->reject(fn ($listing) => in_array($listing->id, $inBag, true))
            ->filter(fn ($listing) => $this->canOrder($buyer, $listing)) : collect();
        $choices = $this->delivery->forNewItems($request, $eligible);
        $items = $lines->mapWithKeys(function (OrderLine $line) use ($order, $buyer, $listings, $choices, $inBag, $settings) {
            $listing = $listings->get($line->listing_id);
            $options = $choices[$line->listing_id] ?? [];
            $already = $listing && in_array($listing->id, $inBag, true);
            $price = $listing ? $this->unitPrice($listing, $settings) : null;
            $units = $line->quantity - $line->refunded_quantity;
            $previous = (int) round(($line->unit_price_cents * $line->quantity - $line->discount_cents) / $line->quantity);
            $preferred = isset($options[$order->group_key]) ? $order->group_key : array_key_first($options);
            foreach ($options as $group => $option) {
                // The browser selects a signed current offer. No cart identifiers or historical approvals are trusted.
                $options[$group]['token'] = hash_hmac('sha256', json_encode([
                    $buyer->id, $order->id, $line->id, $listing->id, $listing->maker_id, $listing->title,
                    $listing->variant_label, $listing->revision, $listing->price_cents, $price, $units, $group,
                    array_diff_key($option, ['limit' => true]),
                ], JSON_THROW_ON_ERROR), config('app.key'));
            }

            return [$line->id => compact('listing', 'line', 'already', 'price', 'previous', 'units', 'options', 'preferred')];
        });
        $suggestion = $ready ? $this->companion($request, $buyer, $lines, [...$inBag, ...$listings->keys()], $settings) : null;

        return compact('items', 'ready', 'order', 'suggestion') + ['hasBag' => $cart !== []];
    }

    private function canOrder(Identity $buyer, Listing $listing): bool
    {
        return $listing->price_cents > 0 && $this->pilot->canShop($buyer, $listing)
            && $this->rates->accepted($listing) && app(ExternalOrderStores::class)->available($listing);
    }

    private function unitPrice(Listing $listing, array $settings): int
    {
        if (config('marketplace.checkout_provider') !== 'everbranch') {
            return $listing->price_cents;
        }
        $quote = app(MarketplaceNativeCheckout::class)->bagPrices([
            'key' => 'pickup', 'lines' => [['listing' => $listing, 'quantity' => 1]],
        ], $settings, false);

        return $listing->price_cents - $quote['discount'];
    }

    private function companion(Request $request, Identity $buyer, Collection $lines, array $exclude, array $settings): ?array
    {
        $tool = $lines->first(fn ($line) => preg_match('/\b(?:wick trimmers?|candle snuffers?|wick dippers?)\b/i', $line->title));
        if (! $tool) {
            return null;
        }
        $candidates = Listing::publiclyVisible()->with('maker', 'levels')->where('maker_id', $tool->maker_id)
            ->whereNotIn('id', $exclude)->where('category', 'like', '%candle%')->where('title', 'like', '%candle%')
            ->where('stock_quantity', '>', 0)->orderByDesc('id')->take(8)->get()
            ->reject(fn ($listing) => preg_match('/\b(?:snuffer|tool|trimmer|dipper|holder|accessories|kit)s?\b/i', $listing->title))
            ->filter(fn ($listing) => $this->canOrder($buyer, $listing));
        $options = $this->delivery->forNewItems($request, $candidates);
        $item = $candidates->first(fn ($listing) => ! empty($options[$listing->id]));

        return $item ? ['listing' => $item, 'price' => $this->unitPrice($item, $settings)] : null;
    }

    public function add(Request $request, Collection $items, array $selection): void
    {
        $entries = [];
        foreach ($selection as $id => $row) {
            if (empty($row['include'])) {
                continue;
            }
            $item = $items->get($id);
            $group = $row['group'] ?? '';
            $option = $item['options'][$group] ?? null;
            if (! $option || ! hash_equals($option['token'], $row['offers'][$group] ?? '')) {
                throw ValidationException::withMessages(['items' => 'Price, pickup or availability changed. Check the updated choices below.']);
            }
            $quantity = (int) ($row['quantity'] ?? 0);
            if ($quantity < 1 || $quantity > $option['limit']) {
                throw ValidationException::withMessages(['items' => 'Choose up to '.$option['limit'].' for '.$item['listing']->title.'.']);
            }
            if (isset($option['agreement']) && empty($row['accepted'][$group])) {
                throw ValidationException::withMessages(['items' => 'Accept the current pickup terms for '.$option['title'].'.']);
            }
            $entries[] = ['listing' => $item['listing'], 'quantity' => $quantity, 'group' => $group,
                'selection' => array_intersect_key($option, ['agreement' => true, 'ask_id' => true])];
        }
        if (! $entries) {
            throw ValidationException::withMessages(['items' => 'Choose at least one available item.']);
        }

        try {
            $this->checkout->addReviewedItems($request, $entries);
        } catch (HttpExceptionInterface $e) {
            if (! in_array($e->getStatusCode(), [409, 422, 423], true)) {
                throw $e;
            }
            throw ValidationException::withMessages(['items' => 'The selection changed. Review your bag and available quantities.']);
        }
    }
}
