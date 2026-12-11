<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerMessage;
use App\Services\Marketplace\MakerCommunity;
use App\Services\Marketplace\MakerConversations;
use App\Services\Marketplace\MarketplaceAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MakerConversationController extends Controller
{
    public function __construct(private MarketplaceAccess $access, private MakerConversations $conversations) {}

    public function audience(Request $request, int $id)
    {
        $maker = $this->access->maker($request, $id);
        $count = DB::table('marketplace_maker_follows as f')->join('marketplace_identities as i', 'i.id', '=', 'f.identity_id')
            ->where('f.maker_id', $id)->where('i.active', true)->count();
        $visible = $this->conversations->visibleFollowers($id)->orderBy('p.public_name')->orderBy('p.identity_id')
            ->paginate(20, ['p.public_name'], 'followers')->withQueryString();
        $threads = DB::table('marketplace_maker_conversations as c')->where('c.maker_id', $id)
            ->leftJoinSub($this->conversations->visibleFollowers($id)->select('p.identity_id', 'p.public_name'), 'v', 'v.identity_id', '=', 'c.identity_id')
            ->orderByDesc('c.updated_at')->orderByDesc('c.id')->paginate(20, ['c.id', 'c.stopped_at', 'v.public_name'], 'threads')->withQueryString();

        return $this->page('maker-audience', compact('maker', 'count', 'visible', 'threads'));
    }

    public function inbox(Request $request)
    {
        $shopper = $this->shopper($request);
        $threads = DB::table('marketplace_maker_conversations as c')->join('marketplace_makers as m', 'c.maker_id', '=', 'm.id')
            ->where('c.identity_id', $shopper->id)->orderByDesc('c.updated_at')->orderByDesc('c.id')
            ->paginate(20, ['m.name', 'c.maker_id', 'c.stopped_at']);

        return $this->page('shopper-inbox', compact('threads'));
    }

    public function shopperThread(Request $request, int $id)
    {
        $shopper = $this->shopper($request);
        $maker = Maker::findOrFail($id);
        $thread = $this->conversations->pair($shopper->id, $id)->first();
        $follow = $this->conversations->follow($shopper->id, $id)->first();
        abort_unless($thread || ($follow && $maker->status === 'approved'), 404);

        return $this->thread($maker, $shopper->id, $thread, false, $follow);
    }

    public function shopperAction(Request $request, int $id)
    {
        $shopper = $this->shopper($request);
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
        $maker = $this->access->maker($request, $id);
        $thread = $this->ownedThread($id, $threadId);
        $follow = $this->conversations->follow($thread->identity_id, $id)->first();

        return $this->thread($maker, $thread->identity_id, $thread, true, $follow);
    }

    public function makerAction(Request $request, int $id, int $threadId)
    {
        $this->access->maker($request, $id);
        $thread = $this->ownedThread($id, $threadId);
        $this->act($request, $thread->identity_id, $id, true);

        return redirect()->route('marketplace.public.maker.conversation', [$id, $threadId]);
    }

    private function act(Request $request, int $shopper, int $maker, bool $fromMaker): void
    {
        if ($request->validate(['action' => 'required|in:send,stop'])['action'] === 'stop') {
            abort_unless($this->conversations->pair($shopper, $maker)->exists(), 404);
            $this->conversations->stop($shopper, $maker);

            return;
        }
        $data = $request->validate(['request_id' => 'required|uuid', 'body' => 'required|string|max:2000']);
        $this->conversations->send($shopper, $maker, $fromMaker, $data);
    }

    private function thread(Maker $maker, int $shopper, ?object $thread, bool $fromMaker, ?object $follow)
    {
        $messages = $thread ? MakerMessage::where('conversation_id', $thread->id)->orderByDesc('id')->simplePaginate(30) : null;
        $name = app(MakerCommunity::class)->names('person', [$shopper])->get($shopper);
        $displayName = $name && ($follow?->share_name ?? false) ? $name : 'Private shopper';
        $canSend = ! $thread?->stopped_at && $maker->status === 'approved' && $follow
            && Identity::whereKey($shopper)->where('active', true)->exists();

        return $this->page('maker-conversation', compact('maker', 'thread', 'fromMaker', 'follow', 'messages', 'name', 'displayName', 'canSend'));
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
