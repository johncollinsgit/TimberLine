@extends('marketplace.layout')
@section('title', 'Shopify order')
@push('head')
    <link rel="stylesheet" href="/images/marketplace/basket/store-receipts.css">
@endpush
@section('content')
<article class="store-proof">
    @include('marketplace.partials.store-receipt', ['detail' => true])
</article>
@endsection
