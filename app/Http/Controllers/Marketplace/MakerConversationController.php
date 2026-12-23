<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerMessage;
use App\Services\Marketplace\ConversationAlerts;
use App\Services\Marketplace\ConversationProducts;
use App\Services\Marketplace\ConversationSignIn;
use App\Services\Marketplace\MakerCommunity;
use App\Services\Marketplace\MakerConversations;
use App\Services\Marketplace\MakerFollows;
use App\Services\Marketplace\MarketDayRequests;
use App\Services\Marketplace\MarketOrganizerChat;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceNotifications;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MakerConversationController extends Controller
{
    public function __construct(private MarketplaceAccess $access, private MakerConversations $conversations, private ConversationAlerts $alerts) {}

    private function inboxOwner(Request $request, int $id): Maker
    {
        $reader = $this->shopper($request);
        abort_unless($reader->memberships()->where('maker_id', $id)->where('active', true)->where('role', 'owner')->exists(), 403);

        return $this->access->maker($request, $id);
    }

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
            ->orderByDesc('c.updated_at')->orderByDesc('last_message_id')->orderByDesc('c.id')->paginate(20, ['*'], $page)->withQueryString();
    }

    public function audience(Request $request, int $id)
    {
        $maker = $this->inboxOwner($request, $id);
        $count = DB::table('marketplace_maker_follows as f')->join('marketplace_identities as i', 'i.id', '=', 'f.identity_id')
            ->where('f.maker_id', $id)->where('i.active', true)->count();
        $visible = $this->conversations->visibleFollowers($id)->orderBy('p.public_name')->orderBy('p.identity_id')
            ->paginate(20, ['p.public_name'], 'followers')->withQueryString();
        $threads = DB::table('marketplace_maker_conversations as c')->where('c.maker_id', $id)
            ->leftJoinSub($this->conversations->visibleFollowers($id)->select('p.identity_id', 'p.public_name'), 'v', 'v.identity_id', '=', 'c.identity_id')
            ->select('v.public_name');
        $compose = $request->boolean('new');
        if ($compose) {
            // An invitation or prior message grants permission. A follow by itself never does.
            $threads->whereNull('c.stopped_at')->whereIn('c.identity_id', Identity::where('active', true)->select('id'))
                ->whereIn('c.identity_id', DB::table('marketplace_maker_follows')->where('maker_id', $id)->select('identity_id'));
        }
        $threads = $this->summaries($threads, $this->shopper($request), true, 'threads');

        return $this->page('maker-audience', compact('maker', 'count', 'visible', 'threads', 'compose'));
    }

    public function inbox(Request $request)
    {
        if (! $shopper = $this->access->identity($request)) {
            return app(ConversationSignIn::class)->start($request, 'inbox');
        }
        if ($request->boolean('new')) {
            return $this->findMaker($request, $shopper);
        }
        $date = $request->validate(['inquiries' => 'nullable|integer|min:1'])['inquiries'] ?? null;
        $questions = app(MarketOrganizerChat::class)->inbox($shopper, $date);
        if ($date) {
            return $this->page('shopper-inbox', $questions);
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
            ->orderBy('name')->paginate(10, ['id', 'name'], 'contacts')->withQueryString();

        return $this->page('shopper-inbox', $questions + compact('threads', 'contacts', 'shops', 'portraits'));
    }

    private function findMaker(Request $request, Identity $shopper)
    {
        $term = trim($request->validate(['q' => 'nullable|string|max:80'])['q'] ?? '');
        $makers = $this->conversations->recipients($shopper)
            ->leftJoin('marketplace_maker_follows as f', fn ($join) => $join->on('f.maker_id', '=', 'marketplace_makers.id')->where('f.identity_id', $shopper->id))
            ->leftJoin('marketplace_maker_conversations as c', fn ($join) => $join->on('c.maker_id', '=', 'marketplace_makers.id')->where('c.identity_id', $shopper->id))
            ->whereNull('c.stopped_at')
            ->when($term !== '', fn ($q) => $q->whereLike('marketplace_makers.name', '%'.$term.'%'))
            ->orderByRaw('CASE WHEN f.maker_id IS NULL THEN 1 ELSE 0 END')
            ->orderBy('name')->orderBy('marketplace_makers.id')
            ->paginate(12, ['marketplace_makers.id', 'name', 'slug', 'city', 'image_url', 'f.maker_id as following', 'c.id as conversation_id'])
            ->withQueryString();

        return $this->page('new-message', compact('makers', 'term'));
    }

    public function shopperThread(Request $request, int $id)
    {
        if (! $shopper = $this->access->identity($request)) {
            abort_if($request->hasAny(['bring_item', 'product']), 403);

            return app(ConversationSignIn::class)->start($request, 'shopper', $id);
        }
        $maker = Maker::findOrFail($id);
        $thread = $this->conversations->pair($shopper->id, $id)->first();
        $follow = $this->conversations->follow($shopper->id, $id)->first();
        abort_unless($thread || ($follow && $maker->status === 'approved'), 404);

        $marketRequest = null;
        if ($request->has('bring_item') && $follow && ! $thread?->stopped_at) {
            $key = $request->query('bring_item');
            $market = $request->query('bring_market');
            abort_unless(is_string($key) && mb_strlen($key) <= 200 && is_string($market) && preg_match('/^[1-9][0-9]{0,18}$/D', $market), 404);
            $marketRequest = app(MarketDayRequests::class)->preview($shopper, $id, $key, $request->integer('bring_market')) ?? [];
        }

        $question = null;
        if ($request->has('product')) {
            $key = $request->query('product');
            abort_unless($follow && ! $thread?->stopped_at && $marketRequest === null && is_string($key) && mb_strlen($key) <= 200
                && $this->conversations->contactable($maker, $shopper), 404);
            $question = app(ConversationProducts::class)->preview($shopper, $maker, $key);
            if (! $question) {
                abort_unless(preg_match('/^selection:[1-9][0-9]{0,17}$/D', $key), 404);
                $question = [];
            }
        }

        return $this->thread($shopper, $maker, $shopper->id, $thread, false, $follow, $marketRequest, $question);
    }

    public function shopperAction(Request $request, int $id)
    {
        $shopper = $this->shopper($request);
        if ($request->input('action') === 'follow_to_chat') {
            $maker = Maker::findOrFail($id);
            abort_unless($this->conversations->contactable($maker, $shopper), 404);
            $params = ['id' => $id];
            if ($request->has('product')) {
                $key = $request->validate(['product' => 'required|string|max:200'])['product'];
                abort_if($this->conversations->pair($shopper->id, $id)->whereNotNull('stopped_at')->exists(), 404);
                if (! app(ConversationProducts::class)->preview($shopper, $maker, $key)) {
                    abort_unless(preg_match('/^selection:[1-9][0-9]{0,17}$/D', $key), 404);

                    return redirect()->route('marketplace.public.maker', ['slug' => $maker->slug, 'section' => 'products'])
                        ->with('status', 'That option is unavailable. No question was sent.');
                }
                $params['product'] = $key;
            }
            app(MakerFollows::class)->follow($shopper, $maker);

            return redirect()->route('marketplace.public.account.maker-messages', $params);
        }
        if ($request->input('action') === 'product_send') {
            $data = $request->validate([
                'product' => 'required|string|max:200', 'stamp' => 'required|string|size:64', 'request_id' => 'required|uuid',
                'quantity' => 'nullable|integer|between:1,999', 'body' => 'required|string|max:2000', 'clip_source' => 'nullable|string|max:50',
            ]);
            $message = DB::transaction(function () use ($shopper, $id, $data) {
                $this->conversations->lockShopper($shopper->id);
                $maker = $this->conversations->recipients($shopper)->lockForUpdate()->findOrFail($id);
                $references = app(ConversationProducts::class);
                $item = $references->preview($shopper, $maker, $data['product'], true);
                if (! $item || ! hash_equals($item['stamp'], $data['stamp'])) {
                    if ($item) {
                        request()->session()->flash('review_product', $item['stamp']);
                    }
                    throw ValidationException::withMessages(['product' => 'The item changed. Review it before sending your question.']);
                }
                if ($references->sourceClip($shopper, $maker, $item, $data['clip_source'] ?? null)) {
                    $item['clip_source'] = $data['clip_source'];
                }

                return $this->conversations->send($shopper->id, $id, false, $data, $item);
            }, 3);
            if ($message) {
                $request->attributes->set('study_private_question', $message);
            }

            return redirect()->route('marketplace.public.account.maker-messages', $id);
        }
        if ($request->input('action') === 'invite') {
            $this->conversations->invite($shopper, $id);

            return redirect()->route('marketplace.public.account.maker-messages', $id)->with('status', 'This maker can now message you here.');
        }
        if (in_array($request->input('action'), ['market_follow', 'market_send'], true)) {
            $data = $request->validate([
                'action' => 'required|in:market_follow,market_send', 'bring_item' => 'required|string|max:200',
                'bring_market' => 'required|integer|min:1', 'note' => 'nullable|string|max:600',
                'request_id' => 'required_if:action,market_send|uuid', 'stamp' => 'required_if:action,market_send|string|size:64',
            ]);
            app(MarketDayRequests::class)->act($shopper, $id, $data);
            if ($data['action'] === 'market_follow') {
                return redirect()->route('marketplace.public.account.maker-messages', [
                    'id' => $id, 'bring_item' => $data['bring_item'], 'bring_market' => $data['bring_market'],
                ])->with('status', 'You’re following this maker. Review your question below. Your request hasn’t been sent.');
            }

            return redirect()->route('marketplace.public.account.maker-messages', $id)
                ->with('status', 'Request sent. Check this conversation for a reply. No item was reserved.');
        }
        if ($request->input('action') === 'privacy') {
            $show = $request->validate(['share_name' => 'required|boolean'])['share_name'];
            DB::transaction(function () use ($id, $shopper, $show): void {
                $this->conversations->lockShopper($shopper->id);
                $follow = $this->conversations->follow($shopper->id, $id);
                abort_unless($follow->exists(), 404);
                if ($show && ! app(MakerCommunity::class)->names('person', [$shopper->id])->has($shopper->id)) {
                    throw ValidationException::withMessages(['share_name' => 'Choose a discoverable community name before sharing it with this maker.']);
                }
                $follow->update(['share_name' => (bool) $show]);
            });

            return redirect()->route('marketplace.public.account.maker-messages', $id)->with('status', 'Follower privacy saved.');
        }
        $this->act($request, $shopper->id, $id, false);

        return redirect()->route('marketplace.public.account.maker-messages', $id);
    }

    public function makerThread(Request $request, int $id, int $threadId)
    {
        if (! $this->access->identity($request)) {
            return app(ConversationSignIn::class)->start($request, 'maker', $id, $threadId);
        }
        $maker = $this->inboxOwner($request, $id);
        $thread = $this->ownedThread($id, $threadId);
        $follow = $this->conversations->follow($thread->identity_id, $id)->first();

        return $this->thread($this->shopper($request), $maker, $thread->identity_id, $thread, true, $follow);
    }

    public function makerAction(Request $request, int $id, int $threadId)
    {
        $this->inboxOwner($request, $id);
        $thread = $this->ownedThread($id, $threadId);
        $this->act($request, $thread->identity_id, $id, true);

        return redirect()->route('marketplace.public.maker.conversation', [$id, $threadId]);
    }

    private function act(Request $request, int $shopper, int $maker, bool $fromMaker): void
    {
        $action = $request->validate(['action' => 'required|in:send,stop,alerts'])['action'];
        if ($action === 'alerts') {
            $muted = (bool) $request->validate(['muted' => 'required|boolean'])['muted'];
            $thread = $this->conversations->pair($shopper, $maker)->first() ?? abort(404);
            $this->alerts->setMuted($this->shopper($request), $fromMaker, $maker, $thread->id, $muted);

            return;
        }
        if ($action === 'stop') {
            abort_unless($this->conversations->pair($shopper, $maker)->exists(), 404);
            $this->conversations->stop($shopper, $maker);

            return;
        }
        $data = $request->validate([
            'request_id' => 'required|uuid', 'body' => 'required|string|max:2000',
            'reply_to' => $fromMaker ? 'nullable|integer|min:1' : 'prohibited',
        ]);
        $this->conversations->send($shopper, $maker, $fromMaker, $data);
    }

    private function thread(Identity $reader, Maker $maker, int $shopper, ?object $thread, bool $fromMaker, ?object $follow, ?array $marketRequest = null, ?array $question = null)
    {
        $references = app(ConversationProducts::class);
        $questionId = $thread && ! $fromMaker && ! request()->has('message') ? request()->integer('question') : 0;
        // Older product links used message for the shopper's own question. Resolve
        // only verified product questions in this thread, never a notification.
        if ($thread && ! $fromMaker && request()->has('message') && ! request()->hasAny(['alerts', 'question', 'reply'])) {
            $questionId = request()->integer('message');
        }
        $questionFocus = $questionId && $references->question($maker->id, $thread->id, $questionId) ? $questionId : null;
        $replyRequested = $thread && ! $fromMaker && request()->has('reply') && ! request()->hasAny(['message', 'question']);
        $linkedReply = $replyRequested ? request()->integer('reply') : 0;
        $replyFocus = $linkedReply && $references->originalForReply($maker->id, $thread->id, $linkedReply) ? $linkedReply : null;
        [$messages, $focused] = $thread ? $this->history(request(), $thread->id, $fromMaker, $questionFocus ?? $replyFocus) : [null, null];
        if ($thread && (! $replyRequested || $replyFocus) && ! request()->isMethod('HEAD') && ! request()->prefetch()) {
            $incoming = $messages->getCollection()->filter(fn ($message) => $message->from_maker !== $fromMaker);
            $seen = ($focused ? $incoming->where('id', $focused) : $incoming)->pluck('id')->all();
            app(MarketplaceNotifications::class)->readConversation($reader, $fromMaker, $maker->id, $thread->id, $seen, ! $focused);
        }
        $name = app(MakerCommunity::class)->names('person', [$shopper])->get($shopper);
        $displayName = $name && ($follow?->share_name ?? false) ? $name : 'Private shopper';
        $canSend = ! $thread?->stopped_at && $follow && $this->conversations->canExchange($shopper, $maker->id);

        $products = $thread ? $references->forMessages($maker, $thread->id, $messages->pluck('id')) : [];
        $source = ! $fromMaker && $focused ? ($products[$focused] ?? null) : null;
        $sourceClip = $source ? $references->sourceClip($reader, $maker, $source, $source['clip_source']) : null;
        if ($original = $source['question_message_id'] ?? null) {
            request()->attributes->set('study_private_reply', ['question' => $original, 'reply' => $focused]);
        }
        $questions = $thread && ! $fromMaker ? $messages->getCollection()
            ->filter(fn ($message) => ! $message->from_maker && isset($products[$message->id]))->pluck('id')->all() : [];
        $latestReplies = $questions ? $references->latestReplies($maker->id, $thread->id, $questions) : [];
        $alertsMuted = $thread && $this->alerts->muted($reader, $fromMaker, $maker->id, $thread->id);
        $replyId = $fromMaker && $canSend ? request()->integer('reply_to') : 0;
        $reply = $replyId ? $references->question($maker->id, $thread->id, $replyId) : null;

        $alertFilters = [
            'messages' => request()->query('alerts') === 'messages' ? 1 : null,
            'page' => max(1, min(request()->integer('alerts_page', 1), 10000)),
        ];

        $replyUnavailable = $replyRequested && ! $replyFocus;
        $response = $this->page('maker-conversation', compact('maker', 'thread', 'fromMaker', 'follow', 'messages', 'name', 'displayName', 'canSend', 'marketRequest', 'question', 'products', 'focused', 'alertFilters', 'questionFocus', 'reply', 'replyId', 'latestReplies', 'replyFocus', 'replyUnavailable', 'sourceClip', 'alertsMuted'));

        // The ordinary product question uses a same-origin referrer for its same-tab video return.
        return $focused || $replyRequested ? $response->header('Referrer-Policy', 'no-referrer') : $response;
    }

    private function history(Request $request, int $thread, bool $fromMaker, ?int $relatedFocus): array
    {
        $size = 30;
        $query = MakerMessage::where('conversation_id', $thread);
        $focus = $request->integer('message');
        if ($relatedFocus || ($focus > 0 && (clone $query)->whereKey($focus)->where('from_maker', ! $fromMaker)->exists())) {
            $focus = $relatedFocus ?? $focus;
            // Give ranking and pagination the same upper bound if a message arrives mid-request.
            $query->where('id', '<=', (clone $query)->max('id'));
            $page = intdiv((clone $query)->where('id', '>', $focus)->count(), $size) + 1;

            return [$query->latest('id')->simplePaginate($size, ['*'], 'page', $page), $focus];
        }

        return [$query->latest('id')->simplePaginate($size), null];
    }

    private function ownedThread(int $id, int $threadId): object
    {
        return DB::table('marketplace_maker_conversations')->where(['maker_id' => $id, 'id' => $threadId])->first() ?? abort(404);
    }

    private function shopper(Request $request): Identity
    {
        return $this->access->identity($request) ?? abort(403);
    }

    private function page(string $view, array $data)
    {
        return response()->view('marketplace.'.$view, $data)->header('Cache-Control', 'private, no-store');
    }
}
