{!! \App\Services\Marketplace\MarketplaceMailBrand::name() !!} · {!! $receipt['number'] !!}
{{ $heading }}

@if(isset($receipt['pickup_place']) && in_array($receipt['kind'], ['paid', 'ready'], true))
{!! $receipt['pickup_place']['name'] !!}
@if(filled($receipt['pickup_place']['when'] ?? null))
{!! $receipt['pickup_place']['when'] !!}
@endif
{!! $receipt['pickup_place']['address'] !!}

@endif
{!! $summary !!}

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
