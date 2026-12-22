<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerMessage;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use Illuminate\Support\Str;

/** Exact, public catalog references for authorized conversations. Never infer an item from message text. */
final class ConversationProducts
{
    private const KIND = 'maker_message_product';

    private function catalog(Maker $maker, array $keys, bool $lock = false): array
    {
        if (! $keys || $maker->status !== 'approved') {
            return [];
        }

        $store = app(MarketplaceAccess::class)->store();
        $cards = [];
        $ids = [];
        $goods = [];
        foreach (array_unique($keys) as $key) {
            if (preg_match('/^listing:([1-9][0-9]{0,18})$/D', $key, $match)) {
                $ids[] = $match[1];
            } elseif (str_starts_with($key, 'good:')) {
                $goods[$key] = true;
            }
        }
        $card = function ($key, $title, $option, $price, $from, $photo, $url) use ($store, $maker, &$cards) {
            $cards[$key] = [
                'key' => $key, 'title' => $title.(filled($option) ? ' ('.$option.')' : ''),
                'maker' => $maker->name, 'unit_price_cents' => (int) $price, 'price_is_from' => $from,
                'quantity' => null, 'line_total_cents' => null, 'url' => $url,
                'image_url' => OrderEmailItem::publicPhoto($store, $maker, $photo),
            ];
        };
        if ($ids) {
            $listings = Listing::publiclyVisible()->where('maker_id', $maker->id)->whereKey($ids)
                ->when($lock, fn ($q) => $q->lockForUpdate())->get();
            foreach ($listings as $item) {
                $card('listing:'.$item->id, $item->title, $item->variant_label, $item->price_cents, false,
                    $item->images[0] ?? null, route('marketplace.public.product', $item->slug));
            }
        }
        if ($goods) {
            foreach (app(EditorialShopCatalog::class)->reviewedFor($maker) as $item) {
                $key = 'good:'.$item['slug'];
                if (isset($goods[$key]) && empty($item['affiliate']) && $item['purchase_mode'] === 'checkout') {
                    $card($key, $item['title'], $item['variant_label'] ?? null, $item['price_cents'], $item['price_is_from'] ?? false,
                        $item['photo_url'], route('marketplace.public.shop.good', [$maker->slug, $item['slug']]));
                }
            }
        }

        return $cards;
    }

    public function preview(Identity $shopper, Maker $maker, string $key, bool $lock = false): ?array
    {
        $item = $this->catalog($maker, [$key], $lock)[$key] ?? null;
        if (! $item) {
            return null;
        }
        $item['stamp'] = hash_hmac('sha256', json_encode([$shopper->id, $maker->id, $item], JSON_THROW_ON_ERROR), config('app.key'));

        return $item;
    }

    /** The reference is written inside the same transaction and retry boundary as the message. */
    public function attach(int $message, int $thread, int $maker, array $item, ?int $quantity = null): void
    {
        $this->store($message, [
            'maker_id' => $maker, 'thread_id' => $thread, 'key' => $item['key'], 'title' => $item['title'],
            'price_cents' => $item['unit_price_cents'], 'price_is_from' => $item['price_is_from'], 'quantity' => $quantity,
        ]);
    }

    public function question(int $maker, int $thread, int $message): ?array
    {
        if ($message < 1 || ! MakerMessage::where('conversation_id', $thread)->where('from_maker', false)->whereKey($message)->exists()) {
            return null;
        }

        $ref = Operation::where('kind', self::KIND)->where('subject_id', $message)->first()?->payload;

        return ($ref['thread_id'] ?? null) === $thread && ($ref['maker_id'] ?? null) === $maker ? $ref : null;
    }

    public function attachReply(int $message, int $question, array $ref): void
    {
        $this->store($message, array_replace($ref, ['quantity' => null, 'question_message_id' => $question]));
    }

    private function store(int $message, array $ref): void
    {
        Operation::create([
            'uuid' => (string) Str::uuid(), 'kind' => self::KIND, 'connection_id' => 0, 'subject_id' => $message,
            'status' => 'saved', 'payload' => $ref,
        ]);
    }

    /** Only the explicitly attached item can appear. Delisting removes its current picture and link. */
    public function forMessages(Maker $maker, int $threadId, iterable $messageIds): array
    {
        $rows = Operation::where('kind', self::KIND)->whereIn('subject_id', collect($messageIds))->get(['subject_id', 'payload']);
        $refs = $rows->mapWithKeys(fn ($row) => [$row->subject_id => $row->payload])
            ->filter(fn ($ref) => $ref['thread_id'] === $threadId && $ref['maker_id'] === $maker->id);
        $catalog = $this->catalog($maker, $refs->pluck('key')->all());
        $questionIds = $refs->pluck('question_message_id')->filter()->unique();
        $questions = $questionIds->isEmpty() ? collect() : MakerMessage::where('conversation_id', $threadId)
            ->where('from_maker', false)->whereKey($questionIds->all())->pluck('id')->flip();
        $cards = [];
        foreach ($refs as $id => $ref) {
            $current = $catalog[$ref['key']] ?? null;
            if (($current['title'] ?? null) !== $ref['title']) {
                $current = null;
            }
            $cards[$id] = [
                'title' => $ref['title'], 'maker' => $maker->name, 'quantity' => $ref['quantity'],
                'unit_price_cents' => $ref['price_cents'], 'price_is_from' => $ref['price_is_from'], 'line_total_cents' => null,
                'url' => $current['url'] ?? null, 'image_url' => $current['image_url'] ?? null,
                'question_message_id' => $questions->has($ref['question_message_id'] ?? null) ? $ref['question_message_id'] : null,
            ];
        }

        return $cards;
    }

    public function forOrder(Maker $maker, Order $order, iterable $lines): array
    {
        $lines = collect($lines)->filter(fn ($line) => (int) $line->order_id === $order->id && (int) $line->maker_id === $maker->id);
        $listings = Listing::publiclyVisible()->where('maker_id', $maker->id)->whereKey($lines->pluck('listing_id'))->get()->keyBy('id');
        $store = app(MarketplaceAccess::class)->store();
        $order->loadMissing('checkout');
        $cards = [];
        foreach ($lines as $line) {
            $line->setRelation('maker', $maker);
            $card = OrderEmailItem::snapshot($order, $store, $line);
            if (! $card) {
                continue;
            }
            $listing = $listings->get($line->listing_id);
            $card['url'] = $listing ? route('marketplace.public.product', $listing->slug) : null;
            $card['image_url'] = $listing ? ($card['image_url'] ?? OrderEmailItem::publicPhoto($store, $maker, $listing->images[0] ?? null)) : null;
            $cards[] = $card;
        }

        return $cards;
    }
}
