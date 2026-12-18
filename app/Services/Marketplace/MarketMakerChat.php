<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;

final class MarketMakerChat
{
    public function __construct(private MakerConversations $chats) {}

    /** Derive all contact buttons in one query. No private profile, message or thread data is sent to the directory. */
    public function actions(?Identity $viewer, iterable $makerIds): array
    {
        $ids = collect($makerIds)->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return [];
        }

        if (! $viewer) {
            return Maker::where('status', 'approved')->whereKey($ids->all())
                ->whereHas('memberships', fn ($m) => $m->where('active', true)->where('role', 'owner')
                    ->whereHas('identity', fn ($i) => $i->where('active', true)))
                ->pluck('slug', 'id')->map(fn ($slug) => [
                    'label' => 'Sign in to message',
                    'href' => route('marketplace.public.account', ['maker' => $slug, 'role' => 'customer']),
                ])->all();
        }

        return $this->chats->recipients($viewer)->whereKey($ids->all())
            ->leftJoin('marketplace_maker_follows as f', fn ($join) => $join->on('f.maker_id', '=', 'marketplace_makers.id')->where('f.identity_id', $viewer->id))
            ->leftJoin('marketplace_maker_conversations as c', fn ($join) => $join->on('c.maker_id', '=', 'marketplace_makers.id')->where('c.identity_id', $viewer->id))
            ->whereNull('c.stopped_at')
            ->get(['marketplace_makers.id', 'f.maker_id as following', 'c.id as conversation_id'])
            ->mapWithKeys(fn ($m) => [$m->id => $m->following ? [
                'href' => route('marketplace.public.account.maker-messages', $m->id),
                'label' => $m->conversation_id ? 'Open chat' : 'Message maker',
            ] : [
                'post' => route('marketplace.public.account.maker-messages.send', $m->id),
                'label' => 'Follow & message',
            ]])->all();
    }
}
