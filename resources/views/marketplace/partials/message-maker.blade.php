@if($maker->status === 'approved' && $maker->memberships()->where('active', true)->where('role', 'owner')->whereHas('identity', fn ($q) => $q->where('active', true))->exists())
    @if(!$identity)
        <a class="button secondary" href="{{ route('marketplace.public.join', ['maker'=>$maker->slug, 'role'=>'customer']) }}">Sign in to message</a>
    @elseif(app(\App\Services\Marketplace\MakerConversations::class)->contactable($maker, $identity))
        @if($isFollowing)
            <a class="button secondary" href="{{ route('marketplace.public.account.maker-messages', $maker->id) }}">Message maker</a>
        @else
            <form method="post" action="{{ route('marketplace.public.account.maker-messages.send', $maker->id) }}">@csrf
                <button class="button secondary" type="submit" name="action" value="follow_to_chat">Follow &amp; message</button>
            </form>
        @endif
    @endif
@endif
