<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\ChannelVariant;
use App\Models\Marketplace\Checkout;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class HostedShopBag
{
    public const MAX_LINES = 40;

    public function add(Request $request, int $selection, int $quantity): void
    {
        $row = ChannelVariant::publiclyVisible()->findOrFail($selection);
        $key = $this->groupKey($row);
        $cart = $this->contents($request);
        $this->assertEditable($cart[$key] ?? []);
        $items = $cart[$key]['items'] ?? [];
        abort_if(! isset($items[$selection]) && count($items) >= self::MAX_LINES, 422, 'This shop order has reached its item limit.');
        $units = ($items[$selection] ?? 0) + $quantity;
        abort_unless($quantity >= 1 && $units <= 99, 422, 'Choose up to 99 of one item.');
        abort_unless(app(StoreOrderChannels::class)->ready($row, quantity: $units), 423, 'This quantity is unavailable. Review your bag.');
        $items[$selection] = $units;
        $cart[$key] = ['items' => $items, 'key' => (string) Str::uuid(), 'maker' => $row->maker->name];
        $request->session()->put('marketplace_shop_bag', $cart);
    }

    public function remove(Request $request, string $group, int $selection): void
    {
        $cart = $this->contents($request);
        abort_unless(isset($cart[$group]['items'][$selection]), 404);
        $this->assertEditable($cart[$group]);
        unset($cart[$group]['items'][$selection]);
        if ($cart[$group]['items'] === []) {
            unset($cart[$group]);
        } else {
            $cart[$group]['key'] = (string) Str::uuid();
        }
        $request->session()->put('marketplace_shop_bag', $cart);
    }

    public function groups(Request $request): array
    {
        $cart = $this->contents($request);
        $groups = $cart;
        foreach ($groups as $key => &$group) {
            $rows = ChannelVariant::publiclyVisible()->with('maker')->whereIntegerInRaw('id', array_keys($group['items']))->get()->keyBy('id');
            $group['lines'] = [];
            $group['ready'] = true;
            $group['shop_pay'] = ! $group['opened'];
            $group['subtotal'] = 0;
            $prices = [];
            foreach ($group['items'] as $id => $quantity) {
                $row = $rows->get($id);
                $available = $row && $this->groupKey($row) === $key && app(StoreOrderChannels::class)->ready($row, quantity: $quantity);
                $group['ready'] = $group['ready'] && $available;
                $group['shop_pay'] = $group['shop_pay'] && $available && MarketplaceHostedShopify::offersShopPay($row);
                $prices[$id] = $row?->snapshot['price_cents'] ?? null;
                $group['lines'][] = ['id' => $id, 'title' => $row?->title ?? 'Unavailable item', 'option' => $row?->snapshot['option'] ?? null,
                    'quantity' => $quantity, 'unit_cents' => $prices[$id], 'available' => $available];
                $group['subtotal'] += (int) $prices[$id] * $quantity;
            }
            if (! $group['opened'] && isset($group['prices']) && $group['prices'] !== $prices) {
                $cart[$key]['key'] = $group['key'] = (string) Str::uuid();
            }
            $cart[$key]['prices'] = $prices;
        }
        $request->session()->put('marketplace_shop_bag', $cart);

        return $groups;
    }

    public function checkout(Request $request, string $group, string $key, bool $shopPay = false): Checkout
    {
        $groups = $this->groups($request);
        $batch = $groups[$group] ?? null;
        abort_unless($batch && hash_equals($batch['key'], $key), 409, 'Your bag changed. Review the current items and try again.');

        return app(MarketplaceHostedShopify::class)->checkoutItems($request, $batch['items'], $key, $group, $shopPay);
    }

    public function moveToReceipts(Request $request, string $group, string $key): void
    {
        $cart = $this->contents($request);
        $batch = $cart[$group] ?? null;
        abort_unless($batch && $batch['opened'] && hash_equals($batch['key'], $key), 409);
        unset($cart[$group]);
        $request->session()->put('marketplace_shop_bag', $cart);
    }

    private function contents(Request $request): array
    {
        $cart = $request->session()->get('marketplace_shop_bag', []);
        if ($cart === []) {
            return [];
        }
        $attempts = Checkout::where('provider', MarketplaceHostedShopify::PROVIDER)
            ->where('session_hash', app(MarketplaceCheckout::class)->owner($request))
            ->whereIn('uuid', array_column($cart, 'key'))->get()->keyBy('uuid');
        foreach ($cart as $group => $batch) {
            $attempt = $attempts->get($batch['key']);
            if ($attempt?->paid_at) {
                unset($cart[$group]);
            } elseif ($attempt && $attempt->expires_at->isPast()) {
                $cart[$group]['key'] = (string) Str::uuid();
                $cart[$group]['opened'] = false;
            } else {
                $cart[$group]['opened'] = $attempt?->status === 'ready';
            }
        }
        $request->session()->put('marketplace_shop_bag', $cart);

        return $cart;
    }

    private function assertEditable(array $batch): void
    {
        if ($batch['opened'] ?? false) {
            throw ValidationException::withMessages(['bag' => 'This shop checkout is already open. Continue it from your bag.']);
        }
    }

    public function groupKey(ChannelVariant $variant): string
    {
        return $variant->maker_id.'-'.($variant->channel_installation_id ? 'channel-'.$variant->channel_installation_id : 'retail-'.$variant->shopify_store_id);
    }
}
