<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;

/** One encrypted journal per marketplace order and maker. No email or SMS transport. */
class OrderCorrespondence
{
    public const KIND = 'maker_order_correspondence';

    public function __construct(private MarketplaceNotifications $notifications, private MakerConversations $conversations) {}

    public function read(int $orderId, int $makerId, Identity $actor, bool $shop): array
    {
        return $this->context($orderId, $makerId, $actor, $shop, false);
    }

    private function context(int $orderId, int $makerId, Identity $actor, bool $shop, bool $lock): array
    {
        $maker = Maker::where('status', 'approved')->findOrFail($makerId);
        if ($shop) {
            abort_unless($actor->memberships()->where('maker_id', $makerId)->where('active', true)->where('role', 'owner')->exists(), 403);
        }
        $query = Order::query()->where('status', 'paid')->where('test_mode', false)->where('review_required', false)
            ->whereHas('lines', fn ($lines) => $lines->where('maker_id', $makerId));
        if (! $shop) {
            $query->forBuyer($actor);
        }
        $order = $query->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($orderId);
        $email = strtolower(trim((string) ($order->customer['email'] ?? '')));
        abort_unless(filter_var($email, FILTER_VALIDATE_EMAIL) && hash_equals((string) $order->email_hash, hash('sha256', $email)), 404);
        $buyer = Identity::where('active', true)->where('email', $email)
            ->when($order->identity_id !== null, fn ($query) => $query->whereKey($order->identity_id))->first();
        abort_unless($shop || $buyer?->id === $actor->id, 403);
        $uuid = Uuid::uuid5(Uuid::NAMESPACE_URL, self::KIND.':'.$orderId.':'.$makerId)->toString();
        $entry = Operation::where('kind', self::KIND)->where('uuid', $uuid)->where('subject_id', $orderId)
            ->when($lock, fn ($q) => $q->lockForUpdate())->first();
        $journal = $entry?->payload ?? ['maker' => $makerId, 'buyer' => $buyer?->id, 'hash' => $order->email_hash,
            'enabled' => false, 'contact' => [], 'events' => [], 'requests' => []];
        abort_unless($journal['maker'] === $makerId && hash_equals($order->email_hash, $journal['hash'])
            && (! $journal['buyer'] || $journal['buyer'] === $buyer?->id), 404);
        $lines = $order->lines()->where('maker_id', $makerId)->get();
        $pickup = str_starts_with($order->group_key, 'pickup:');
        $active = $lines->contains(fn ($line) => $line->quantity > $line->refunded_quantity && $line->fulfillment_status !== 'fulfilled');
        $canChat = $buyer && $this->conversations->contactable($maker, $buyer)
            && ! $this->conversations->pair($buyer->id, $makerId)->whereNotNull('stopped_at')->exists();
        $collector = $this->collector($journal['contact'], $maker);
        if (! $lock) {
            $events = collect($journal['events'])->filter(fn ($event) => $shop || $event['type'] === 'message')->values();
            $contact = $pickup && ($active || ! $shop) ? $journal['contact'] : [];
            $enabled = $journal['enabled'];
            $collectorChat = $shop && $active && $collector && ($contact['accepted'] ?? false);
            $orderItems = app(ConversationProducts::class)->forOrder($maker, $order, $lines);

            return compact('order', 'maker', 'collectorChat', 'shop', 'email', 'events', 'contact', 'enabled', 'active', 'pickup', 'canChat', 'lines', 'orderItems');
        }

        return compact('order', 'maker', 'collector', 'buyer', 'entry', 'journal', 'uuid', 'active', 'pickup', 'canChat', 'lines');
    }

