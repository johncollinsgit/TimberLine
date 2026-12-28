<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Services\Marketplace\ConversationInbox;
use App\Services\Marketplace\MarketOrganizerChat;
use App\Services\Marketplace\MarketplaceAccess;
use Illuminate\Http\Request;

final class MarketOrganizerChatController extends Controller
{
    public function __construct(private MarketOrganizerChat $chat, private MarketplaceAccess $access) {}

    public function start(Request $request, int $marketId)
    {
        $reader = $this->access->identity($request);
        if (! $reader) {
            $request->session()->put('mm_contact_organizer', ['date' => $marketId, 'expires' => now()->addMinutes(20)->timestamp]);

            return redirect()->route('marketplace.public.account', ['role' => 'customer', 'market' => $marketId])
                ->with('status', 'Sign in to contact the organizer privately.');
        }
        $room = $this->chat->room($reader, $marketId, null);
        if ($room['thread']) {
            return redirect()->route('marketplace.public.account.market-chat', $room['thread']->id);
        }

        return response()->view('marketplace.organizer-chat', $room + ['messages' => null, 'desk' => app(ConversationInbox::class)->member($reader)])->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, int $threadId)
    {
        $reader = $this->access->identity($request);
        abort_unless($reader, 403);
        $room = $this->chat->room($reader, null, $threadId);
        $messages = $this->chat->messages($reader, $room['thread'], $room['asTeam']);

        $desk = app(ConversationInbox::class)->member($reader, $room['asTeam'] ? $room['market']->id : null);

        return response()->view('marketplace.organizer-chat', $room + compact('messages', 'reader', 'desk'))->header('Cache-Control', 'private, no-store');
    }

    public function send(Request $request, int $marketId)
    {
        return $this->write($request, $marketId, null);
    }

    public function reply(Request $request, int $threadId)
    {
        return $this->write($request, null, $threadId);
    }

    private function write(Request $request, ?int $marketId, ?int $threadId)
    {
        $reader = $this->access->identity($request);
        abort_unless($reader, 403);
        $data = $request->validate([
            'action' => 'sometimes|in:send,close',
            'request_id' => 'required_unless:action,close|uuid',
            'body' => 'required_unless:action,close|string|max:2000',
        ]);
        $id = $this->chat->send($reader, $marketId, $threadId, $data);

        return redirect()->route('marketplace.public.account.market-chat', $id);
    }
}
