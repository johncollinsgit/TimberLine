<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerMessage;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MakerConversations
{
    public function pair(int $shopper, int $maker): Builder
    {
        return DB::table('marketplace_maker_conversations')->where(['identity_id' => $shopper, 'maker_id' => $maker]);
    }

    public function follow(int $shopper, int $maker): Builder
    {
        return DB::table('marketplace_maker_follows')->where(['identity_id' => $shopper, 'maker_id' => $maker]);
    }

    public function visibleFollowers(int $maker): Builder
    {
        return app(MakerCommunity::class)->people()->join('marketplace_maker_follows as f', 'f.identity_id', '=', 'p.identity_id')
            ->where('f.maker_id', $maker)->where('f.share_name', true)->where('p.discoverable', true);
    }

    public function lockShopper(int $shopper): void
    {
        Identity::whereKey($shopper)->lockForUpdate()->firstOrFail(['id']);
    }

    public function recipients(Identity $shopper): \Illuminate\Database\Eloquent\Builder
    {
        return Maker::where('marketplace_makers.status', 'approved')
            ->whereNotIn('marketplace_makers.id', app(MakerCommunity::class)->blockedShops($shopper))
            ->whereDoesntHave('memberships', fn ($q) => $q->where('role', 'owner')->where('active', true)->where('identity_id', $shopper->id))
            ->whereHas('memberships', fn ($q) => $q->where('role', 'owner')->where('active', true)->whereHas('identity', fn ($i) => $i->where('active', true)));
    }

    public function contactable(Maker $maker, Identity $shopper): bool
    {
        return $this->recipients($shopper)->whereKey($maker->id)->exists();
    }

    /** Keep the transcript when a member blocks the other person, but close both composers. */
    public function canExchange(int $shopper, int $maker): bool
    {
        $member = Identity::whereKey($shopper)->where('active', true)->first(['id']);

        return $member && $this->recipients($member)->whereKey($maker)->exists();
    }

    /** An empty thread is explicit permission to write first. A follow alone never grants this. */
    public function invite(Identity $shopper, int $maker): void
    {
        DB::transaction(function () use ($shopper, $maker) {
            $this->lockShopper($shopper->id);
            abort_unless($this->contactable(Maker::findOrFail($maker), $shopper) && $this->follow($shopper->id, $maker)->exists(), 404);
            $thread = $this->pair($shopper->id, $maker)->first();
            if ($thread) {
                abort_if($thread->stopped_at, 409);

                return;
            }
            $id = DB::table('marketplace_maker_conversations')->insertGetId([
                'identity_id' => $shopper->id, 'maker_id' => $maker, 'created_at' => now(), 'updated_at' => now(),
            ]);
            app(MarketplaceNotifications::class)->conversation($shopper->id, $maker, $id, null, false);
        }, 3);
    }

    public function send(int $shopper, int $maker, bool $fromMaker, array $data, ?array $product = null): ?int
    {
        return DB::transaction(function () use ($shopper, $maker, $fromMaker, $data, $product): ?int {
            // Unfollowing, sending and closing serialize on the shopper, even before a first conversation exists.
            $this->lockShopper($shopper);
            $thread = $this->pair($shopper, $maker)->lockForUpdate()->first();
            if ($thread && MakerMessage::where(['conversation_id' => $thread->id, 'from_maker' => $fromMaker, 'request_id' => $data['request_id']])->exists()) {
                return null;
            }
            if ($fromMaker && ! $thread) {
                abort(404);
            }
            if ($thread?->stopped_at || ! $this->follow($shopper, $maker)->exists()
                || ! $this->canExchange($shopper, $maker)) {
                throw ValidationException::withMessages(['body' => 'This conversation is closed. Messages can no longer be sent.']);
            }
            $now = now();
            $id = $thread->id ?? DB::table('marketplace_maker_conversations')->insertGetId([
                'identity_id' => $shopper, 'maker_id' => $maker, 'created_at' => $now, 'updated_at' => $now,
            ]);
            $message = MakerMessage::create(['conversation_id' => $id, 'from_maker' => $fromMaker, 'request_id' => $data['request_id'],
                'body' => $data['body'], 'created_at' => $now]);
            $productTitle = null;
            if ($product && ! $fromMaker) {
                app(ConversationProducts::class)->attach($message->id, $id, $maker, $product, $data['quantity'] ?? null);
                $productTitle = $product['title'];
            }
            if ($fromMaker && isset($data['reply_to'])) {
                $products = app(ConversationProducts::class);
                $question = $products->question($maker, $id, $data['reply_to']);
                if (! $question) {
                    throw ValidationException::withMessages(['body' => 'This question is no longer available. Choose a question or send a new message.']);
                }
                $products->attachReply($message->id, $data['reply_to'], $question);
                $productTitle = $question['title'];
            }
            $this->pair($shopper, $maker)->update(['updated_at' => $now]);
            app(MarketplaceNotifications::class)->conversation($shopper, $maker, $id, $message->id, $fromMaker, $productTitle);

            return $message->id;
        }, 3);
    }

    public function stop(int $shopper, int $maker): void
    {
        DB::transaction(function () use ($shopper, $maker): void {
            $this->lockShopper($shopper);
            $this->pair($shopper, $maker)->whereNull('stopped_at')->update(['stopped_at' => now(), 'updated_at' => now()]);
        }, 3);
    }
}
