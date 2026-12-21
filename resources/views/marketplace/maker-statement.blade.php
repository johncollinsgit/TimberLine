@extends('marketplace.management-layout', ['consoleRole'=>'maker', 'consoleContext'=>$maker->name, 'consoleTab'=>'earnings', 'consoleBase'=>'/maker/'.$maker->id])
@section('title', 'Payout details · '.$maker->name)
@section('content')
@php($money = \App\Services\Marketplace\MarketCloseout::money(...))
<section class="mf-finances mf-statement" aria-labelledby="statement-title">
    <div class="mf-row">
        <a href="{{ route('marketplace.public.maker.dashboard', ['id' => $maker->id, 'tab' => 'earnings']) }}#payout-history">All payouts</a>
        <a href="{{ route('marketplace.public.maker.payouts.csv', [$maker->id, $payout['uuid']]) }}" download>Download CSV</a>
    </div>
    @if($sandbox)<p class="mf-sandbox">Sandbox · Test payout</p>@endif
    <div class="mf-card">
        <div class="mf-balances">
            <div>
                <p>Payout · {{ $payout['date'] }}</p>
                <h1 id="statement-title">{{ $money($payout['amount']) }}</h1>
            </div>
        </div>
        <div class="mf-outcome">
            <b>{{ $payout['status'] }}</b>
            <p>{{ $payout['confirmed'] ? 'Bank confirmed '.$payout['confirmed'] : $payout['note'] }}</p>
            @if($payout['status'] === 'Deposit failed')<a href="{{ route('marketplace.public.help') }}">Contact support</a>@endif
        </div>
    </div>
    <h2>{{ $orders->count() }} {{ Str::plural('order', $orders->count()) }}</h2>
    @foreach($orders as $item)
        @include('marketplace.partials.maker-finance-order', ['expanded' => $orders->count() === 1])
    @endforeach
</section>
@endsection
