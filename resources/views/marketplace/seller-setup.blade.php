@extends('marketplace.management-layout',['consoleRole'=>'maker','consoleTitle'=>'Shop setup','consoleTab'=>'launch','consoleContext'=>$maker->name,'consoleBase'=>'/maker/'.$maker->id])
@section('title','Shop setup')
@php
    $sellingPaths = \App\Services\Marketplace\SellerLaunch::PATHS;
    $sellingPaths['marketplace'] = \App\Services\Marketplace\MarketplaceBrand::name();
    $showPlanning = $maker->status === 'pending' && request()->query('setup') !== 'free'
        && \App\Services\Marketplace\MakerPlusAccess::verifiedSession(request());
@endphp
@push('head')
<style>

.mm-console .setup-guide{max-width:620px;margin:0 auto;overflow-wrap:anywhere}
.setup-guide .shop-title{display:flex;gap:9px;align-items:center;min-height:44px}
.mm-console .setup-guide h1{margin:0;font-size:21px;line-height:1.15}
.setup-guide .shop-title img{width:34px;height:34px;object-fit:cover;border-radius:50%}
.setup-guide .shop-title a{margin-left:auto;flex:none;line-height:44px;font-size:14px}
.mm-console .setup-guide .panel{padding:0 14px;margin:5px 0}
.mm-console .setup-guide .panel.setup-first-product{display:grid;grid-template-columns:minmax(0,1fr) 164px;align-items:center;gap:10px 12px;padding:14px;margin-bottom:10px}
.mm-console .setup-guide .setup-first-product .button{font-size:14px;min-height:44px;display:inline-flex;align-items:center;justify-content:center;gap:7px;border-radius:99px}
.setup-guide .setup-first-product .mh-icon{width:18px;height:18px}
.mm-console .setup-guide .panel.setup-planning{background:#edf3e9;border-color:#cbdcc9}
.setup-planning .button .mh-icon{color:#f6d89e}
.setup-guide .setup-status{display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;margin:0;min-height:44px}
.setup-guide button[data-welcome-replay]:not([hidden]){font:600 14px var(--sans,system-ui);background:none;color:#244d39;border:0;padding:0;min-height:44px;cursor:pointer}
@media(min-width:1080px){.setup-guide button[data-welcome-replay]{display:none}}
@media(max-width:540px){.mm-console .setup-guide .panel.setup-first-product{grid-template-columns:minmax(0,1fr)}}
.setup-guide summary,.setup-guide .step{display:flex;justify-content:space-between;gap:8px;align-items:center;min-height:44px;line-height:1.22;cursor:pointer;font-size:15px;text-decoration:none}
.setup-guide summary span,.setup-guide .step span,.setup-guide .step:hover b{font-size:14px;color:#29563e;text-align:right;text-decoration:underline;text-underline-offset:3px}
.setup-guide summary:after,.setup-guide summary::-webkit-details-marker{display:none}
.mm-console .setup-guide details,.setup-guide .step{border:0;border-top:1px solid #dfe6dc;padding:0;margin:0}
.mm-console .setup-guide details:first-child{border-top:0}
.mm-console .setup-guide details[open]{padding-bottom:10px}
.setup-guide details[open]>.setup-path{font-size:16px}
.setup-guide details[open]>.setup-path span{display:none}
.mm-console .setup-guide .choice{display:flex;flex-direction:row;gap:10px;align-items:center;padding:8px 10px;min-height:55px;line-height:1.22;font-size:15px;font-weight:650;cursor:pointer;border:1px solid #d8dfd4;border-radius:9px}
.mm-console .setup-guide .choice:has(:checked){border-color:#275441;background:#edf4ec}
.mm-console .setup-guide .choice input{flex:none;width:19px;height:19px;min-height:0;margin:0;accent-color:#275441}
.mm-console .setup-guide form.stack{gap:6px;margin:0}
.mm-console .setup-guide small{display:block;font-weight:400;line-height:1.2;font-size:14px;margin-top:2px;color:#43564c}
.mm-console .setup-guide .choice:hover{border-color:#275441}
.mm-console .setup-guide [data-path-choice] button{margin-top:0;min-height:44px;font-size:16px}
.mm-console .setup-guide .step:hover{background:#f6f8f4}
.mm-console .setup-guide .step:hover b{font-size:inherit}
@media(max-width:420px){.mm-console .setup-guide .panel{padding:0 10px}.setup-guide .step span{max-width:48%}}
.setup-guide .path-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:6px}
.mm-console .setup-guide .path-grid .choice{padding:6px 8px;min-height:46px;gap:7px;font-size:14px;line-height:1.12}
.mm-console .setup-guide .choice:focus-within{outline:2px solid #254738;outline-offset:1px}
.mm-console .setup-guide .path-grid input{width:16px;height:16px}
.setup-guide .path-note{font-size:14px;line-height:1.35;color:#41564b;padding:3px 1px}
.setup-guide .path-note span{display:none}
@foreach($sellingPaths as $key=>$name)
.setup-guide .path-grid:has([value="{{ $key }}"]:checked)+.path-note #how-{{ $key }}{display:block}
@endforeach
@media(max-width:359px){.mm-console .setup-guide .path-grid .choice{font-size:14px;gap:5px;padding:5px 6px}}
.mm-console .setup-guide .panel.setup-next{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px 14px;margin:6px 0 12px;background:#f0f4eb}
.setup-next h2{font:inherit;font-weight:650;margin:0;color:var(--ink)}
.setup-next .button{display:inline-flex;align-items:center;justify-content:center;text-align:center;min-height:44px;flex-shrink:0}
.setup-guide :is([id^="setup-test-"],#submit-shop-setup){scroll-margin-top:80px}
@media(max-width:480px){.mm-console .setup-guide .panel.setup-next{align-items:stretch;flex-direction:column;gap:8px}}
</style>
@endpush
@section('content')
<div class="page-shell setup-guide">
    <div class="shop-title">
        <h1>Shop setup</h1>
        @if(empty($plan['path']))<a href="{{ route('marketplace.public.demo.soap') }}">Soap shop demo</a>@endif
    </div>
    @include('marketplace.applications.resume', ['maker' => $maker])
    @if($nextStep)
        <section class="panel setup-next" aria-labelledby="setup-next-title">
            <h2 id="setup-next-title">{{ $nextStep[0] }}</h2>
            <a class="button" href="{{ $nextStep[2] }}">{{ $nextStep[1] }}</a>
        </section>
    @endif
    @if($maker->status==='pending')
        <div class="setup-status">
            Profile in review
            <button type="button" data-welcome-replay hidden>Replay welcome</button>
        </div>
        @if($showPlanning)
            <section class="panel setup-first-product setup-planning" aria-label="Market planning">
                <div><strong>Find your next market</strong><small>See dates and track application deadlines.</small></div>
                <a class="button" href="{{ route('marketplace.public.plus.workspace', $maker->id) }}">
                    @include('marketplace.partials.maker-glyph', ['glyph'=>'star']) Maker Plus
                </a>
            </section>
        @endif
    @endif
    @if($firstProduct)
        <section class="panel setup-first-product" aria-label="First product">
            <div><strong>Start with a product</strong></div>
            <a @class(['button', 'secondary' => $showPlanning]) href="{{ route('marketplace.public.maker.dashboard', ['id'=>$maker->id,'tab'=>'products','new'=>1]) }}#new-product">
                @include('marketplace.partials.maker-glyph', ['glyph'=>'plus']) Add a product
            </a>
        </section>
    @endif
    <section class="panel">
        <details @if(empty($plan['path'])) open @endif>
            <summary class="setup-path"><b id="path-title">How you sell</b><span>{{ $sellingPaths[$path] }}</span></summary>
            <form class="stack" method="post" data-path-choice>@csrf
                <input type="hidden" name="revision" value="{{ $revision }}">
                <div class="path-grid" role="radiogroup" aria-labelledby="path-title">
                    @foreach($sellingPaths as $key=>$name)
                        <label class="choice"><input type="radio" name="path" value="{{ $key }}" aria-describedby="how-{{ $key }}" @checked($key===$path)>{{ $name }}</label>
                    @endforeach
                </div>
                <div class="path-note" aria-live="polite">
                    <span id="how-community">Share your work now. Sell later.</span>
                    <span id="how-shopify">Customers check out in your Shopify store.</span>
                    <span id="how-marketplace">Take payment here. Set up your bank securely in Stripe.</span>
                    <span id="how-both">Use both checkouts. Confirm stock and terms for each.</span>
                </div>
                @if(isset($plan['submitted']))<p>Changing checkout paths pauses selling until the new setup is reviewed.</p>@endif
                <button class="button" name="action" value="path">Continue</button>
            </form>
        </details>
        <a class="step" href="/maker/{{ $maker->id }}/profile"><b>Story & photos</b><span>Edit</span></a>
        @if($studio)<a class="step" href="/maker/{{ $maker->id }}/studio"><b>Studio</b><span>Videos</span></a>@endif
        @if(isset($plan['path']))
            @if($native)
                <a class="step" href="/maker/{{ $maker->id }}?tab=agreements">
                    <b>Maker agreement</b>
                    <span>{{ $pendingAgreements ? 'Review'.($pendingAgreements > 1 ? ' ('.$pendingAgreements.')' : '') : 'Accepted' }}</span>
                </a>
                <a class="step" href="/maker/{{ $maker->id }}?tab=earnings#payout-setup">
                    <b>Finances &amp; payouts</b>
                    <span>{{ match ($payoutStatus) {
                        'ready' => 'Bank connected',
                        'new' => 'Set up payouts',
                        'reserved', 'incomplete' => 'Continue setup',
                        'verifying' => 'Check status',
                        'bank_schedule' => 'Finish bank setup',
                        'unapproved' => 'After approval',
                        'platform_blocked', 'support', 'expired' => 'Get help',
                        default => 'View finances',
                    } }}</span>
                </a>
                @if($studioSetup)
                    <a class="step" href="/maker/{{ $maker->id }}?tab=products"><b>{{ $studioSetup['title'] }}</b><span>{{ ucfirst($studioSetup['status']) }}</span></a>
                @else
                    <a class="step" href="/maker/{{ $maker->id }}/bring"><b>Bring your products</b><span>{{ $listings->count() }} approved</span></a>
                    <a class="step" href="/maker/{{ $maker->id }}?tab=products"><b>Products & stock</b><span>Manage</span></a>
                @endif
            @endif
            @if(isset($methods['shopify']))
                <a class="step" href="/maker/{{ $maker->id }}/store-catalog"><b>Shopify catalog</b><span>{{ $connected ? $hosted->count().' visible' : 'Connect' }}</span></a>
            @endif
            @if($native)
                <a class="step" href="/maker/{{ $maker->id }}/delivery"><b>Delivery</b><span>{{ $studioSetup && $studioSetup['prep'] === null ? 'Set prep time' : (implode(' + ',array_diff_key($methods,['shopify'=>true])) ?: 'Choose') }}</span></a>
            @endif
            @if(!$studioSetup && (isset($methods['pickup']) || ! $native))
                <a class="step" href="/maker/{{ $maker->id }}/markets/plan"><b>Your market dates</b><span>Plan</span></a>
            @endif
            @if(!$studioSetup && !$pickupGap && isset($methods['pickup']) && $maker->status==='approved')
                <a class="step" href="{{ route('marketplace.public.pickup.maker',$maker->id) }}"><b>Pickup locations</b><span>Set offers</span></a>
            @endif
            @if(isset($methods['shopify']) && ! request()->attributes->has('studio_maker'))
                @foreach($connections as $connection)
                    <a class="step" href="{{ route('marketplace.public.selected-catalog.checkout', [$maker->id, $connection->id]) }}">
                        <b>Shopify checkout<small>{{ $connection->payload['domain'] }}</small></b><span>View status</span>
                    </a>
                @endforeach
            @endif
            <details><summary><b>Preview your page</b><span>View</span></summary>
                <h2>{{ $maker->name }}</h2><p>{{ $maker->city }}</p><p>{{ $maker->story }}</p>
                @if($maker->status==='approved')<a class="text-link" href="{{ route('marketplace.public.maker',$maker->slug) }}">View as visitor</a>@endif
            </details>
            @foreach($methods as $method=>$label)
                @if($method==='pickup' && $pickupGap)
                    @if($pickupGap==='location')
                        <a class="step" id="setup-test-pickup" href="{{ route('marketplace.public.maker.dashboard', ['id'=>$maker->id,'tab'=>'markets']) }}">
                            <b>Pickup<small>No confirmed spot</small></b><span>Find a market</span>
                        </a>
                    @else
                        <div class="step" id="setup-test-pickup"><b>Pickup address review</b><small>{{ \App\Services\Marketplace\MarketplaceBrand::name() }}</small></div>
                    @endif
                    @continue
                @endif
                @if($method==='pickup' && $studioSetup)
                    @php($label = 'Studio pickup')
                    @if($studioSetup['waiting'])
                        <details id="setup-test-pickup" open>
                            <summary><b>Studio pickup</b><span>Next step</span></summary>
                            <p>{{ $studioSetup['waiting'] }}</p>
                        </details>
                        @continue
                    @endif
                @endif
                @if($native && $method!=='shopify' && $maker->status==='approved' && !$checked[$method]['tested'] && $accepted->isEmpty())
                    <div class="step" id="setup-test-{{ $method }}"><b>{{ $label }} test</b><small>{{ $listings->isEmpty() ? 'Needs an approved product' : 'Needs maker agreement' }}</small></div>
                    @continue
                @endif
                <details id="setup-test-{{ $method }}" @if(!$checked[$method]['tested'] && $maker->status==='approved') open @endif>
                    <summary><b>{{ $label }}</b><span>{{ $checked[$method]['passed'] ? 'HQ verified' : ($checked[$method]['tested'] ? 'Check passed' : 'Test needed') }}</span></summary>
                    @if($checked[$method]['tested'])<p>{{ $plan['tests'][$method]['summary'] }}</p>@endif
                    @if($maker->status==='approved')
                        <form method="post" class="stack">@csrf
                            <input type="hidden" name="revision" value="{{ $revision }}"><input type="hidden" name="method" value="{{ $method }}">
                            @if($method==='shipping')<p>Use a test delivery address to quote one stocked item. No postage will be bought.</p>
                                @include('marketplace.partials.fedex-address')
                            @elseif($method==='pickup' && $studioSetup)<p>Check Shopify stock and pickup details for {{ $studioSetup['title'] }}.</p>
                            @elseif($method==='pickup')<p>Check stock, your location and the terms your customer will see.</p>
                            @else<p>Check your billing subscription and an available variant. Your customer pays on Shopify.</p>@endif
                            <button class="button secondary" name="action" value="test">Test {{ $method==='pickup' ? 'pickup' : $label }}</button>
                        </form>
                    @else<p>Available after profile approval.</p>@endif
                </details>
            @endforeach
            @if(!empty($studioSetup['waiting']))
                {{-- The reason is next to the studio step. --}}
            @elseif(isset($plan['submitted']) && !collect($checked)->contains('tested',false))
                <p role="status">{{ collect($checked)->contains('passed',false) ? 'With our team for review.' : 'Setup submitted. Payment availability is controlled separately.' }}</p>
            @elseif(!collect($checked)->contains('tested',false) && (!$native || isset($methods['pickup']) || isset($methods['shipping'])))
                <form id="submit-shop-setup" method="post" class="stack" style="margin-top:20px">@csrf
                    <input type="hidden" name="revision" value="{{ $revision }}">
                    @unless($myPromise)
                        @include('marketplace.partials.maker-promise')
                    @endunless
                    <label class="choice"><input type="checkbox" name="rights" value="1" required>I own or have permission to share the images, footage and music I post.</label>
                    <button class="button" name="action" value="submit">Submit for review</button>
                </form>
            @endif
        @endif
    </section>
</div>
@endsection
@include('marketplace.partials.setup-progress')
