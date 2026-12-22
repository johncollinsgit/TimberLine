@php($chats = app(\App\Services\Marketplace\MakerConversations::class))
@if($requestShopper && $chats->contactable($requestMaker, $requestShopper))
    @if(!$chats->pair($requestShopper->id, $requestMaker->id)->whereNotNull('stopped_at')->exists())
        @if($chats->follow($requestShopper->id, $requestMaker->id)->exists())
            <a class="button secondary" href="{{ route('marketplace.public.account.maker-messages', ['id'=>$requestMaker->id, 'product'=>$requestItem]) }}">Ask about this item</a>
        @else
            <form action="{{ route('marketplace.public.account.maker-messages.send', $requestMaker->id) }}" method="post">
                @csrf
                <input type="hidden" name="product" value="{{ $requestItem }}">
                <button class="button secondary" type="submit" name="action" value="follow_to_chat">Follow &amp; ask about this item</button>
            </form>
        @endif
    @endif
@elseif(!$requestShopper && $requestMaker->memberships()->where('active', true)->where('role', 'owner')->whereHas('identity', fn ($q) => $q->where('active', true))->exists())
    <a class="button secondary" href="{{ route('marketplace.public.join', ['maker'=>$requestMaker->slug, 'role'=>'customer']) }}">Sign in to ask the maker</a>
@endif
