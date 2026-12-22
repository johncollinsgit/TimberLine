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

    public static function draftOwner(Identity $buyer): string
    {
        return hash_hmac('sha256', 'shop-again:'.$buyer->id, config('app.key'));
    }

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

    private function sameOption(Listing $listing, OrderLine $line, array $snapshot): bool
    {
        if ($listing->title !== $line->title) {
            return false;
        }
        if (isset($snapshot['receipt_option'])) {
            return $snapshot['receipt_option'] === $listing->receiptOption();
        }

        // Older Shopify receipts identify a variant. An old native receipt with no
        // option evidence is safe to repeat only for a plain, unchanged item.
        if (! empty($snapshot['variant_gid'])) {
            return $snapshot['variant_gid'] === $listing->shopify_variant_gid;
        }

        return ! array_filter($listing->receiptOption(), fn ($value) => $value !== '');
    }

    public function page(Request $request, Order $order, Identity $buyer): array
    {
        $this->checkout->cleanPaidGroups($request);
        $cart = $request->session()->get('marketplace_cart', []);
        $inBag = array_column($cart, 'listing_id');
        $lines = $this->eligibleLines($order, $buyer);
        $source = collect($order->checkout->snapshot['lines'] ?? [])->keyBy('listing_id');
        $originals = Listing::publiclyVisible()->with('maker', 'levels')
            ->whereIn('id', $lines->pluck('listing_id'))->get()->keyBy('id')
            ->filter(function (Listing $listing) use ($lines, $source) {
                $snapshot = $source->get($listing->id);
                $line = $lines->firstWhere('listing_id', $listing->id);

                return $line && $line->maker_id === $listing->maker_id
                    && (int) ($snapshot['maker_id'] ?? 0) === (int) $listing->maker_id;
            });
        $listings = $originals->filter(fn (Listing $listing) => $this->sameOption(
            $listing, $lines->firstWhere('listing_id', $listing->id), $source->get($listing->id)
        ));
        $ready = $this->checkout->blockers() === [];
        $settings = app(MarketplaceAccess::class)->settings()->readiness ?? [];
        $eligible = $ready ? $listings->reject(fn ($listing) => in_array($listing->id, $inBag, true))
            ->filter(fn ($listing) => $this->canOrder($buyer, $listing)) : collect();
        $delivery = $this->delivery->forNewItems($request, $eligible);
        $choices = $delivery['options'];
        $deliveryGroups = $eligible->map(fn ($listing) => [
            ...($listing->shipping ? ['shipping'] : []),
            ...array_map(fn ($id) => 'pickup:'.$id, $listing->pickup_location_ids ?? []),
        ]);
        $groups = $deliveryGroups->flatten()->push($order->group_key);
        $holds = $delivery['holds']->whereInStrict('group_key', $groups->all())
            ->filter(fn ($attempt) => ! $attempt->identity_id || (int) $attempt->identity_id === $buyer->id)
            ->keyBy('group_key');
        $openCheckout = $holds->get($order->group_key) ?? $holds->last();
        $items = $lines->mapWithKeys(function (OrderLine $line) use ($order, $buyer, $listings, $choices, $inBag, $settings, $originals, $source, $openCheckout, $deliveryGroups) {
            $listing = $listings->get($line->listing_id);
            $changed = $listing ? null : $originals->get($line->listing_id);
            $previousLabel = $source->get($line->listing_id)['receipt_option']['label'] ?? '';
            $options = $choices[$line->listing_id] ?? [];
            $already = $listing && in_array($listing->id, $inBag, true);
            $awaitingCheckout = $openCheckout && in_array($openCheckout->group_key, $deliveryGroups->get($line->listing_id, []), true);
            $price = $listing ? $this->unitPrice($listing, $settings) : null;
            $units = $line->quantity - $line->refunded_quantity;
            $previous = (int) round(($line->unit_price_cents * $line->quantity - $line->discount_cents) / $line->quantity);
            $preferred = isset($options[$order->group_key]) ? $order->group_key : null;
            foreach ($options as $group => $option) {
                // The browser selects a signed current offer. No cart identifiers or historical approvals are trusted.
                $options[$group]['token'] = hash_hmac('sha256', json_encode([
                    $buyer->id, $order->id, $line->id, $listing->id, $listing->maker_id, $listing->title,
                    $listing->variant_label, $listing->revision, $listing->price_cents, $price, $units, $group,
                    array_diff_key($option, ['limit' => true]),
                ], JSON_THROW_ON_ERROR), config('app.key'));
            }

            return [$line->id => compact('listing', 'line', 'changed', 'previousLabel', 'already', 'awaitingCheckout', 'price', 'previous', 'units', 'options', 'preferred')];
        });
        $suggestion = $ready ? $this->companion($request, $buyer, $lines, [...$inBag, ...$lines->pluck('listing_id')], $settings) : null;

        return compact('items', 'ready', 'order', 'suggestion', 'openCheckout') + ['hasBag' => $cart !== []];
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
        foreach ($lines as $line) {
            $pair = match (true) {
                (bool) preg_match('/\b(?:wick trimmers?|candle (?:snuffers?|holders?)|wick dippers?)\b/i', $line->title) => ['Pair it with a candle', 'View candle', '%candle%', '/\b(?:candles?|cotton wick|wood(?:en)? wick)\b/i'],
                (bool) preg_match('/\bsoap (?:dishes|dish|holders?|savers?)\b/i', $line->title) => ['A fresh bar for your dish', 'View soap', '%soap%', '/\b(?:soap bars?|bar soap|handmade soaps?|cold process soaps?)\b/i'],
                default => null,
            };
            if ($pair) {
                return $this->matchingRefill($request, $buyer, $line, $exclude, $settings, $pair);
            }
        }

        return null;
    }

    private function matchingRefill(Request $request, Identity $buyer, OrderLine $line, array $exclude, array $settings, array $pair): ?array
    {
        [$heading, $action, $category, $pattern] = $pair;
        $candidates = Listing::publiclyVisible()->with('maker', 'levels')->where('maker_id', $line->maker_id)
            ->whereNotIn('id', $exclude)->where('category', 'like', $category)
            ->where('stock_quantity', '>', 0)->orderByDesc('id')->take(32)->get()
            ->filter(function (Listing $listing) use ($pattern) {
                $label = $listing->title.' '.$listing->variant_label;

                return preg_match($pattern, $label)
                    && ! preg_match('/\b(?:snuffers?|tools?|trimmers?|dippers?|holders?|accessories|kits?|wax melts?|dishes|dish|savers?|dispensers?)\b/i', $label);
            })
            ->take(8)->filter(fn ($listing) => $this->canOrder($buyer, $listing));
        $options = $this->delivery->forNewItems($request, $candidates)['options'];
        $item = $candidates->first(fn ($listing) => ! empty($options[$listing->id]));

        return $item ? ['listing' => $item, 'price' => $this->unitPrice($item, $settings), 'heading' => $heading, 'action' => $action] : null;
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
                $title = $item['line']->title ?? 'This item';
                $message = match (true) {
                    ! $item || ! $item['options'] => $title.' is no longer available to add.',
                    ! $option => 'That delivery option is no longer available for '.$title.'.',
                    isset($option['agreement']) => 'Review the updated pickup details and price for '.$title.'.',
                    default => 'Review the updated price and delivery for '.$title.'.',
                };
                throw ValidationException::withMessages(['items' => $message]);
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
