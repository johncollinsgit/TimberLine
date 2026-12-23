@php($chats = app(\App\Services\Marketplace\MakerConversations::class))
@if($requestShopper && $chats->contactable($requestMaker, $requestShopper))
    @if(!$chats->pair($requestShopper->id, $requestMaker->id)->whereNotNull('stopped_at')->exists())
        @if($chats->follow($requestShopper->id, $requestMaker->id)->exists())
            @if(isset($selectionId))
                <form method="get" action="{{ route('marketplace.public.account.maker-messages', $requestMaker->id) }}">
                    <input type="hidden" name="product" value="{{ $requestItem }}">
                    <button class="button secondary" type="submit">Ask privately</button>
                </form>
            @else
                <a class="button secondary" href="{{ route('marketplace.public.account.maker-messages', ['id'=>$requestMaker->id, 'product'=>$requestItem]) }}">Ask about this item</a>
            @endif
        @else
            <form action="{{ route('marketplace.public.account.maker-messages.send', $requestMaker->id) }}" method="post">
                @csrf
                <input type="hidden" name="product" value="{{ $requestItem }}">
                <button class="button secondary" type="submit" name="action" value="follow_to_chat">{{ isset($selectionId) ? 'Follow & ask privately' : 'Follow & ask about this item' }}</button>
            </form>
        @endif
    @endif
@elseif(!isset($selectionId) && !$requestShopper && $requestMaker->memberships()->where('active', true)->where('role', 'owner')->whereHas('identity', fn ($q) => $q->where('active', true))->exists())
    <a class="button secondary" href="{{ route('marketplace.public.join', ['maker'=>$requestMaker->slug, 'role'=>'customer']) }}">Sign in to ask the maker</a>
@endif
