<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\ChannelVariant;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerMessage;
use App\Models\Marketplace\MakerVideo;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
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
        $selections = [];
        $goods = [];
        foreach (array_unique($keys) as $key) {
            if (preg_match('/^listing:([1-9][0-9]{0,18})$/D', $key, $match)) {
                $ids[] = $match[1];
            } elseif (preg_match('/^selection:([1-9][0-9]{0,17})$/D', $key, $match)) {
                $selections[] = $match[1];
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
        if ($selections) {
            $options = ChannelVariant::publiclyVisible()->where('maker_id', $maker->id)->whereKey($selections)
                ->when($lock, fn ($q) => $q->lockForUpdate())->get(['id', 'title', 'snapshot']);
            foreach ($options as $option) {
                $snapshot = $option->snapshot;
                $price = $snapshot['price_cents'] ?? null;
                if (! ($snapshot['available'] ?? false) || ! is_int($price) || $price < 0 || blank($option->title)) {
                    continue;
                }
                $finish = $snapshot['option'] ?? null;
                $card('selection:'.$option->id, $option->title, $finish === 'Default Title' ? null : $finish, $price, false,
                    $snapshot['photo'] ?? null, route('marketplace.public.selected-catalog.visit', $option->id));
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

    /** Resolve a public Short and its exact tagged item. A missing source never prevents sending the question. */
    public function sourceClip(Identity $shopper, Maker $maker, array $item, ?string $source): ?MakerVideo
    {
        $itemUrl = $item['clip_item_url'] ?? $item['url'] ?? null;
        if (! $source || ! $itemUrl || ! preg_match('/^([1-9][0-9]{0,18}):([0-9]{1,10}):([1-9][0-9]{0,18})$/D', $source, $ids)) {
            return null;
        }
        if (app(MakerCommunity::class)->blockedShops($shopper)->where('maker_id', $maker->id)->exists()) {
            return null;
        }
        [, $videoId, $revision, $tagId] = $ids;
        $video = MakerVideo::published()->where('maker_id', $maker->id)->where('format', 'short')
            ->where('source_type', '!=', MakerVideo::YOUTUBE)->where('revision', (int) $revision)->find($videoId);
        $tag = $video?->tags()->where('active', true)->find($tagId);
        if (! $tag || ! $video->isPlayable()) {
            return null;
        }

        if (str_starts_with($item['key'], 'listing:') && 'marketplace:'.substr($item['key'], 8) === $tag->product_key) {
            return $video;
        }
        if (! str_starts_with($tag->product_key, 'editorial:') && ! str_starts_with($tag->product_key, 'everbranch:')) {
            return null;
        }
        $card = app(MakerVideoCatalog::class)->resolve($maker, $tag->product_key, deferShopify: true);
        $linked = $card['preview_url'] ?? $card['href'] ?? null;
        if (! $linked || ($card['affiliate'] ?? false)) {
            return null;
        }

        if (str_starts_with($item['key'], 'listing:')) {
            return 'listing:'.($card['listing_id'] ?? '') === $item['key'] ? $video : null;
        }

        return str_starts_with($tag->product_key, 'editorial:')
            && parse_url($linked, PHP_URL_PATH) === parse_url($itemUrl, PHP_URL_PATH) ? $video : null;
    }

    /** The reference is written inside the same transaction and retry boundary as the message. */
    public function attach(int $message, int $thread, int $maker, array $item, ?int $quantity = null): void
    {
        $this->store($message, [
            'maker_id' => $maker, 'thread_id' => $thread, 'key' => $item['key'], 'title' => $item['title'],
            'price_cents' => $item['unit_price_cents'], 'price_is_from' => $item['price_is_from'], 'quantity' => $quantity,
            ...array_intersect_key($item, ['clip_source' => true]),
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

    public function originalForReply(int $maker, int $thread, int $message): ?int
    {
        $ref = $this->replyReferences($thread)->where('message.id', $message)->first()?->payload;
        $question = (int) ($ref['question_message_id'] ?? 0);

        return ($ref['thread_id'] ?? null) === $thread && ($ref['maker_id'] ?? null) === $maker
            && $this->question($maker, $thread, $question) ? $question : null;
    }

    public function latestReplies(int $maker, int $thread, array $questionIds): array
    {
        if (! $questionIds) {
            return [];
        }

        $pending = array_fill_keys($questionIds, true);
        $replies = [];
        $references = $this->replyReferences($thread)->where('message.id', '>', min($questionIds))->orderByDesc('message.id');
        foreach ($references->cursor() as $row) {
            $ref = $row->payload;
            $question = $ref['question_message_id'] ?? null;
            if (! isset($pending[$question]) || $ref['thread_id'] !== $thread || $ref['maker_id'] !== $maker) {
                continue;
            }
            $replies[$question] = $row->subject_id;
            unset($pending[$question]);
            if (! $pending) {
                break;
            }
        }

        return $replies;
    }

    /** Return eligible question IDs and their timely, explicitly linked reply IDs. */
    public function replyWindows(Identity $shopper, array $questionIds, CarbonImmutable $since, CarbonImmutable $end): array
    {
        $lastQuestion = $end->subHours(48);
        if (! $questionIds || $lastQuestion->lt($since)) {
            return [];
        }
        $questions = DB::table('marketplace_maker_messages as message')
            ->join('marketplace_maker_conversations as thread', 'thread.id', '=', 'message.conversation_id')
            ->join('marketplace_makers as maker', 'maker.id', '=', 'thread.maker_id')
            ->where('thread.identity_id', $shopper->id)->where('maker.status', 'approved')
            ->whereNotIn('thread.maker_id', $shopper->memberships()->select('maker_id'))
            ->where('message.from_maker', false)->whereIntegerInRaw('message.id', $questionIds)
            ->whereBetween('message.created_at', [$since, $lastQuestion])
            ->get(['message.id', 'message.created_at', 'thread.id as thread_id', 'thread.maker_id'])->keyBy('id');
        if ($questions->isEmpty()) {
            return [];
        }

        $windows = array_fill_keys($questions->keys()->all(), []);
        $replies = $this->replyReferences($questions->pluck('thread_id')->unique()->all())
            ->whereBetween('message.created_at', [$questions->min('created_at'), $end])
            ->addSelect(['message.conversation_id', 'message.created_at as sent_at']);
        foreach ($replies->cursor() as $reply) {
            $reference = $reply->payload;
            $question = $questions->get($reference['question_message_id'] ?? null);
            if (! $question || (int) $question->thread_id !== (int) $reply->conversation_id
                || (int) $question->thread_id !== ($reference['thread_id'] ?? null) || (int) $question->maker_id !== ($reference['maker_id'] ?? null)) {
                continue;
            }
            $asked = CarbonImmutable::parse($question->created_at, 'UTC');
            if (CarbonImmutable::parse($reply->sent_at, 'UTC')->between($asked, $asked->addHours(48))) {
                $windows[$question->id][] = $reply->subject_id;
            }
        }

        return $windows;
    }

    private function replyReferences(int|array $thread): \Illuminate\Database\Eloquent\Builder
    {
        return Operation::query()->join('marketplace_maker_messages as message', 'message.id', '=', 'marketplace_operations.subject_id')
            ->whereIntegerInRaw('message.conversation_id', (array) $thread)->where('message.from_maker', true)
            ->where('marketplace_operations.kind', self::KIND)->where('marketplace_operations.status', 'saved')
            ->select(['marketplace_operations.subject_id', 'marketplace_operations.payload']);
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
            $publicItem = $catalog[$ref['key']] ?? null;
            $current = ($publicItem['title'] ?? null) === $ref['title'] ? $publicItem : null;
            $cards[$id] = [
                'title' => $ref['title'], 'maker' => $maker->name, 'quantity' => $ref['quantity'],
                'unit_price_cents' => $ref['price_cents'], 'price_is_from' => $ref['price_is_from'], 'line_total_cents' => null,
                'url' => $current['url'] ?? null, 'image_url' => $current['image_url'] ?? null,
                'question_message_id' => $questions->has($ref['question_message_id'] ?? null) ? $ref['question_message_id'] : null,
                'key' => $ref['key'],
                'clip_item_url' => $publicItem['url'] ?? null,
                'clip_source' => ! isset($ref['question_message_id']) || $questions->has($ref['question_message_id'])
                    ? ($ref['clip_source'] ?? null) : null,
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
