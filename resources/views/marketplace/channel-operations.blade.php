@extends('marketplace.management-layout', ['consoleRole'=>'operator','consoleContext'=>'Channel commissions','consoleBase'=>'/marketplace/operations'])
@section('title', 'Shopify channel commissions')
@section('content')
<main class="page-shell">
    <h1>Shopify channel commissions</h1>
    <p>Shopify pays these makers directly. These balances show Markets &amp; Makers fees on their confirmed channel orders.</p>
    <form method="get" class="inline-actions">
        <label>Show<select name="state"><option value="">All receipts</option>
            @foreach(['receivable'=>'Commission owed','reversed'=>'Refunded','review'=>'Needs review','test'=>'Test receipts'] as $state=>$label)
                <option value="{{ $state }}" @selected(($filters['state'] ?? '') === $state)>{{ $label }}</option>
            @endforeach
        </select></label><button class="button compact">Filter</button>
    </form>
    @forelse($receipts as $receipt)
        <article class="panel"><h2>{{ $makers[$receipt->subject_id] ?? 'Maker' }} · {{ $receipt->result['number'] }}</h2>
            <p>{{ $receipt->result['test'] ? 'Test receipt · ' : '' }}{{ ucfirst($receipt->status) }} · Net merchandise
                &#36;{{ number_format($receipt->result['merchandise_cents'] / 100, 2) }}</p>
            <p>{{ $receipt->result['fee_cents'] === null ? 'Verify the allocation before billing.' : 'Commission and unit fees $'.number_format($receipt->result['fee_cents'] / 100, 2) }}</p>
        </article>
    @empty<p>No matching receipts.</p>@endforelse
    {{ $receipts->links('marketplace.partials.pagination') }}
</main>
@endsection
