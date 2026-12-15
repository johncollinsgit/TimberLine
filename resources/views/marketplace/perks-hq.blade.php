@extends('marketplace.management-layout', ['consoleRole'=>'operator','consoleContext'=>'Everbranch','consoleTitle'=>'Funded perks','consoleTab'=>'hq','consoleBase'=>route('marketplace.operator.index')])
@section('title','Funded perks')
@section('content')
@php($money = \App\Services\Marketplace\MarketCloseout::money(...))
<section style="max-width:54rem;margin:auto">
    <h1>Funded perks</h1>
    <p>Check the original purchase for refunds or missing records. Redeemed perks stay charged to the sponsor budget.</p>
    <div class="dashboard-list">
        @forelse($claims as $claim)
            <article class="panel" style="padding:14px 18px">
                <div class="heading-row">
                    <strong>{{ $claim['title'] ?? 'Unavailable offer' }} · {{ $money($claim['cost']) }}</strong>
                    <span @class(['badge','warning'=>str_contains(strtolower($claim['state']),'review')])>{{ $claim['state'] }}</span>
                </div>
                <p class="help" style="margin:.5rem 0 0">Claim #{{ $claim['id'] }} · {{ $claim['market'] ?? 'Market unavailable' }}</p>
                @if(isset($claim['funded']))
                    <p class="help" style="margin:.4rem 0 0">Offer budget {{ $money($claim['funded']) }} · Claimed {{ $money($claim['committed']) }} · Spent {{ $money($claim['spent']) }}</p>
                @endif
            </article>
        @empty
            <p>No perks claimed yet.</p>
        @endforelse
    </div>
    {{ $claims->links('marketplace.partials.pagination') }}
</section>
@endsection
