{!! \App\Services\Marketplace\MarketplaceMailBrand::name() !!} · {!! $receipt['number'] !!}
{{ $heading }}

{{ $summary }}

@include('emails.partials.marketplace-order-items-text', ['items' => $receipt['items']])

@if($amount !== null)
@foreach($charges as $label => $value)
{{ $label }} {{ $value }}
@endforeach
{{ $amountLabel }} {{ $amount }}

@endif
{{ $action }}
{!! $receipt['url'] !!}

Questions? Reply to this email or contact {!! $receipt['reply_to'] !!}
