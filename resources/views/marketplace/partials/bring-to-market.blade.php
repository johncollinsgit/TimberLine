@php($requestOptions = app(\App\Services\Marketplace\MarketDayRequests::class)->options($requestShopper, $requestMaker))
@if($requestOptions)
    @push('head')
        <style>
            .mm-market-question{min-width:0;max-width:100%;margin:8px 0 14px;padding:0 12px;border:1px solid var(--line);border-radius:12px;background:var(--surface,#fffef8);overflow-wrap:anywhere}
            .mm-market-question>summary{display:flex;align-items:center;gap:8px;min-height:50px;padding:7px 0;cursor:pointer;color:var(--leaf);font-weight:680;list-style:none}
            .mm-market-question>summary::-webkit-details-marker{display:none}
            .mm-market-question>summary svg{flex:none}
            .mm-market-question .mm-request-chevron{width:20px;height:20px}
            .mm-market-question[open] .mm-request-chevron{transform:rotate(180deg)}
            .mm-market-question .mm-request-kind{display:inline-block;width:max-content;max-width:100%;padding:2px 7px;border-radius:6px;background:#f2e9d9;color:#61452d;font-size:.79rem;font-weight:650;line-height:1.45}
            .mm-market-question>summary .mm-request-kind{flex:none;margin-left:auto;white-space:nowrap}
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
            <span>Ask to see it at a market</span>
            <small class="mm-request-kind">Request only</small>
            <svg class="mm-request-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
        </summary>
        @if($requestOptions['closed'])
            <p>This conversation is closed. <a class="text-link" href="{{ route('marketplace.public.account.maker-messages', $requestMaker->id) }}">Read past messages</a></p>
        @else
            <p>Send {{ $requestMaker->name }} a private message. No reservation or payment.</p>
            @if(!$requestShopper)
                <p>After signing in, <a class="text-link" href="{{ request()->url() }}?ask=1#bring-to-market">return here and refresh</a> to choose a market.</p>
                <div class="stack">
                    <a class="button secondary" href="{{ route('marketplace.public.account', ['role'=>'customer']) }}" target="_blank" rel="noopener">Sign in (new tab)</a>
                </div>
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
