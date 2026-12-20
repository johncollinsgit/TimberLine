@foreach($items as $item)
@php
    $detail = \App\Mail\MarketplaceOrderUpdateMail::itemDetails($item);
    $parts = [
        ($detail['quantity'] > 0 ? $detail['quantity'].' × ' : '').$detail['title'],
        $detail['maker'],
        $detail['unit'] !== null && $detail['quantity'] > 0 ? $detail['unit'].' each' : $detail['unit'],
        $detail['total'],
    ];
@endphp
{!! implode(' · ', array_filter($parts)) !!}
@if($detail['url'])
{!! $detail['url'] !!}
@endif
@endforeach
