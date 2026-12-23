<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\OrderLine;
use App\Models\Marketplace\StoreLink;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

/**
 * Read-only projection of paid orders plus maker-confirmed receipt notes.
 * Notes never create sales, inventory changes, rewards, follows or customer lists.
 */
class PurchaseHistory
{
    public const SOURCES = ['market' => 'In person at a market', 'everbranch' => 'Everbranch', ...StoreLink::PLATFORMS];

    private const PREFIX = 'mmreceipt:';

    private function notes(Identity $customer)
    {
        return Operation::where('subject_id', $customer->id)->where('kind', 'like', self::PREFIX.'%')
            ->whereIn('status', ['pending', 'confirmed', 'declined']);
    }

    private function eligible(Identity $customer, Maker $maker): void
    {
        abort_if($maker->status !== 'approved' || $customer->memberships()->where('maker_id', $maker->id)
            ->where('active', true)->exists(), 403);
    }

    public function claim(Identity $customer, Maker $maker, array $data): void
    {
        $this->eligible($customer, $maker);
        $reference = strtoupper(ltrim(trim($data['reference']), '#'));
        if ($reference === '' || preg_match('/^\d{12,19}$/D', str_replace('-', '', $reference))) {
            throw ValidationException::withMessages(['reference' => 'Use an order reference, never a card or payment number.']);
        }
        $uuid = Uuid::uuid5(Uuid::NAMESPACE_URL, hash_hmac('sha256', implode('|', [self::PREFIX, $maker->id, $customer->id, $data['source'], $reference]), config('app.key')));
        Operation::firstOrCreate(['uuid' => (string) $uuid], [
            'kind' => self::PREFIX.$maker->id, 'subject_id' => $customer->id, 'status' => 'pending',
            'payload' => ['maker_id' => $maker->id, 'source' => $data['source'], 'product' => $data['product'], 'purchased' => $data['purchased'],
                'reference' => $reference, 'email_hash' => hash('sha256', $customer->email)],
        ]);
    }

    public function requests(Maker $maker)
    {
        return Operation::query()->where('kind', self::PREFIX.$maker->id)->where('status', 'pending');
    }

    public function review(Maker $maker, string $uuid, bool $confirmed): void
    {
        DB::transaction(function () use ($maker, $uuid, $confirmed) {
            $note = $this->requests($maker)->where('uuid', $uuid)->lockForUpdate()->firstOrFail();
            $data = $note->payload;
            abort_unless((int) $data['maker_id'] === $maker->id, 404);
            if ($confirmed) {
                $customer = Identity::where('active', true)->findOrFail($note->subject_id);
                $this->eligible($customer, $maker);
                abort_unless(hash_equals($data['email_hash'], hash('sha256', $customer->email)), 409);
            }
            // Discard the receipt number and email binding as soon as the review ends.
            unset($data['reference'], $data['email_hash']);
            $note->update(['status' => $confirmed ? 'confirmed' : 'declined', 'payload' => $data]);
        });
    }

    public function forget(Identity $customer, string $uuid): void
    {
        $this->notes($customer)->where('uuid', $uuid)->firstOrFail()->delete();
    }

    public function hostedCheckouts(Identity $customer): Builder
    {
        return Checkout::where('provider', MarketplaceHostedShopify::PROVIDER)->where('identity_id', $customer->id)
            ->whereNotNull('paid_at')->whereNotNull('provider_order_gid');
    }

    public function storeReceipts(Identity $customer): iterable
    {
        $checkouts = $this->hostedCheckouts($customer)->whereIn('status', ['paid', 'partially_refunded'])
            ->latest('paid_at')->cursor();
        foreach ($checkouts as $checkout) {
            $receipt = $checkout->provider_cart['receipt'] ?? [];
            $snapshot = $checkout->snapshot;
            $maker = (int) ($snapshot['maker_id'] ?? 0);
            if ($checkout->group_key !== 'shop:'.$maker || ($receipt['test'] ?? true) !== false || ! isset($receipt['fee_cents'])
                || ($receipt['merchandise_cents'] ?? 0) <= 0 || ($receipt['units'] ?? 0) <= 0) {
                continue;
            }
            yield $checkout;
        }
    }

