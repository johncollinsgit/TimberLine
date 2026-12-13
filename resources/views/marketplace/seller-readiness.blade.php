@extends('marketplace.management-layout',['consoleRole'=>'operator','consoleContext'=>'Everbranch','consoleTitle'=>'Seller readiness','consoleTab'=>'sellers','consoleBase'=>'/marketplace/operations'])
@section('title','Seller readiness')
@section('content')
<main class="page-shell">
    <div class="heading-row"><h1>Seller readiness</h1><a class="text-link" href="{{ route('marketplace.operator.launch') }}">Payment controls</a></div>

    <section class="panel">
        @foreach($choices as $key=>$choice)
            <details><summary>{{ $choice['name'] }} · {{ $choice['blockers'] ? count($choice['blockers']).' issues' : (in_array($key,$selected,true) ? 'Open' : 'Paused') }}</summary>
                <ul>@foreach($choice['blockers'] as $issue)<li>{{ $issue }}</li>@endforeach</ul><a href="{{ $choice['setup'] }}">{{ $choice['action'] }}</a></details>
        @endforeach
        <p>Shop Pay · {{ $wallet ? 'Connected' : 'Unavailable' }} &nbsp; FedEx · {{ $shipping ? 'Configured' : 'Setup required' }}</p>
        <a href="{{ route('marketplace.operator.labels') }}">Postage review · {{ $attention['unresolved'] }} unresolved · {{ $attention['negative'] }} negative balances</a>
    </section>
    <form class="inline-actions" method="get"><label>Find a maker<input type="search" name="q" value="{{ request('q') }}"></label><button class="button compact">Search</button></form>
    @foreach($rows as $row)
        @php($shop=$row['maker'])
        <section class="panel" id="shop-{{ $shop->id }}">
            <div class="heading-row"><h2><a href="{{ route('marketplace.operator.maker.detail',$shop->id) }}">{{ $shop->name }}</a></h2>
                <strong>{{ ucfirst($shop->status) }} · {{ isset($row['plan']['submitted']) ? 'Submitted' : 'Setting up' }}</strong></div>
            <p>{{ $row['promised'] ? 'Promise signed' : 'Promise missing' }} · {{ $row['studio'] ? ($shop->videoTrustVersion() ? 'Trusted publisher' : 'Studio with review') : 'Studio closed' }}</p>
            @if($row['native'])<p>{{ $row['accepted']->count() }} of {{ $row['listings']->count() }} approved listings have accepted rates.</p>@endif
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
                                <label>Rehearsal record or test order reference<input name="proof" minlength="5" maxlength="160" required></label>
                                <label style="display:flex;flex-direction:row;gap:12px"><input type="checkbox" name="reconciled" value="1" required style="width:20px;height:20px;min-height:0;flex:none;accent-color:#254a38"> I verified payment, fulfillment, fees, refund and payout evidence for this method.</label>
                                <button name="action" value="approve" class="button">Verify {{ $label }}</button>
                            @endif
                        </form>
                    @endif
                </details>
            @endforeach
        </section>
    @endforeach
    {{ $makers->links('marketplace.partials.pagination') }}
</main>
@endsection
