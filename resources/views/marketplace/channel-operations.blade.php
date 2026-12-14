@extends('marketplace.management-layout', ['consoleRole'=>'operator','consoleContext'=>'Channel commissions','consoleBase'=>'/marketplace/operations'])
@section('title', 'Shopify channel commissions')
@section('content')
<main class="page-shell">
    <h1>Shopify channel commissions</h1>
    <p>Shopify pays these makers directly. These balances show Markets &amp; Makers fees on their confirmed channel orders.</p>
    <form method="get" class="inline-actions">
        <label>Show<select name="state"><option value="">All receipts</option>
            @foreach(['receivable'=>'Commission owed','reversed'=>'Refunded','review'=>'Allocation review','correction'=>'Refund credit review','test'=>'Test receipts'] as $state=>$label)
                <option value="{{ $state }}" @selected(($filters['state'] ?? '') === $state)>{{ $label }}</option>
            @endforeach
        </select></label><button class="button compact">Filter</button>
    </form>
    @forelse($receipts as $receipt)
        <article class="panel"><h2>{{ $makers[$receipt->subject_id] ?? 'Maker' }} · {{ $receipt->result['number'] }}</h2>
            <p>{{ $receipt->result['test'] ? 'Test receipt · ' : '' }}{{ ucfirst($receipt->status) }} · Net merchandise
                &#36;{{ number_format($receipt->result['merchandise_cents'] / 100, 2) }}</p>
            <p>{{ $receipt->result['fee_cents'] === null ? 'Verify the allocation before billing.' : 'Agreed fees $'.number_format($receipt->result['fee_cents'] / 100, 2) }}</p>
            @if(!($receipt->result['test'] ?? true) && in_array($receipt->status,['receivable','reversed'],true))
                @php($balance=$balances[$receipt->id] ?? [])
                <p>Submitted {{ '$'.number_format(($balance['submitted'] ?? 0)/100,2) }} · Invoiced {{ '$'.number_format(($balance['billed'] ?? 0)/100,2) }} · Received {{ '$'.number_format(($balance['collected'] ?? 0)/100,2) }}</p>
                @if($balance['review'] ?? false)
                    <p class="notice">Refund needs review. We couldn’t verify the original charge and refund in the same Shopify billing cycle. Check the Partner statement for any credit due before recording evidence.</p>
                @endif
                @if($balance)
                <details><summary>Match Partner evidence</summary>
                    @foreach($balance['records'] ?? [] as $record)
                        <p>{{ $record->payload['reference'] }} · {{ ucfirst($record->status) }} · {{ '$'.number_format($record->payload['delta']/100,2) }}</p>
                    @endforeach
                    <form class="stack" method="post" action="{{ route('marketplace.operator.commission.match',$receipt->id) }}">@csrf
                        <label>Statement<select name="stage"><option value="billed">Invoice</option><option value="collected">Partner payout</option></select></label>
                        <label>Unique statement line reference<input name="reference" minlength="5" maxlength="120" required></label>
                        <label>Amount in USD, negative for a reversal<input name="amount" type="number" step=".01" required></label>
                        <label><input type="checkbox" name="verified" value="1" required style="width:20px;height:20px"> I matched this amount to the Partner statement for this order.</label>
                        <button class="button">Record evidence</button>
                    </form>
                </details>
                @endif
            @endif
        </article>
    @empty<p>No matching receipts.</p>@endforelse
    {{ $receipts->links('marketplace.partials.pagination') }}
</main>
@endsection
