<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use Illuminate\Support\Facades\DB;

/** Shared navigation for inbox and conversation screens. Listing never reads a thread. */
final class ConversationInbox
{
    public function __construct(private MakerConversations $conversations, private OrderCorrespondence $orders) {}

    private function notices(Identity $reader, bool $maker)
    {
        return app(MarketplaceNotifications::class)->inbox($reader)
            ->where('kind', $maker ? 'maker_chat' : 'shopper_chat')->whereNull('read_at');
    }

    private function summaries($query, Identity $reader, bool $maker, string $page)
    {
        $unread = $this->notices($reader, $maker)->selectRaw('subject_id, COUNT(*) as unread_count')->groupBy('subject_id');

        $latest = DB::table('marketplace_maker_messages')->whereColumn('conversation_id', 'c.id')->latest('id')->limit(1);

        return $query->leftJoinSub($unread, 'n', 'n.subject_id', '=', $maker ? 'c.id' : 'c.maker_id')
            ->addSelect(['c.id', 'c.stopped_at', 'c.updated_at', 'c.maker_id', 'n.unread_count'])
            ->selectSub((clone $latest)->select('from_maker'), 'last_from_maker')
            ->selectSub($latest->select('id'), 'last_message_id')
            ->orderByDesc('c.updated_at')->orderByDesc('last_message_id')->orderByDesc('c.id')->paginate(20, ['*'], $page);
    }

    public function shop(Identity $reader, Maker $maker, bool $compose = false): array
    {
        $id = $maker->id;
        abort_unless($reader->memberships()->where('maker_id', $id)->where('role', 'owner')->where('active', true)->exists(), 403);
        $url = route('marketplace.public.maker.audience', $id);
        $count = DB::table('marketplace_maker_follows as f')->join('marketplace_identities as i', 'i.id', '=', 'f.identity_id')
            ->where('f.maker_id', $id)->where('i.active', true)->count();
        $visible = $this->conversations->visibleFollowers($id)->orderBy('p.public_name')->orderBy('p.identity_id')
            ->paginate(20, ['p.public_name'], 'followers');
        $threads = DB::table('marketplace_maker_conversations as c')->where('c.maker_id', $id)
            ->leftJoinSub($this->conversations->visibleFollowers($id)->select('p.identity_id', 'p.public_name'), 'v', 'v.identity_id', '=', 'c.identity_id')
            ->select('v.public_name');
        if ($compose) {
            // An invitation or prior message grants permission. A follow by itself never does.
            $threads->whereNull('c.stopped_at')->whereIn('c.identity_id', Identity::where('active', true)->select('id'))
                ->whereIn('c.identity_id', DB::table('marketplace_maker_follows')->where('maker_id', $id)->select('identity_id'));
        }
        $threads = $this->summaries($threads, $reader, true, 'threads');

        $threads->withPath($url)->appends($compose ? ['new' => 1] : []);
        $visible->withPath($url);
        $orders = $compose ? collect() : $this->orders->inbox($reader, $maker);

        return compact('url', 'count', 'visible', 'threads', 'compose', 'orders') + ['shop' => $maker];
    }

    public function member(Identity $shopper, ?int $date = null): array
    {
        $url = route('marketplace.public.account.messages');
        $questions = app(MarketOrganizerChat::class)->inbox($shopper, $date);
        // Conversation URLs can include a product, alert, reply or private draft. Never carry them into list pagination.
        if ($date) {
            return $questions + compact('url') + ['compose' => false, 'shop' => null, 'orders' => collect()];
        }
        $threads = DB::table('marketplace_maker_conversations as c')->join('marketplace_makers as m', 'c.maker_id', '=', 'm.id')
            ->where('c.identity_id', $shopper->id)->select('m.name');
        $threads = $this->summaries($threads, $shopper, false, 'page');
        $portraits = Maker::whereKey($threads->pluck('maker_id'))->get(['id', 'slug', 'name', 'image_url'])->keyBy('id');
        $shopNotices = $this->notices($shopper, true)->selectRaw('maker_id, COUNT(*) as unread_count')->groupBy('maker_id');
        $shops = Maker::query()->whereIn('id', $shopper->memberships()->where('active', true)->where('role', 'owner')->select('maker_id'))
            ->leftJoinSub($shopNotices, 'unread', 'unread.maker_id', '=', 'marketplace_makers.id')
            ->orderBy('name')->get(['id', 'name', 'unread_count']);
        $contacts = $this->conversations->recipients($shopper)
            ->whereIn('id', DB::table('marketplace_maker_follows')->where('identity_id', $shopper->id)->select('maker_id'))
            ->whereNotIn('id', DB::table('marketplace_maker_conversations')->where('identity_id', $shopper->id)->select('maker_id'))
            ->orderBy('name')->paginate(10, ['id', 'name', 'slug', 'image_url'], 'contacts');

        $contacts->withPath($url);
        $threads->withPath($url);
        $orders = $this->orders->inbox($shopper);

        return $questions + compact('url', 'threads', 'contacts', 'shops', 'portraits', 'orders') + ['compose' => false, 'shop' => null];
    }

    /** Only the identity already shared with this participant. No private body previews. */
    public static function rows(array $desk): \Illuminate\Support\Collection
    {
        $rows = $desk['orders']->map(fn ($row) => $row + ['group' => 'Orders', 'icon' => $row['tag'] === 'Pickup' ? 'pickups' : 'orders']);
        $owner = $desk['shop'] !== null;
        foreach ($desk['threads'] ?? [] as $thread) {
            $shopper = $owner ? ($thread->public_name ?: 'Private shopper') : null;
            $rows->push([
                'key' => 'direct-'.$thread->id, 'group' => 'Direct', 'icon' => 'customers',
                'url' => $owner ? route('marketplace.public.maker.conversation', [$thread->maker_id, $thread->id])
                    : route('marketplace.public.account.maker-messages', $thread->maker_id),
                'name' => $owner ? $shopper.' · #'.$thread->id : $thread->name,
                'tag' => $owner ? 'Shopper' : 'Maker',
                'photo' => $owner ? null : ($desk['portraits'][$thread->maker_id] ?? null)?->avatarUrl(),
                'detail' => match (true) {
                    (bool) $thread->stopped_at => 'Closed',
                    $thread->last_from_maker === null => $owner ? 'Invited you to write first' : 'Invitation sent',
                    (bool) $thread->last_from_maker === $owner => $owner ? 'Your shop wrote last' : 'You wrote last',
                    default => $owner ? 'Shopper wrote last' : 'Maker wrote last',
                },
                'time' => \Illuminate\Support\Carbon::parse($thread->updated_at),
                'unread' => (int) $thread->unread_count,
            ]);
        }
        foreach ($desk['inquiries'] ?? [] as $entry) {
            if (! $event = $entry->market) {
                continue;
            }
            $rows->push([
                'key' => 'market-'.$entry->id, 'group' => 'Markets', 'icon' => 'markets',
                'url' => route('marketplace.public.account.market-chat', $entry->id),
                'name' => $entry->asTeam ? 'Private shopper · #'.$entry->id : $event->name,
                'tag' => $entry->asTeam ? 'Shopper' : 'Organizer',
                'detail' => (($entry->status === 'closed' || ! $event->ends_at->isFuture()) ? 'Closed · ' : '')
                   .($entry->asTeam ? $event->name.' · ' : '').$event->starts_at->timezone($event->timezone)->format('M j, Y'),
                'time' => $entry->updated_at, 'unread' => (int) $entry->unread_count,
            ]);
        }

        return $rows->sortByDesc('time')->values();
    }
}