    public function append(int $orderId, int $makerId, Identity $actor, bool $shop, array $data): void
    {
        DB::transaction(function () use ($orderId, $makerId, $actor, $shop, $data) {
            $context = $this->context($orderId, $makerId, $actor, $shop, true);
            $journal = $context['journal'];
            $request = $actor->id.':'.($shop ? 'shop' : 'buyer').':'.$data['request_id'];
            if (isset($journal['requests'][$request])) {
                return;
            }
            $action = $data['action'];
            $this->checkCode($context['order'], implode(' ', array_intersect_key($data, array_flip(['name', 'phone', 'email', 'body']))));
            $buyer = $context['buyer'];
            $journal['buyer'] ??= $buyer?->id;
            if ($action === 'allow' || $action === 'stop') {
                abort_if($shop || ($action === 'allow' && ! $context['canChat']), 403);
                $journal['enabled'] = $action === 'allow';
            } elseif ($action === 'contact' || $action === 'remove') {
                abort_if($shop || ! $context['pickup'] || ($action === 'contact' && ! $context['active']), 403);
                if ($entry = $context['entry']) {
                    $this->notifications->clearPickupChat($entry->id);
                }
                $journal['contact'] = $action === 'remove' ? [] : [
                    'name' => $data['name'], 'email' => $data['email'] ?? null, 'phone' => $data['phone'] ?? null,
                    'shared_at' => now()->toIso8601String(), 'key' => (string) Uuid::uuid4(),
                    'invited' => ! empty($data['invite']), 'accepted' => false,
                    'authorize_name' => ! empty($data['authorize_name']) && (bool) preg_match('/\p{L}/u', $data['name']),
                ];
            } elseif ($action === 'collector') {
                abort_unless($shop && $context['pickup'] && $context['active'] && $context['collector']
                    && ($journal['contact']['accepted'] ?? false) && ($data['recipient'] ?? null) === $journal['contact']['key'], 403);
                $journal['events'][] = ['from_shop' => true, 'type' => 'collector', 'actor' => $actor->id,
                    'key' => $journal['contact']['key'], 'body' => trim($data['body']), 'time' => now()->toIso8601String()];
            } else {
                abort_unless($action === 'message' || ($shop && in_array($action, ['call', 'email', 'note'], true)), 403);
                if ($action === 'message') {
                    abort_unless($context['canChat'] && $journal['enabled'], 403);
                }
                $journal['events'][] = ['from_shop' => $shop, 'type' => $action, 'actor' => $actor->id,
                    'body' => trim($data['body']), 'time' => now()->toIso8601String()];
            }
            $journal['requests'][$request] = true;
            $entry = $context['entry'] ?? new Operation(['kind' => self::KIND, 'subject_id' => $orderId,
                'uuid' => $context['uuid'], 'status' => 'saved']);
            $entry->payload = $journal;
            $recipient = $action === 'contact' ? $this->collector($journal['contact'], $context['maker']) : null;
            if ($recipient && $recipient->id !== $actor->id) {
                $journal['contact']['identity'] = $recipient->id;
                $entry->payload = $journal;
            }
            $entry->save();
            if ($recipient && $recipient->id !== $actor->id) {
                $this->notifications->pickupChat($recipient, $entry->id, $entry->uuid.':'.$request);
            } elseif ($action === 'collector') {
                $this->notifications->pickupChat($context['collector'], $entry->id, $entry->uuid.':'.$request);
            }
            if ($action === 'message') {
                $this->notifications->orderMessage($buyer, $context['maker'], $orderId, $shop, $entry->uuid.':'.$request);
            }
        }, 3);
    }

    /**
     * Fetch name pickup hints once per page without exposing contact details.
     * Collection still requires rechecking consent under the order and journal locks.
     */
    public function namePickupLines(iterable $lines): array
    {
        $ready = [];
        foreach ($lines as $line) {
            $order = $line->order;
            if (! $order->test_mode && $order->canShowPickupCode($line)) {
                $uuid = Uuid::uuid5(Uuid::NAMESPACE_URL, self::KIND.':'.$order->id.':'.$line->maker_id)->toString();
                $ready[$uuid][] = $line;
            }
        }
        if (! $ready) {
            return [];
        }
        $offers = [];
        foreach (Operation::where('kind', self::KIND)->whereIn('uuid', array_keys($ready))->get(['uuid', 'subject_id', 'payload']) as $entry) {
            $journal = $entry->payload;
            foreach ($ready[$entry->uuid] as $line) {
                if ((int) $entry->subject_id === $line->order_id && ! empty($journal['contact']['authorize_name'])
                    && $journal['maker'] === $line->maker_id && hash_equals((string) $line->order->email_hash, $journal['hash'])) {
                    $offers[$line->id] = true;
                }
            }
        }

        return $offers;
    }

