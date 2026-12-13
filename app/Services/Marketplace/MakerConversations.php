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

    public function send(int $shopper, int $maker, bool $fromMaker, array $data): void
    {
        DB::transaction(function () use ($shopper, $maker, $fromMaker, $data): void {
            // Unfollowing, sending and closing serialize on the shopper, even before a first conversation exists.
            $this->lockShopper($shopper);
            $thread = $this->pair($shopper, $maker)->lockForUpdate()->first();
            if ($thread && MakerMessage::where(['conversation_id' => $thread->id, 'from_maker' => $fromMaker, 'request_id' => $data['request_id']])->exists()) {
                return;
            }
            if ($fromMaker && ! $thread) {
                abort(404);
            }
            if ($thread?->stopped_at || ! $this->follow($shopper, $maker)->exists() || ! Identity::whereKey($shopper)->where('active', true)->exists()
                || ! Maker::whereKey($maker)->where('status', 'approved')->exists()) {
                throw ValidationException::withMessages(['body' => 'This conversation is closed. Messages can no longer be sent.']);
            }
            $now = now();
            $id = $thread->id ?? DB::table('marketplace_maker_conversations')->insertGetId([
                'identity_id' => $shopper, 'maker_id' => $maker, 'created_at' => $now, 'updated_at' => $now,
            ]);
            MakerMessage::create(['conversation_id' => $id, 'from_maker' => $fromMaker, 'request_id' => $data['request_id'],
                'body' => $data['body'], 'created_at' => $now]);
            $this->pair($shopper, $maker)->update(['updated_at' => $now]);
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
