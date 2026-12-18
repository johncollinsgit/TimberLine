@extends('marketplace.management-layout', ['consoleRole'=>'maker', 'consoleContext'=>$maker->name, 'consoleTab'=>'orders', 'consoleBase'=>'/maker/'.$maker->id])
@section('title', 'Shopify sales and commissions')
@section('content')
<div class="page-shell">
    <a class="text-link" href="{{ route('marketplace.public.maker.dashboard',['id'=>$maker->id,'tab'=>'orders']) }}">All marketplace orders</a>
    <h1>Shopify sales and commissions</h1>
    <p>Your Shopify store collected these payments. Markets &amp; Makers records the fees agreed at checkout.</p>
    @forelse($receipts as $entry)
        <article class="panel"><h2>{{ $entry->result['number'] }}</h2>
            <p>{{ str($entry->result['payment'])->replace('_', ' ')->lower()->ucfirst() }} · {{ str($entry->result['fulfillment'])->replace('_', ' ')->lower()->ucfirst() }}</p>
            <p>Net merchandise ${{ number_format($entry->result['merchandise_cents'] / 100, 2) }} · {{ $entry->result['units'] }} units</p>
            @if($entry->status === 'review')<p>Allocation under review</p>
            @else<p>{{ $entry->result['test'] ? 'Test commission' : 'Commission balance' }} ${{ number_format($entry->result['fee_cents'] / 100, 2) }}</p>@endif
        </article>
    @empty<p>Confirmed channel orders appear here after payment.</p>@endforelse
    {{ $receipts->links('marketplace.partials.pagination') }}
</div>
@endsection