    public function confirmedNotes(Identity $customer): iterable
    {
        return $this->notes($customer)->where('status', 'confirmed')->latest('id')->cursor();
    }

    /** Keep hosted receipts identical in Orders and the shopper's maker history. */
    public function storeItems(Checkout $checkout): array
    {
        $snapshot = $checkout->snapshot;

        return array_map(fn ($item) => [
            'title' => $item['title'] ?? 'Store order', 'option' => ($item['option'] ?? null) === 'Default Title' ? null : ($item['option'] ?? null),
            'maker_id' => $snapshot['maker_id'], 'quantity' => $item['quantity'] ?? null,
        ], ! empty($snapshot['lines']) ? $snapshot['lines'] : [$snapshot]);
    }

    public function history(Identity $customer): array
    {
        $purchases = collect();
        $lines = OrderLine::with('order:id,created_at,group_key')->whereHas('order', fn ($q) => $q
            ->forBuyer($customer)->where(['status' => 'paid', 'test_mode' => false, 'review_required' => false]))
            ->whereColumn('quantity', '>', 'refunded_quantity')->whereRaw('unit_price_cents * quantity > discount_cents')
            ->latest('id')->get(['maker_id', 'title', 'order_id', 'quantity', 'refunded_quantity']);
        foreach ($lines->groupBy(fn ($line) => $line->order_id.':'.$line->maker_id) as $items) {
            $line = $items->first();
            $purchases->push(['maker_id' => $line->maker_id,
                'items' => $items->map(fn ($item) => ['title' => $item->title, 'quantity' => $item->quantity - $item->refunded_quantity]),
                'purchased' => $line->order->created_at->setTimezone('America/New_York')->toDateString(),
                'label' => $line->order->group_key === 'shipping' ? 'Marketplace order' : 'Market pickup',
                'receipt' => route('marketplace.public.account.order', $line->order_id)]);
        }
        foreach ($this->storeReceipts($customer) as $checkout) {
            $items = $this->storeItems($checkout);
            $purchases->push(['maker_id' => $checkout->snapshot['maker_id'], 'items' => $items,
                'purchased' => $checkout->paid_at->setTimezone('America/New_York')->toDateString(),
                'label' => $checkout->status === 'partially_refunded' ? 'Shopify receipt · Partial refund' : 'Shopify receipt',
                'receipt' => route('marketplace.public.channel.receipt', $checkout->uuid)]);
        }
        foreach (app(VerifiedMarketSale::class)->receipts($customer->id) as $receipt) {
            $purchases->push(['maker_id' => $receipt['maker_id'], 'items' => $receipt['items'],
                'purchased' => $receipt['date']->setTimezone('America/New_York')->toDateString(), 'label' => 'At the booth']);
        }
        $notes = $this->notes($customer)->latest('id')->get();
        foreach ($notes->where('status', 'confirmed') as $note) {
            $data = $note->payload;
            $purchases->push(['maker_id' => $data['maker_id'], 'items' => [['title' => $data['product']]], 'purchased' => $data['purchased'],
                'label' => self::SOURCES[$data['source']].' · Maker confirmed', 'uuid' => $note->uuid]);
        }
        $makerIds = $purchases->pluck('maker_id')->merge($notes->map(fn ($note) => $note->payload['maker_id']))->unique();
        $makers = Maker::whereIn('id', $makerIds)->get()->keyBy('id');
        $groups = $purchases->sortByDesc('purchased')->groupBy('maker_id');
        $requests = $notes->where('status', '!=', 'confirmed');

        return compact('groups', 'makers', 'requests');
    }
}
