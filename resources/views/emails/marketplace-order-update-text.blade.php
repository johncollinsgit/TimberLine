{{ $heading }} · {{ $receipt['number'] }}

{{ $summary }}

@foreach($receipt['items'] as $item)
@if($item['quantity'] > 0){{ $item['quantity'] }} × @endif{{ $item['title'] }}@if($item['maker']) · {{ $item['maker'] }}@endif

@endforeach
@if($receipt['amount_cents'] !== null)
{{ $receipt['kind'] === 'refunded' ? 'Refund' : 'Total paid' }} ${{ number_format($receipt['amount_cents'] / 100, 2) }} {{ $receipt['currency'] }}
@endif

{{ $receipt['maker'] ? 'Open Maker orders' : 'View your order' }}
{{ $receipt['url'] }}

{{ $receipt['maker'] ? 'Sign in with your maker account.' : 'Sign in with the email used for this order.' }}
Markets & Makers · {{ $receipt['host'] }}