    public function verifyNamePickup(OrderLine $line, array $data): void
    {
        abort_unless(DB::transactionLevel() > 0 && ! empty($data['name_confirmed']) && empty($data['pickup_code']), 422);
        $actor = Identity::where('active', true)->find($data['maker_identity_id'] ?? 0);
        abort_unless($actor, 403);
        $context = $this->context($line->order_id, $line->maker_id, $actor, true, true);
        $contact = $context['journal']['contact'];
        $entered = Str::lower(Str::squish((string) ($data['collector_name'] ?? '')));
        abort_unless($context['pickup'] && $context['active'] && $context['buyer']
            && $context['journal']['buyer'] === $context['buyer']->id && $context['buyer']->id !== $actor->id
            && $context['order']->canShowPickupCode($line) && ! empty($contact['authorize_name'])
            && $entered !== '' && hash_equals(Str::lower(Str::squish($contact['name'])), $entered),
            422, 'Name pickup could not be confirmed. Use the pickup code or ask the buyer to update this order.');
    }

    private function collector(array $contact, Maker $maker): ?Identity
    {
        if (empty($contact['invited']) || empty($contact['email'])) {
            return null;
        }
        $actor = Identity::where('active', true)->where('email', strtolower($contact['email']))
            ->when(isset($contact['identity']), fn ($q) => $q->whereKey($contact['identity']))->first();
        if (! $actor || ! $this->conversations->contactable($maker, $actor)
            || $this->conversations->pair($actor->id, $maker->id)->whereNotNull('stopped_at')->exists()) {
            return null;
        }

        return $actor;
    }

    /** A designated collector can only read messages explicitly addressed to this invitation. */
    public function pickupChat(int $id, Identity $actor, ?array $data = null): array
    {
        return DB::transaction(function () use ($id, $actor, $data) {
            $orderId = Operation::where('kind', self::KIND)->whereKey($id)->value('subject_id');
            abort_unless($orderId, 404);
            $order = Order::where('status', 'paid')->where('test_mode', false)->where('review_required', false)
                ->where('group_key', 'like', 'pickup:%')->lockForUpdate()->findOrFail($orderId);
            $entry = Operation::where('kind', self::KIND)->where('subject_id', $orderId)->lockForUpdate()->findOrFail($id);
            $journal = $entry->payload;
            $contact = $journal['contact'];
            $maker = Maker::where('status', 'approved')->findOrFail($journal['maker']);
            abort_unless(($contact['identity'] ?? null) === $actor->id && $this->collector($contact, $maker)?->id === $actor->id
                && hash_equals($order->email_hash, $journal['hash'])
                && (! $order->identity_id || $order->identity_id === $journal['buyer'])
                && $order->lines()->where('maker_id', $maker->id)->whereColumn('quantity', '>', 'refunded_quantity')
                    ->where('fulfillment_status', '!=', 'fulfilled')->exists(), 404);

            if ($data) {
                $key = 'collector:'.$actor->id.':'.$data['request_id'];
                abort_unless($data['recipient'] === $contact['key'], 409);
                if (isset($journal['requests'][$key])) {
                    return [];
                }
                if ($data['action'] === 'message') {
                    abort_unless($contact['accepted'], 403);
                    $this->checkCode($order, $data['body']);
                    $journal['events'][] = ['from_shop' => false, 'type' => 'collector', 'actor' => $actor->id,
                        'key' => $contact['key'], 'body' => trim($data['body']), 'time' => now()->toIso8601String()];
                    $this->notifications->orderMessage($actor, $maker, $order->id, false, $entry->uuid.':'.$key);
                } elseif ($data['action'] === 'accept') {
                    $journal['contact']['accepted'] = true;
                } else {
                    $journal['contact'] = [];
                    $this->notifications->clearPickupChat($entry->id);
                }
                $journal['requests'][$key] = true;
                $entry->payload = $journal;
                $entry->save();

                return [];
            }
            $events = collect($journal['events'])->where('type', 'collector')->whereStrict('key', $contact['key']);

            return ['shopName' => $maker->name, 'accepted' => $contact['accepted'], 'recipient' => $contact['key'], 'events' => $events];
        });
    }

    private function checkCode(Order $order, string $value): void
    {
        if (str_starts_with($order->group_key, 'pickup:')) {
            $text = preg_replace('/[^A-Z0-9]/', '', strtoupper($value));
            foreach ($order->lines as $line) {
                abort_if(str_contains($text, app(MarketplaceFulfillment::class)->pickupCode($line)), 422, 'Keep pickup codes private.');
            }
        }
    }
}
