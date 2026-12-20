<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\ChannelVariant;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;
use App\Models\Marketplace\VendorAccount;
use Illuminate\Support\Collection;

/** Read-only indexes for an already authorized shop. No CRM sync or marketing list. */
class MakerSalesDirectory
{
    public function sharedProducts(Maker $maker, StoreProductCards $cards): Collection
    {
        $visible = ChannelVariant::query()->where('maker_id', $maker->id)->publiclyVisible();
        $products = $cards->grouped($visible)->orderBy('product_title')->orderBy('id')->limit(200)->get();

        // This is the private maker view only. Public product cards must never expose counts.
        $shared = $cards->cardsFor($visible, $products);
        $counts = app(ShopifyLocationStock::class)->quantities($maker, $shared->pluck('variants')->flatten(1)->pluck('variant_id'));

        return $shared->map(function (array $product) use ($maker, $counts) {
            $variants = $product['variants'];
            $quantities = $variants->mapWithKeys(function (ChannelVariant $variant) use ($maker, $counts) {
                $quantity = array_key_exists($variant->variant_id, $counts) && $variant->shop_domain === MarketplaceHostedShopify::shopPayDomain($maker->slug)
                    ? $counts[$variant->variant_id] : ($variant->sourceReference($maker)['quantity'] ?? null);

                return [$variant->id => is_int($quantity) ? $quantity : null];
            });

            return $product + [
                'quantities' => $quantities,
                // Direct and retail selections can both reference the same physical option.
                'total' => $quantities->containsStrict(null) ? null : $quantities->only($variants->unique('variant_id')->pluck('id')->all())->sum(),
                'checked' => $variants->min('checked_at'),
            ];
        });
    }

    /** Same visibility as a linked vendor offer. Guest invitations never appear here. */
    public function desk(Maker $maker, ?Identity $owner): array
    {
        if ($maker->status !== 'approved' || ! $owner || ! $owner->memberships()->where('maker_id', $maker->id)
            ->where('active', true)->where('role', 'owner')->exists()) {
            return ['fees' => collect(), 'dates' => collect()];
        }

        $fees = VendorAccount::query()->where('maker_id', $maker->id)->whereIn('status', VendorAccount::ACTIVE)
            ->whereHas('market', fn ($q) => $q->where('status', 'published')->whereNull('superseded_by_market_id')
                ->where('ends_at', '>', now())->whereHas('organizers', fn ($organizers) => $organizers->where('status', 'approved')
                ->whereHas('identity', fn ($actor) => $actor->where('active', true))))
            ->with('market.source')->get(['id', 'market_id', 'maker_id', 'fee_cents', 'paid_cents', 'due_on', 'status', 'booth', 'accepted_at', 'hold_until', 'details'])
            ->sortBy('market.starts_at')->values();

        // A roster assignment may predate a vendor account. Never invent a balance or a message channel.
        $own = fn ($query) => $query->where('marketplace_makers.id', $maker->id)
            ->whereIn('marketplace_market_makers.status', ['approved', 'invited']);
        $dates = Market::where('status', 'published')->whereNull('superseded_by_market_id')->where('ends_at', '>', now())
            ->whereNotIn('id', $fees->pluck('market_id'))->whereHas('makers', $own)
            ->whereHas('organizers', fn ($q) => $q->where('status', 'approved')->whereHas('identity', fn ($q) => $q->where('active', true)))
            ->with(['makers' => $own, 'source'])->orderBy('starts_at')->get();

        return compact('fees', 'dates');
    }

    public function customers(Maker $maker): Collection
    {
        $ownLines = fn ($lines) => $lines->where('maker_id', $maker->id);
        $orders = Order::query()->where('status', 'paid')->where('test_mode', false)
            ->where('review_required', false)->whereNotNull('email_hash')
            ->whereHas('lines', $ownLines)->with(['lines' => $ownLines])
            ->latest('created_at')->latest('id')->limit(2000)
            ->get(['id', 'checkout_id', 'created_at', 'number', 'identity_id', 'email_hash', 'customer']);

        // A matched email alone must never combine two different member identities.
        $groups = $orders->filter(fn (Order $order) => filled($order->email_hash) && filled($order->customer['email'] ?? null))
            ->groupBy(fn (Order $order) => ($order->identity_id ?? 'guest').'|'.$order->email_hash);
        $orders->only($groups->map(fn ($rows) => $rows->first()->id)->all())->load('checkout:id,snapshot');

        return $groups->map(function ($history) {
            $last = $history->first();
            $purchases = $history->map(fn (Order $order) => [
                'order' => $order->id, 'number' => $order->number,
                'date' => $order->created_at->copy()->timezone('America/New_York'),
                'items' => $order->lines->pluck('title')->join(', '),
                'amount' => $order->lines->sum(fn (OrderLine $line) => $line->netMerchandiseCents()),
            ]);

            return [
                'id' => $last->id,
                'photo' => $last->itemPhoto($last->lines->first()),
                'email' => $last->customer['email'],
                'last' => $purchases->first()['date'],
                'purchases' => $purchases,
                'amount' => $purchases->sum('amount'),
            ];
        })->values();
    }
}
