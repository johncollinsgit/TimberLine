@extends('marketplace.management-layout',['consoleRole'=>'operator','consoleContext'=>'Everbranch','consoleTitle'=>'Seller readiness','consoleTab'=>'sellers','consoleBase'=>'/marketplace/operations'])
@section('title','Seller readiness')
@section('content')
@push('head')
<style>
.mm-main .seller-checks{max-width:740px;margin:auto}
.mm-main .seller-checks .panel{margin:6px 0;padding:6px 12px}
.seller-checks .heading-row,.seller-checks .search-row{display:flex;align-items:center;justify-content:space-between;gap:8px;margin:0;min-height:38px;flex-wrap:wrap}
.mm-main .seller-checks :is(h1,h2){margin:0;font-size:17px}
.seller-checks .search-row label{flex:1;min-width:90px}
.seller-checks .search-row input{width:100%;font-size:16px}
.seller-checks .search-row .button{margin:0;min-height:44px;font-size:15px}
.mm-main .seller-checks details{margin:0;padding:0;border:0}
.mm-main .seller-checks :is(p,summary,label){font-size:14px;line-height:1.35;margin:2px 0}
.mm-main .seller-checks summary{display:flex;align-items:center;min-height:44px;border-top:1px solid var(--line);font-weight:600}
.mm-main .seller-checks summary:after{content:'+';margin-left:auto;font-size:20px}
.mm-main .seller-checks details[open]>summary:after{content:'−'}
.mm-main .seller-checks form.stack{gap:6px;margin:6px 0}
.mm-main .seller-checks .text-link{font-size:14px;min-height:44px;display:inline-flex;align-items:center}
.mm-main .seller-checks .pay-checks>summary{border-top:0}
.mm-main .seller-checks .pay-checks{margin-bottom:6px}
.mm-main .seller-checks form.stack button{font-size:15px}
</style>
@endpush
<div class="page-shell seller-checks" role="region" aria-label="Seller readiness">
    @php($issueCount=collect($choices)->sum(fn ($choice)=>count($choice['blockers']))+$attention['unresolved']+$attention['negative'])
    <details class="pay-checks" @if($issueCount) open @endif>
        <summary>Checkout &amp; postage{{ $issueCount ? ' · '.$issueCount.' to review' : '' }}</summary>
        <section class="panel">
        <a class="text-link" href="{{ route('marketplace.operator.launch') }}">Payment controls</a>
        @foreach($choices as $key=>$choice)
            <details><summary>{{ $choice['name'] }} · {{ $choice['blockers'] ? count($choice['blockers']).' issues' : (in_array($key,$selected,true) ? 'Open' : 'Paused') }}</summary>
                <ul>@foreach($choice['blockers'] as $issue)<li>{{ $issue }}</li>@endforeach</ul><a href="{{ $choice['setup'] }}">{{ $choice['action'] }}</a></details>
        @endforeach
        <p>Shop Pay · {{ $wallet ? 'Connected' : 'Unavailable' }} @foreach($shipping as $carrier)
            &nbsp; {{ $carrier->value }} · {{ $carrier->labelsReady($carrier->testMode()) ? ($carrier->testMode() ? 'Test mode' : 'Configured') : 'Setup required' }}
        @endforeach</p>
        <a class="text-link" href="{{ route('marketplace.operator.labels') }}">Postage · {{ $attention['unresolved'] }} open · {{ $attention['negative'] }} negative</a>
        </section>
    </details>
    <form class="search-row" method="get"><label><input type="search" aria-label="Find a maker" placeholder="Find a maker" name="q" value="{{ request('q') }}"></label><button class="button secondary">Search</button></form>
    @foreach($rows as $row)
        @php($shop=$row['maker'])
        <section class="panel" id="shop-{{ $shop->id }}">
            <div class="heading-row"><h2><a href="{{ route('marketplace.operator.maker.detail',$shop->id) }}">{{ $shop->name }}</a></h2>
                <strong>{{ ucfirst($shop->status) }} · {{ isset($row['plan']['submitted']) ? 'Submitted' : 'Setting up' }}</strong></div>
            <p>{{ $row['promised'] ? 'Promise signed' : 'Promise missing' }} · {{ $row['studio'] ? ($shop->videoTrustVersion() ? 'Trusted publisher' : 'Studio with review') : 'Studio closed' }}</p>
            @if($row['native'])<p>{{ $row['accepted']->count() }}/{{ $row['listings']->count() }} rates accepted.</p>@endif
            @if(isset($row['methods']['shopify']))<p>Shopify · {{ $row['hosted']->count() }} visible variants · {{ $row['terms'] ? 'Fee agreement found' : 'Check fee agreement' }}</p>@endif
            @foreach($row['methods'] as $method=>$label)
                @php($state=$row['checked'][$method])
                <details><summary>{{ $label }} · {{ $state['passed'] ? 'Verified' : ($state['tested'] ? 'Check passed' : 'Test needed') }}</summary>
                    @if($state['tested'])<p>{{ $row['plan']['tests'][$method]['summary'] }}</p>@endif
                    @if($state['passed'] || ($state['tested'] && isset($row['plan']['submitted']) && $shop->status==='approved'))
                        <form class="stack" method="post" action="{{ route('marketplace.operator.sellers.review',$shop->id) }}">@csrf
                            <input type="hidden" name="revision" value="{{ $row['revision'] }}"><input type="hidden" name="method" value="{{ $method }}"><input type="hidden" name="signature" value="{{ $state['signature'] }}">
                            @if($state['passed'])
                                <p>Evidence · {{ $row['plan']['verified'][$method]['proof'] }}</p>
                                <button name="action" value="pause" class="button secondary">Pause {{ $label }}</button>
                            @else
                                <label>Test order or rehearsal ID<input name="proof" minlength="5" maxlength="160" required></label>
                                <label style="display:flex;flex-direction:row;gap:12px"><input type="checkbox" name="reconciled" value="1" required style="width:20px;height:20px;min-height:0;flex:none;accent-color:#254a38"> I verified payment, fees, fulfillment, refund and payout.</label>
                                <button name="action" value="approve" class="button">Verify {{ $label }}</button>
                            @endif
                        </form>
                    @endif
                </details>
            @endforeach
        </section>
    @endforeach
    {{ $makers->links('marketplace.partials.pagination') }}
</div>
@endsection
