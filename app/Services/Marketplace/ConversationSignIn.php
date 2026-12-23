<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerMessage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ConversationSignIn
{
    private const SESSION = 'mm_conversation_returns';

    public function __construct(private MakerConversations $conversations) {}

    public function start(Request $request, string $destination, ?int $maker = null, ?int $thread = null): RedirectResponse
    {
        abort_if($request->expectsJson() || ! $request->isMethod('GET') || $request->prefetch(), 403);
        $key = Str::random(24);
        $intents = array_filter($request->session()->get(self::SESSION, []), fn ($intent) => $intent['expires'] > now()->timestamp);
        $intents[$key] = [
            'destination' => $destination, 'maker' => $maker, 'thread' => $thread,
            'message' => max(0, $request->integer('message')), 'question' => max(0, $request->integer('question')),
            'reply' => max(0, $request->integer('reply')),
            'messages' => $request->boolean('messages'), 'new' => $request->boolean('new'),
            'alerts' => in_array($request->query('alerts'), ['all', 'messages'], true) ? $request->query('alerts') : null,
            'page' => max(1, min($request->integer('page', 1), 10000)),
            'alerts_page' => max(1, min($request->integer('alerts_page', 1), 10000)),
            'expires' => now()->addMinutes(20)->timestamp,
        ];
        $request->session()->put(self::SESSION, array_slice($intents, -6, null, true));

        return to_route('marketplace.public.account', ['role' => 'customer', 'return_to' => 'inbox-'.$key])
            ->withFragment('account-entry-title')
            ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function restore(Request $request, Identity $reader, ?string $return): ?RedirectResponse
    {
        if (! $return || ! preg_match('/^inbox-([A-Za-z0-9]{24})$/D', $return, $matches)) {
            return null;
        }
        $intent = $request->session()->pull(self::SESSION.'.'.$matches[1]);
        $fallback = fn () => to_route('marketplace.public.account.messages')->with('status', 'Open a conversation from your inbox.');
        if (! $intent || $intent['expires'] <= now()->timestamp) {
            return $fallback();
        }
        if ($intent['destination'] === 'inbox') {
            return to_route('marketplace.public.account.messages', $intent['new'] ? ['new' => 1] : []);
        }
        if ($intent['destination'] === 'alerts') {
            return to_route('marketplace.public.account.notifications', array_filter([
                'messages' => $intent['messages'] ? 1 : null, 'page' => $intent['page'] > 1 ? $intent['page'] : null,
            ]));
        }

        $maker = $intent['maker'];
        $asMaker = $intent['destination'] === 'maker';
        $params = ['id' => $maker];
        if ($asMaker) {
            if (! $reader->memberships()->where(['maker_id' => $maker, 'role' => 'owner', 'active' => true])->exists()) {
                return $fallback();
            }
            $thread = DB::table('marketplace_maker_conversations')->where(['maker_id' => $maker, 'id' => $intent['thread']])->first();
            $route = 'marketplace.public.maker.conversation';
            $params['threadId'] = $thread?->id;
        } else {
            $thread = $this->conversations->pair($reader->id, $maker)->first();
            $route = 'marketplace.public.account.maker-messages';
        }
        $message = $intent['message'];
        $question = $asMaker ? 0 : $intent['question'];
        $reply = $asMaker ? 0 : ($intent['reply'] ?? 0);
        if (! $thread && ($asMaker || $message || $question || $reply
            || ! Maker::where('status', 'approved')->whereKey($maker)->exists()
            || ! $this->conversations->follow($reader->id, $maker)->exists())) {
            return $fallback();
        }
        if ($message) {
            if (! MakerMessage::where('conversation_id', $thread->id)->where('from_maker', ! $asMaker)->whereKey($message)->exists()) {
                return $fallback();
            }
            $params['message'] = $message;
            if ($intent['alerts']) {
                $params += array_intersect_key($intent, ['alerts' => true, 'alerts_page' => true]);
            }
        } elseif ($question) {
            if (! app(ConversationProducts::class)->question($maker, $thread->id, $question)) {
                return $fallback();
            }
            $params['question'] = $question;
        } elseif ($reply) {
            if (! app(ConversationProducts::class)->originalForReply($maker, $thread->id, $reply)) {
                return $fallback();
            }
            $params['reply'] = $reply;
        }

        $response = to_route($route, $params)->header('Referrer-Policy', 'no-referrer');
        if ($focus = ($message ?: ($question ?: $reply))) {
            $response->withFragment('message-'.$focus);
        }

        return $response;
    }
}
