@extends('marketplace.management-layout',['consoleRole'=>'maker','consoleTitle'=>'Shop setup','consoleTab'=>'launch','consoleContext'=>$maker->name,'consoleBase'=>'/maker/'.$maker->id])
@section('title','Shop setup')
@push('head')
<style>

.mm-console .setup-guide{max-width:620px;margin:0 auto;overflow-wrap:anywhere}
.setup-guide .shop-title{display:flex;gap:9px;align-items:center;min-height:44px}
.mm-console .setup-guide h1{margin:0;font-size:21px;line-height:1.15}
.setup-guide .shop-title img{width:34px;height:34px;object-fit:cover;border-radius:50%}
.setup-guide .shop-title a{margin-left:auto;flex:none;line-height:44px;font-size:14px}
.mm-console .setup-guide .panel{padding:0 14px;margin:5px 0}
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
@foreach(\App\Services\Marketplace\SellerLaunch::PATHS as $key=>$name)
.setup-guide .path-grid:has([value="{{ $key }}"]:checked)+.path-note #how-{{ $key }}{display:block}
@endforeach
@media(max-width:359px){.mm-console .setup-guide .path-grid .choice{font-size:14px;gap:5px;padding:5px 6px}}
</style>
@endpush
@section('content')
<div class="page-shell setup-guide">
    <div class="shop-title">
        @if($maker->avatarUrl())<img src="{{ $maker->avatarUrl() }}" alt="">@endif
        <h1>{{ $maker->name }}</h1>
        <a href="{{ route('marketplace.public.demo.soap') }}">Soap shop demo</a>
    </div>
    @if($maker->status==='pending')<p>Profile in review</p>@endif
    <section class="panel">
        <details @if(empty($plan['path'])) open @endif>
            <summary class="setup-path"><b id="path-title">How you sell</b><span>{{ \App\Services\Marketplace\SellerLaunch::PATHS[$path] }}</span></summary>
            <form class="stack" method="post" data-path-choice>@csrf
                <input type="hidden" name="revision" value="{{ $revision }}">
                <div class="path-grid" role="radiogroup" aria-labelledby="path-title">
                    @foreach(\App\Services\Marketplace\SellerLaunch::PATHS as $key=>$name)
                        <label class="choice"><input type="radio" name="path" value="{{ $key }}" aria-describedby="how-{{ $key }}" @checked($key===$path)>{{ $name }}</label>
                    @endforeach
                </div>
                <div class="path-note" aria-live="polite">
                    <span id="how-community">Share your work now. Sell later.</span>
                    <span id="how-shopify">Customers check out in your Shopify store.</span>
                    <span id="how-marketplace">Set aside stock for sales here.</span>
                    <span id="how-both">Set aside separate stock for each checkout.</span>
                </div>
                @if(isset($plan['submitted']))<p>Changing checkout paths pauses selling until the new setup is reviewed.</p>@endif
                <button class="button" name="action" value="path">Continue</button>
            </form>
        </details>
        <a class="step" href="/maker/{{ $maker->id }}/profile"><b>Story & photos</b><span>Edit</span></a>
        @if($studio)<a class="step" href="/maker/{{ $maker->id }}/studio"><b>Studio</b><span>Videos</span></a>@endif
        @if(isset($plan['path']))
            @if($native)
                <a class="step" href="/maker/{{ $maker->id }}/bring"><b>Bring your products</b><span>{{ $listings->count() }} approved</span></a>
                <a class="step" href="/maker/{{ $maker->id }}?tab=products"><b>Products & stock</b><span>Manage</span></a>
            @endif
            @if(isset($methods['shopify']))
                <a class="step" href="/maker/{{ $maker->id }}/store-catalog"><b>Shopify catalog</b><span>{{ $connected ? $hosted->count().' visible' : 'Connect' }}</span></a>
            @endif
            @if($native)
                <a class="step" href="/maker/{{ $maker->id }}/delivery"><b>Delivery</b><span>{{ implode(' + ',array_diff_key($methods,['shopify'=>true])) ?: 'Choose' }}</span></a>
            @endif
            @if(isset($methods['pickup']) || ! $native)
                <a class="step" href="/maker/{{ $maker->id }}/markets/plan"><b>Your market dates</b><span>Plan</span></a>
            @endif
            @if(isset($methods['pickup']) && $maker->status==='approved')
                <a class="step" href="{{ route('marketplace.public.pickup.maker',$maker->id) }}"><b>Pickup locations</b><span>Set offers</span></a>
            @endif
            @if($methods)
                <details><summary><b>Getting paid</b><span>Review</span></summary>
                    @php($fees = \App\Services\Marketplace\MarketplaceRates::labels())
                    <p>Marketplace commission is <strong>{{ $fees[$maker->hasRetailFeeBenefit() ? 'retail' : 'standard'] }}</strong> on merchandise under standard terms. Card fees are separate. <a href="{{ route('marketplace.public.fees') }}">See examples</a></p>
                    @if(isset($methods['shopify']))
                        <p>Customers pay your Shopify store. You pay your processor. Review commissions in <a href="/maker/{{ $maker->id }}/store-catalog">your catalog</a>.</p>
                        <a class="text-link" href="/maker/{{ $maker->id }}/store-catalog?payments=1#shop-pay">Set up Shop Pay</a>
                        @if(config('evergrove_channel.paid_enabled'))
                            @foreach($billingDomains as $domain)
                                <a class="text-link" href="https://admin.shopify.com/store/{{ Str::before($domain, '.') }}/charges/markets-makers/pricing_plans">Review Shopify billing for {{ $domain }}</a>
                            @endforeach
                        @elseif($connected)
                            <p>Paid checkout opens after marketplace billing is verified.</p>
                        @endif
                    @endif
                    @if($native)
                        <p>We deduct commission and {{ $fees['processing'] }} processing per paid order. <a href="/maker/{{ $maker->id }}?tab=agreements">Review your rates</a></p>
                        @if($maker->status === 'approved')
                            <a class="button secondary" href="/maker/{{ $maker->id }}?tab=earnings">Finances &amp; payouts</a>
                        @endif
                        @if(isset($methods['shipping']))<p>Shipping credits offset postage and adjustments. A negative balance pauses new labels until repaid.</p>@endif
                    @endif
                </details>
            @endif
            <details><summary><b>Preview your page</b><span>View</span></summary>
                <h2>{{ $maker->name }}</h2><p>{{ $maker->city }}</p><p>{{ $maker->story }}</p>
                @if($maker->status==='approved')<a class="text-link" href="{{ route('marketplace.public.maker',$maker->slug) }}">View as visitor</a>@endif
            </details>
            @foreach($methods as $method=>$label)
                <details @if(!$checked[$method]['tested'] && $maker->status==='approved') open @endif>
                    <summary><b>{{ $label }}</b><span>{{ $checked[$method]['passed'] ? 'HQ verified' : ($checked[$method]['tested'] ? 'Check passed' : 'Test needed') }}</span></summary>
                    @if($checked[$method]['tested'])<p>{{ $plan['tests'][$method]['summary'] }}</p>@endif
                    @if($maker->status==='approved')
                        <form method="post" class="stack">@csrf
                            <input type="hidden" name="revision" value="{{ $revision }}"><input type="hidden" name="method" value="{{ $method }}">
                            @if($method==='shipping')<p>Use a test delivery address to quote one stocked item. No postage will be bought.</p>
                                @include('marketplace.partials.fedex-address')
                            @elseif($method==='pickup')<p>Check stock, your location and the terms your customer will see.</p>
                            @else<p>Check your billing subscription and an available variant. Your customer pays on Shopify.</p>@endif
                            <button class="button secondary" name="action" value="test">Test {{ $label }}</button>
                        </form>
                    @else<p>Available after profile approval.</p>@endif
                </details>
            @endforeach
            @if(isset($plan['submitted']) && !collect($checked)->contains('tested',false))
                <p role="status">{{ collect($checked)->contains('passed',false) ? 'With our team for review.' : 'Setup submitted. Payment availability is controlled separately.' }}</p>
            @elseif(!collect($checked)->contains('tested',false) && (!$native || isset($methods['pickup']) || isset($methods['shipping'])))
                <form method="post" class="stack" style="margin-top:20px">@csrf
                    <input type="hidden" name="revision" value="{{ $revision }}">
                    @include('marketplace.partials.maker-promise')
                    <label class="choice"><input type="checkbox" name="rights" value="1" required>I own or have permission to share the images, footage and music I post.</label>
                    <button class="button" name="action" value="submit">Submit for review</button>
                </form>
            @endif
        @endif
    </section>
</div>
@endsection
@include('marketplace.partials.setup-progress')
