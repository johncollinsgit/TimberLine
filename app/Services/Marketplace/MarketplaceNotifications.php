<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;
use App\Models\Marketplace\ProductReview;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MarketplaceNotifications
{
    public const MESSAGES = ['maker_chat', 'shopper_chat', 'market_question', 'market_answer', 'buyer_order_message', 'maker_order_message', 'pickup_contact_chat'];

    public const SHOPPER_CHAT_MESSAGE = 'A maker sent you a private message.';

    public const PRODUCT_REVIEW_DECISION = 'product_review_decision';

    public const QUALITY_REVIEW = 'maker_quality_review';

    public const MAKER_PAGE_APPROVED = 'maker_page_approved';

    public const MAKER_INVITATION = 'maker_invitation';

    public const MAKER_BOOTH = 'maker_booth';

    public function __construct(private ConversationAlerts $conversationAlerts) {}

    public function alerts(Identity $identity): Builder
    {
        return $this->conversationAlerts->visible($this->inbox($identity), $this->conversationAlerts->preferences($identity));
    }

    public function inbox(Identity $identity): Builder
    {
        return DB::table('marketplace_customer_notifications')
            ->where('identity_id', $identity->id)
            ->where(fn ($q) => $q->where('kind', '!=', 'vendor_weather')->orWhereIn('subject_id', MarketAudience::vendorDates($identity)))
            ->where(fn ($q) => $q->where('kind', '!=', 'pickup_weather')->orWhereIn('subject_id', Order::forBuyer($identity)->select('id')))
            ->where(fn ($q) => $q->whereNotIn('kind', ['market_question', 'market_answer'])
                ->orWhereIn('subject_id', MarketOrganizerChat::noticeThreads($identity)))
            ->where(fn ($q) => $q->where('kind', '!=', 'application_review')->orWhereIn('subject_id',
                MarketOrganizer::select('market_id')->where('identity_id', $identity->id)->where('status', 'approved')
                    ->whereHas('market', fn ($market) => $market->whereNull('superseded_by_market_id'))))
            // Application review notices use maker_id as the organizer's review target.
            ->where(fn ($q) => $q->where('kind', 'application_review')->orWhereNull('maker_id')->orWhereIn('maker_id', Membership::select('maker_id')
                ->where('identity_id', $identity->id)->where('role', 'owner')->where('active', true)))
            ->where(fn ($q) => $q->where('kind', '!=', self::MAKER_PAGE_APPROVED)
                ->orWhereIn('maker_id', Maker::where('status', 'approved')->select('id')))
            ->when(config('marketplace.top_maker_preview'),
                fn ($q) => $q->where(fn ($notices) => $notices->where('kind', '!=', self::QUALITY_REVIEW)
                    ->orWhereIn('maker_id', Maker::where('status', 'approved')->select('id'))),
                fn ($q) => $q->where('kind', '!=', self::QUALITY_REVIEW))
            ->where(fn ($q) => $q->where('kind', '!=', 'buyer_order_message')->orWhereIn('subject_id',
                Order::forBuyer($identity)->where('status', 'paid')->where('review_required', false)->where('test_mode', false)->select('id')))
            ->where(fn ($q) => $q->where('kind', '!=', self::MAKER_BOOTH)->orWhereExists(fn ($roster) => $roster->selectRaw('1')
                ->from('marketplace_market_makers as roster')->join('marketplace_markets as market', 'market.id', '=', 'roster.market_id')
                ->whereColumn('roster.market_id', 'marketplace_customer_notifications.subject_id')
                ->whereColumn('roster.maker_id', 'marketplace_customer_notifications.maker_id')
                ->where('roster.status', 'approved')->where('market.status', 'published')
                ->whereIn('roster.maker_id', Maker::where('status', 'approved')->select('id'))
                ->whereNull('market.superseded_by_market_id')->where('market.ends_at', '>', now())))
            ->where(fn ($q) => $q->whereNotIn('kind', ['pickup_ready', 'pickup_collected', 'pickup_reminder', 'pickup_option', 'return_update'])->orWhereIn('subject_id',
                Order::select('id')->where('email_hash', hash('sha256', $identity->email))))
            ->where(fn ($q) => $q->where('kind', '!=', 'pickup_booth')->orWhereIn('subject_id',
                OrderLine::select('id')->whereIn('order_id', Order::forBuyer($identity)->where('test_mode', false)->select('id'))))
            ->where(fn ($q) => $q->whereNotIn('kind', ['video_question', 'video_reply'])
                ->orWhereIn('subject_id', VideoComments::visible()->forParticipant($identity)->select('id')))
            ->where(fn ($q) => $q->whereNotIn('kind', ['community_like', 'community_reply', 'social_recommendation'])
                ->orWhereIn('subject_id', CommunityEntry::visible($identity)->forParticipant($identity)->select('id')))
            ->where(fn ($q) => $q->where('kind', '!=', 'community_review')
                ->orWhereIn('subject_id', CommunityEntry::circleAccess($identity)->select('id')))
            ->where(function ($query) use ($identity) {
                $query->where('kind', '!=', self::PRODUCT_REVIEW_DECISION);
                if (config('marketplace.product_reviews')) {
                    $query->orWhereIn('subject_id', ProductReview::decidedFor($identity)->select('id'));
                }
            });
    }

    /** Only attach public excerpts to the matching recipient's already-scoped inbox rows. */
    public function videoDiscussions(Identity $identity, Collection $inbox): Collection
    {
        $notices = $inbox->filter(fn ($row) => in_array($row->kind, ['video_reply', 'video_question'], true)
            || ($row->kind === 'community_review' && $row->event_key === $this->deliveryKey('community_review', $row->subject_id.':published')));
        if ($notices->isEmpty()) {
            return collect();
        }

        $entries = VideoComments::visible()->forParticipant($identity)->whereKey($notices->pluck('subject_id'))
            ->with('video.maker:id,name,slug,image_url')
            ->get(['id', 'video_id', 'identity_id', 'parent_id', 'body', 'public_name'])->keyBy('id');

        return $notices->keyBy('event_key')->map(function ($notice) use ($entries, $identity) {
            $entry = $entries->get($notice->subject_id);
            if (! $entry || ($notice->kind === 'community_review' && $entry->identity_id !== $identity->id)) {
                return null;
            }

            return $entry->video->commentsEnabled() && $entry->video->isPlayable() ? $entry : null;
        })->filter();
    }

    /** Load one inbox page at a time. Keep declined and removed text out of the inbox. */
    public function storyDiscussions(Identity $identity, Collection $inbox): Collection
    {
        $notices = $inbox->where('identity_id', $identity->id)
            ->whereIn('kind', ['community_reply', 'community_like', 'community_review']);
        if ($notices->isEmpty()) {
            return collect();
        }

        $public = CommunityEntry::visible($identity)->forParticipant($identity)->whereKey($notices->pluck('subject_id'))
            ->get(['id', 'identity_id', 'parent_id', 'status', 'public_name', 'published_at', 'body', 'story_context'])->keyBy('id');
        $privateIds = $notices->where('kind', 'community_review')->pluck('subject_id')->diff($public->keys());
        $private = $privateIds->isEmpty() ? collect() : CommunityEntry::circleAccess($identity)->whereKey($privateIds)->whereNull('video_id')
            ->where('identity_id', $identity->id)->whereIn('status', ['rejected', 'hidden'])
            ->get(['id', 'identity_id', 'parent_id', 'status'])->keyBy('id');

        return $notices->keyBy('event_key')->map(function ($notice) use ($identity, $public, $private) {
            $entry = $public->get($notice->subject_id);
            if ($notice->kind === 'community_review') {
                $entry ??= $private->get($notice->subject_id);

                return $entry && $entry->identity_id === $identity->id
                    && $notice->event_key === $this->deliveryKey('community_review', $entry->id.':'.$entry->status)
                    ? $entry : null;
            }

            return $entry;
        })->filter();
    }

    /** One aggregate for the bell and inbox, scoped again for the active shop's tab. */
    public function badges(\Illuminate\Http\Request $request, ?int $shop = null): ?object
    {
        if (! $request->routeIs('marketplace.public.*') || ! $request->session()->has('marketplace_identity')) {
            return null;
        }
        $identity = app(MarketplaceAccess::class)->identity($request);
        if (! $identity) {
            return null;
        }

        $unread = $this->inbox($identity)->whereNull('read_at');
        $counts = (clone $unread)
            ->selectRaw('COUNT(*) as total, COUNT(CASE WHEN kind IN ('.implode(',', array_fill(0, count(self::MESSAGES), '?')).') THEN 1 END) as chats', self::MESSAGES)
            ->selectRaw("COUNT(CASE WHEN kind = 'maker_chat' AND maker_id = ? THEN 1 END) as shop_chats", [$shop])
            ->first();
        $preferences = $counts->total > 0 ? $this->conversationAlerts->preferences($identity) : [];
        if ($preferences) {
            $counts->total = $this->conversationAlerts->visible($unread, $preferences)->count();
        }

        return $counts;
    }

    /** A private discussion may continue after its author or another participant leaves. */
    private function canReceiveDiscussion(CommunityEntry $item, int $recipient): bool
    {
        if ($item->video_id) {
            return true;
        }
        $circles = app(MakerCircles::class);
        $circleId = $circles->circleForEntry($item);
        if (! $circleId) {
            return true;
        }
        $person = Identity::where('active', true)->find($recipient);

        return $person && $circles->canRead($circleId, $person);
    }

    public function communityLike(CommunityEntry $item, Identity $viewer, bool $liked): void
    {
        if ($item->identity_id === $viewer->id) {
            return;
        }
        $event = $viewer->id.':'.$item->id;
        if ($liked) {
            if (! $this->canReceiveDiscussion($item, $item->identity_id)) {
                return;
            }
            $this->record($item->identity_id, 'community_like', $event, $item->id, null, $item->parent_id ? 'Someone liked your comment.' : 'Someone liked your post.');
        } else {
            DB::table('marketplace_customer_notifications')->where('identity_id', $item->identity_id)
                ->where('event_key', $this->deliveryKey('community_like', $event))->delete();
        }
    }

    public function communityReviewed(CommunityEntry $item): void
    {
        if (! $this->canReceiveDiscussion($item, $item->identity_id)) {
            return;
        }
        $this->record($item->identity_id, 'community_review', $item->id.':'.$item->status, $item->id, null, match ($item->status) {
            'published' => 'Your community contribution was published.',
            'hidden' => 'Your community contribution was taken down.',
            'rejected' => 'Your community contribution was declined.',
        });
        if ($item->video_id) {
            if ($item->status === 'published') {
                if (! $item->parent_id) {
                    $this->notifyOwners($item->video->maker, 'video_question', (string) $item->id, 'New comment on your video.', $item->identity_id, $item->id, $item->video_id);
                } elseif ($item->parent->identity_id !== $item->identity_id) {
                    $this->record($item->parent->identity_id, 'video_reply', (string) $item->id, $item->id, null, 'Someone replied to your video comment.', $item->video_id);
                }
            }

            return;
        }
        if ($item->status === 'published' && $item->reply_to_id) {
            $recipient = $item->question->identity_id;
            if ($recipient !== $item->identity_id && $this->canReceiveDiscussion($item, $recipient)) {
                $this->record($recipient, 'community_reply', (string) $item->id, $item->id, null, 'Someone replied to your comment.');
            }

            return;
        }
        if ($item->status === 'published' && $item->parent_id && $item->parent->identity_id !== $item->identity_id
            && $this->canReceiveDiscussion($item, $item->parent->identity_id)) {
            $this->record($item->parent->identity_id, 'community_reply', (string) $item->id, $item->id, null, 'Someone commented on your post.');
        }
    }

    public function productReviewDecision(ProductReview $review): void
    {
        $kind = self::PRODUCT_REVIEW_DECISION;
        $notices = DB::table('marketplace_customer_notifications')
            ->where(['identity_id' => $review->identity_id, 'kind' => $kind, 'subject_id' => $review->id]);
        $message = match ($review->status) {
            'published' => 'Your review was approved.',
            'rejected' => 'Your review wasn’t published.',
            'hidden' => 'Your review was taken down.',
            default => null,
        };
        if ($message === null) {
            $notices->delete();

            return;
        }

        $event = $review->id.':'.$review->status;
        $notices->where('event_key', '!=', $this->deliveryKey($kind, $event))->delete();
        $this->record($review->identity_id, $kind, $event, $review->id, null, $message);
    }

    /** A verified catalog title may appear here. Keep message text and shopper names in the conversation. */
    public function conversation(int $shopper, int $maker, int $thread, ?int $message, bool $fromMaker, ?string $productTitle = null): void
    {
        $title = Str::limit(Str::squish($productTitle ?? ''), 225);
        if ($fromMaker) {
            $this->record($shopper, 'shopper_chat', (string) $message, $maker, null,
                $title === '' ? self::SHOPPER_CHAT_MESSAGE : 'Reply about '.$title);

            return;
        }
        $label = match (true) {
            $message === null => 'A shopper invited your shop to start a conversation.',
            $title !== '' => 'Question about '.$title,
            default => 'Your shop received a private message.',
        };
        $this->notifyOwners(Maker::findOrFail($maker), 'maker_chat', $message ? (string) $message : 'invite:'.$thread, $label, subject: $thread);
    }

    public function readConversation(Identity $reader, bool $fromMaker, int $maker, int $thread, array $displayed, bool $includeInvite = true): void
    {
        $kind = $fromMaker ? 'maker_chat' : 'shopper_chat';
        $keys = array_map(fn ($id) => $this->deliveryKey($kind, (string) $id), $displayed);
        if ($fromMaker && $includeInvite) {
            $keys[] = $this->deliveryKey($kind, 'invite:'.$thread);
        }
        $this->inbox($reader)->where('kind', $kind)->where('subject_id', $fromMaker ? $thread : $maker)
            ->whereIn('event_key', $keys)->whereNull('read_at')->update(['read_at' => now()]);
    }

    public function conversationDestination(Identity $reader, string $key): ?array
    {
        $notice = $this->inbox($reader)->where('event_key', $key)->whereIn('kind', ['maker_chat', 'shopper_chat'])->first();
        if (! $notice) {
            return null;
        }

        $toShop = $notice->kind === 'maker_chat';
        $thread = DB::table('marketplace_maker_conversations')
            ->when($toShop,
                fn ($q) => $q->where('id', $notice->subject_id)->where('maker_id', $notice->maker_id),
                fn ($q) => $q->where('identity_id', $reader->id)->where('maker_id', $notice->subject_id))
            ->first();
        if (! $thread) {
            return null;
        }

        $route = $toShop ? 'marketplace.public.maker.conversation' : 'marketplace.public.account.maker-messages';
        $params = ['id' => $thread->maker_id] + ($toShop ? ['threadId' => $thread->id] : []);
        if ($toShop && hash_equals($key, $this->deliveryKey('maker_chat', 'invite:'.$thread->id))) {
            return [$route, $params];
        }

        // Existing notice keys are derived from the incoming message ID. Search only this
        // recipient's conversation, skip newer writes, and never load any message text.
        $message = DB::table('marketplace_maker_messages')->select('id')
            ->where('conversation_id', $thread->id)->where('from_maker', ! $toShop)
            ->when($notice->chat_message_id ?? null, fn ($query, $id) => $query->where('id', $id))
            ->where('created_at', '<=', $notice->created_at)->lazyByIdDesc()
            ->first(fn ($row) => hash_equals($key, $this->deliveryKey($notice->kind, (string) $row->id)));

        return $message ? [$route, $params + ['message' => $message->id]] : null;
    }

    public function organizerChat(int $recipient, bool $asTeam, int $thread, int $line): void
    {
        $this->record($recipient, $asTeam ? 'market_answer' : 'market_question', (string) $line, $thread, null,
            $asTeam ? 'An organizer replied to your market question.' : 'A shopper sent a private market question.');
    }

    public function readOrganizerChat(Identity $reader, bool $asTeam, int $thread, array $displayed): void
    {
        if (! $displayed) {
            return;
        }
        $kind = $asTeam ? 'market_question' : 'market_answer';
        $keys = array_map(fn ($id) => $this->deliveryKey($kind, (string) $id), $displayed);
        $this->inbox($reader)->where('kind', $kind)->where('subject_id', $thread)
            ->whereIn('event_key', $keys)->whereNull('read_at')->update(['read_at' => now()]);
    }

    public function followed(Identity $shopper, Maker $maker): void
    {
        $this->notifyOwners($maker, 'follow', $shopper->id.':'.$maker->id, 'A customer followed '.$maker->name.'.', $shopper->id);
    }

    public function topEight(Identity $shopper, Maker $maker, bool $shared): void
    {
        if ($shared) {
            $this->notifyOwners($maker, 'top_eight', $shopper->id.':'.$maker->id, 'A customer added '.$maker->name.' to a shared Top 8.', $shopper->id);
        }
    }

    public function makerInvited(Maker $maker, Market $market, int $auditId): void
    {
        $this->notifyOwners($maker, self::MAKER_INVITATION, (string) $auditId,
            'Your shop was invited to '.$market->name.' · '.$market->dateLabel().'.', subject: $market->id);
    }

    public function makerPageApproved(Maker $maker): void
    {
        $this->notifyOwners($maker, self::MAKER_PAGE_APPROVED, (string) $maker->id, $maker->name.' is live.');
    }

    public function makerBoothChanged(Maker $maker, Market $market): void
    {
        $message = Str::limit($market->name, 70).' · '.Str::limit($maker->name, 70).' · Booth updated';
        $this->notifyOwners($maker, self::MAKER_BOOTH, $market->id.':'.$maker->id, $message, subject: $market->id, refresh: true);
    }

    public function applicationDecision(Maker $maker, Market $market, string $decision, int $auditId): void
    {
        foreach ($maker->memberships()->where('active', true)->where('role', 'owner')->pluck('identity_id') as $recipient) {
            $this->record($recipient, 'application_result', (string) $auditId, $market->id, $maker->id, $market->name.' · '.$decision);
        }
    }

    public function applicationChanged(Market $market, Maker $maker, string $status, int $auditId): void
    {
        $action = match ($status) {
            'submitted' => 'applied to',
            'confirmed' => 'confirmed for',
            'withdrawn' => 'withdrew from',
            default => 'updated their application for',
        };
        $message = Str::limit($maker->name, 80).' '.$action.' '.Str::limit($market->name, 120).'.';
        foreach ($market->organizers()->where('status', 'approved')->pluck('identity_id') as $recipient) {
            $this->record($recipient, 'application_review', (string) $auditId, $market->id, $maker->id, $message);
        }
    }

    public function pickupMilestone(OrderLine $line, string $action): void
    {
        $order = $line->order;
        if (! str_starts_with((string) $order->group_key, 'pickup:') || ! in_array($action, ['ready', 'collected'], true)) {
            return;
        }
        if ($line->fulfillment_status !== ($action === 'ready' ? 'ready' : 'fulfilled')) {
            return;
        }
        $description = $action === 'ready' ? ' is ready for pickup.' : ' was collected.';
        if ($action === 'ready' && $line->eventPickup && EventBooths::collectingAtEvent($order, $line, $line->eventPickup)
            && ($booth = app(EventBooths::class)->current($line->eventPickup->market_id, $line->maker_id))) {
            $description = ' is ready for pickup · '.$booth;
        }
        $this->pickupOrderNotice($line, 'pickup_'.$action, (string) $line->id, \Illuminate\Support\Str::limit($line->title, 120).$description);
    }

    public function pickupOrderNotice(OrderLine $line, string $kind, string $event, string $message): bool
    {
        $order = $line->order;
        $email = strtolower(trim((string) ($order->customer['email'] ?? '')));
        if ($email === '' || ! hash_equals((string) $order->email_hash, hash('sha256', $email))) {
            return false;
        }
        $recipient = Identity::where('active', true)->where('email', $email)
            ->when($order->identity_id, fn ($q) => $q->whereKey($order->identity_id))->value('id');
        if (! $recipient) {
            return false;
        }
        if ($kind === 'pickup_booth') {
            // One event key per move and buyer, even across separate orders or several items at one booth.
            return $this->record($recipient, $kind, $event, $line->id, null, $message);
        }
        $this->record($recipient, $kind, $event, $order->id, null, $message);

        return true;
    }

    public function pickupChat(Identity $recipient, int $entry, string $event): void
    {
        $this->record($recipient->id, 'pickup_contact_chat', $event, $entry, null, 'You have a pickup conversation to review.');
    }

    public function clearPickupChat(int $entry): void
    {
        DB::table('marketplace_customer_notifications')->where('kind', 'pickup_contact_chat')->where('subject_id', $entry)->delete();
    }

    public function unreadOrderMessages(Identity $reader, ?int $makerId): Builder
    {
        return $this->inbox($reader)->where('kind', $makerId ? 'maker_order_message' : 'buyer_order_message')
            ->where('maker_id', $makerId)->whereNull('read_at');
    }

    /** Buyer notices have no maker_id. Match the journal's request keys, never just the receipt. */
    public function orderMessageKeys(string $uuid, array $requests, bool $shop): array
    {
        $keys = [];
        foreach ($requests as $request => $action) {
            // Older journals recorded true for every action. Only shared messages generated
            // these delivery keys. Pickup delegates use a separate collector:... prefix.
            if (($action === true || $action === 'message') && preg_match($shop ? '/^\d+:buyer:/' : '/^\d+:shop:/', $request)) {
                $keys[] = $this->deliveryKey($shop ? 'maker_order_message' : 'buyer_order_message', $uuid.':'.$request);
            }
        }

        return $keys;
    }

    public function orderMessage(Identity $buyer, Maker $maker, int $order, bool $fromShop, string $event): void
    {
        if ($fromShop) {
            $this->record($buyer->id, 'buyer_order_message', $event, $order, null, 'A shop sent you a message about your order.');
        } else {
            $this->notifyOwners($maker, 'maker_order_message', $event, 'A buyer sent a message about an order.', subject: $order);
        }
    }

    public function postage(OrderLine $line, string $event, string $message): void
    {
        if ($line->order->test_mode) {
            return;
        }
        $this->notifyOwners($line->maker, 'fedex_postage', $event, $line->order->number.' - '.$message);
    }

    public function makerReturnRequested(Maker $maker, int $caseId): void
    {
        $this->notifyOwners($maker, 'return_requested', (string) $caseId, 'A customer requested a return. Review the item and reply with your instructions.');
    }

    public function makerQualityAnswered(Operation $review): void
    {
        $owner = (int) $review->payload['owner'];
        if (! Membership::where('maker_id', $review->subject_id)->where('identity_id', $owner)
            ->where('active', true)->where('role', 'owner')->exists()) {
            return;
        }

        $this->record($owner, self::QUALITY_REVIEW, (string) $review->id, $review->id,
            $review->subject_id, 'The team replied to your Top Maker review.');
    }

    public function makerPackingReminder(\App\Models\Marketplace\EventPickupLine $pickup, string $label): void
    {
        $line = $pickup->line;
        $quantity = $line->quantity - $line->refunded_quantity;
        $this->notifyOwners($line->maker, 'maker_packing', $line->id.':'.$pickup->reminder_at->getTimestamp(),
            \Illuminate\Support\Str::limit('Pack '.$quantity.' × '.$line->title.' for '.$label.'. Check your handoff list.', 250));
    }

    public function makerPickupArrangement(OrderLine $line, string $event, string $message): void
    {
        $this->notifyOwners($line->maker, 'maker_pickup_arrangement', $line->id.':'.$event, $line->title.' · '.$message);
    }

    public function pickupAskRequested(\App\Models\Marketplace\PickupAsk $ask): void
    {
        $this->notifyOwners($ask->offer->maker, 'pickup_ask_received', (string) $ask->id, 'A buyer requested event pickup for '.$ask->offer->listing->title.'.');
    }

    public function pickupAskReviewed(\App\Models\Marketplace\PickupAsk $ask): void
    {
        $this->record($ask->identity_id, 'pickup_ask', $ask->id.':'.$ask->status, $ask->id, null,
            $ask->status === 'approved' ? 'Your event pickup request was approved. Review the terms and pay to reserve it.' : 'The maker declined your event pickup request.');
    }

    public function weather(int $recipient, Market $market, int $noticeId, bool $vendors, ?int $order, string $body): void
    {
        $kind = $vendors ? 'vendor_weather' : ($order ? 'pickup_weather' : 'market_weather');
        $message = Str::limit($market->name, 48).' · '.$market->starts_at->timezone($market->timezone)->format('M j').' · '
            .($vendors ? 'New vendor update.' : $body);
        $this->record($recipient, $kind, (string) $noticeId, $order ?? $market->id, null, Str::limit($message, 245));
    }

    public function marketDetailsChanged(Market $market, int $auditId): void
    {
        $makers = DB::table('marketplace_market_makers')->where('market_id', $market->id)
            ->whereIn('status', ['approved', 'invited', 'applied'])->pluck('maker_id')
            ->merge(\App\Models\Marketplace\VendorAccount::where('market_id', $market->id)
                ->whereIn('status', \App\Models\Marketplace\VendorAccount::ACTIVE)->pluck('maker_id'))
            ->merge(\App\Models\Marketplace\MakerApplication::where('market_id', $market->id)
                ->whereIn('status', ['confirmed', 'submitted', 'waitlisted', 'offered', 'revision'])->pluck('maker_id'));
        $message = \Illuminate\Support\Str::limit($market->name.' · '.($market->status === 'published'
            ? 'Market details changed. Check the time and address before setting up. '.$market->address
            : 'This market is no longer on the public calendar. Contact the organizer.'), 245);
        foreach (Maker::whereKey($makers->filter()->unique())->get() as $maker) {
            $this->notifyOwners($maker, 'market_change', $auditId.':'.$maker->id, $message, subject: $market->id);
        }
    }

    public function vendorReminder(Maker $maker, Market $market, int $vendorId, int $auditId, array $items, ?string $due): int
    {
        $name = \Illuminate\Support\Str::limit($market->name, 48);
        $date = $market->starts_at->timezone($market->timezone)->format('M j, Y');
        $message = $name.' ('.$date.') · '.($items ? 'Still needed · '.implode(', ', $items).'.' : 'Review your private booth details.');
        if ($due) {
            $message .= ' Due '.$due.'.';
        }

        return $this->notifyOwners($maker, 'vendor_reminder', (string) $auditId, \Illuminate\Support\Str::limit($message, 250), subject: $vendorId);
    }

    public function organizerJoined(MarketOrganizer $claim, string $name, ?string $venue): void
    {
        $event = $claim->identity_id.':'.($venue ?: 'date-'.$claim->market_id);
        $message = \Illuminate\Support\Str::limit($name.' now has a verified organizer. See market dates and vendor opportunities.', 250);
        $owners = Membership::where('active', true)->where('role', 'owner')->where('identity_id', '!=', $claim->identity_id)
            ->whereHas('identity', fn ($q) => $q->where('active', true))
            ->whereHas('maker', fn ($q) => $q->where('status', 'approved'))
            ->select('identity_id')->distinct();
        $owners->chunkById(300, function ($group) use ($event, $claim, $message) {
            DB::table('marketplace_customer_notifications')->insertOrIgnore($group->map(fn ($owner) => [
                'identity_id' => $owner->identity_id, 'event_key' => $this->deliveryKey('organizer_joined', $event),
                'kind' => 'organizer_joined', 'subject_id' => $claim->market_id, 'message' => $message, 'created_at' => now(),
            ])->all());
        }, 'identity_id');
        if ($venue === TravelersRest::VENUE) {
            app(DirectoryConnections::class)->announce(0, $claim->market_id);
        }
    }

    public function directoryAlert(Identity $subscriber, int $makerId, int $subject, string $message): void
    {
        $this->record($subscriber->id, $makerId ? 'maker_joined' : 'tr_organizer', 'tr:'.$makerId, $subject, null, $message);
    }

    private function notifyOwners(
        Maker $maker, string $kind, string $event, string $message, ?int $except = null, ?int $subject = null,
        ?int $video = null, bool $refresh = false
    ): int {
        $owners = Membership::where('maker_id', $maker->id)->where('active', true)->where('role', 'owner')
            ->whereHas('identity', fn ($identity) => $identity->where('active', true))
            ->when($except, fn ($query) => $query->where('identity_id', '!=', $except))->distinct()->orderBy('identity_id')->pluck('identity_id');
        foreach ($owners as $recipient) {
            $this->record($recipient, $kind, $event, $subject ?? $maker->id, $maker->id, $message, $video, $refresh);
        }

        return $owners->count();
    }

    private function deliveryKey(string $kind, string $event): string
    {
        // Older invitations stored the shop as the subject. Keep their replay key across the upgrade.
        if ($kind === self::MAKER_INVITATION) {
            $kind = 'invitation';
        }

        return hash('sha256', $kind.':'.$event);
    }

    private function record(
        int $recipient, string $kind, string $event, int $subject, ?int $makerId, string $message,
        ?int $video = null, bool $refresh = false
    ): bool {
        $row = [
            'identity_id' => $recipient,
            'event_key' => $this->deliveryKey($kind, $event),
            'kind' => $kind, 'subject_id' => $subject, 'maker_id' => $makerId,
            'message' => $message, 'created_at' => now(),
            'chat_message_id' => in_array($kind, ['shopper_chat', 'maker_chat'], true) && ctype_digit($event) ? (int) $event : null,
        ];
        if ($video === null) {
            $notices = DB::table('marketplace_customer_notifications');

            return (bool) ($refresh
                ? $notices->upsert([$row + ['read_at' => null]], ['identity_id', 'event_key'], ['message', 'created_at', 'read_at'])
                : $notices->insertOrIgnore($row));
        }

        return DB::transaction(function () use ($recipient, $video, $row): bool {
            $member = Identity::where('active', true)->lockForUpdate()->find($recipient);
            if (! $member || $member->video_notices_muted_at || app(VideoAlertPreferences::class)->isMuted($recipient, $video)) {
                return false;
            }

            return (bool) DB::table('marketplace_customer_notifications')->insertOrIgnore($row);
        }, 3);
    }
}
