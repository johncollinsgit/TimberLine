@php($requestOptions = app(\App\Services\Marketplace\MarketDayRequests::class)->options($requestShopper, $requestMaker))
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
@if($requestOptions)
    @push('head')
        <style>
            .mm-market-question{min-width:0;max-width:100%;margin:1.2rem 0;padding:0 1rem;border:1px solid var(--line);border-radius:12px;background:#fffef8;overflow-wrap:anywhere}
            .mm-market-question>summary{display:flex;align-items:center;gap:.68rem;min-height:54px;padding:.85rem 0;cursor:pointer;color:var(--leaf);font-weight:680;list-style:none}
            .mm-market-question>summary::-webkit-details-marker{display:none}
            .mm-market-question>summary svg{flex:none}
            .mm-market-question>summary::after{content:"+";margin-left:auto;font:1.5rem/1 Georgia,serif}
            .mm-market-question[open]>summary::after{content:"−"}
            .mm-market-question p{font-size:.93rem;line-height:1.5;margin:0 0 .85rem}
            .mm-market-question .stack{min-width:0;gap:.85rem;margin:0 0 1rem}
            .mm-market-question fieldset{border:0;padding:0;margin:0;min-width:0}
            .mm-market-question legend{font-size:.9rem;font-weight:640;margin-bottom:.55rem}
            .mm-market-question .mm-market-options{max-height:18rem;overflow:auto}
            .mm-market-question label.mm-market-choice{display:flex;flex-direction:row;align-items:center;min-height:54px;gap:.75rem;padding:.7rem;margin:0;border:1px solid var(--line);background:white;border-radius:8px;cursor:pointer}
            .mm-market-choice+.mm-market-choice{margin-top:.45rem!important}
            .mm-market-choice strong,.mm-market-choice small{display:block;text-align:left;line-height:1.45}
            .mm-market-choice strong{font-size:.96rem}
            .mm-market-choice small{font-size:.87rem;font-weight:400;color:var(--muted)}
            .mm-market-choice input[type=radio]{width:19px;height:19px;accent-color:var(--leaf);margin:0;flex:none}
            .mm-market-question label.mm-market-choice:has(input:checked){border-color:var(--leaf);background:#edf3e7}
            .mm-market-question .button{white-space:normal;min-height:44px;line-height:1.4}
        </style>
    @endpush
    <details id="bring-to-market" class="mm-market-question" @if(request()->boolean('ask') || old('bring_item') === $requestItem) open @endif>
        <summary>
            <svg width="21" height="21" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round">
                <path d="M8 18H6a3 3 0 0 1-3-3V6a3 3 0 0 1 3-3h12a3 3 0 0 1 3 3v9a3 3 0 0 1-3 3h-4l-6 4zM8 9h8M8 13h5"/>
            </svg>
            Bring it to market
        </summary>
        @if($requestOptions['closed'])
            <p>This conversation is closed. <a class="text-link" href="{{ route('marketplace.public.account.maker-messages', $requestMaker->id) }}">Read past messages</a></p>
        @else
            <p>Ask {{ $requestMaker->name }} to bring this piece so you can see it in person. A message won’t reserve it, place an order or charge you.</p>
            @if(!$requestShopper)
                <p><a class="text-link" href="{{ route('marketplace.public.account') }}" target="_blank" rel="noopener">Sign in</a> or <a class="text-link" href="{{ route('marketplace.public.join', ['role'=>'customer']) }}" target="_blank" rel="noopener">join</a> in a new tab. Then <a class="text-link" href="{{ request()->url() }}?ask=1#bring-to-market">return here and refresh</a> to choose a market.</p>
            @else
                <form class="stack" method="{{ $requestOptions['following'] ? 'get' : 'post' }}" action="{{ route($requestOptions['following'] ? 'marketplace.public.account.maker-messages' : 'marketplace.public.account.maker-messages.send', $requestMaker->id) }}">
                    @unless($requestOptions['following'])
                        @csrf
                        <input type="hidden" name="action" value="market_follow">
                    @endunless
                    <input type="hidden" name="bring_item" value="{{ $requestItem }}">
                    <fieldset>
                        <legend>Where would you like to meet?</legend>
                        <div class="mm-market-options">
                            @foreach($requestOptions['markets'] as $appearance)
                                <label class="mm-market-choice">
                                    <input type="radio" name="bring_market" value="{{ $appearance->id }}" required @checked($requestOptions['markets']->count() === 1 || (int) old('bring_market') === $appearance->id)>
                                    <span>
                                        <strong>{{ $appearance->name }}</strong>
                                        <small>{{ $appearance->dateLabel() }}</small>
                                        <small>{{ $appearance->address }}</small>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                    @unless($requestOptions['following'])
                        <small>Follow this maker to exchange private messages. You’ll review your question before sending it.</small>
                    @endunless
                    <button class="button secondary">{{ $requestOptions['following'] ? 'Review request' : 'Follow and review request' }}</button>
                </form>
            @endif
        @endif
    </details>
@endif
