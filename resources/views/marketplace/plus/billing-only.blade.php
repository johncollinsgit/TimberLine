@extends('marketplace.layout')
@section('title', 'Maker Plus billing')
@push('head')
    <link rel="stylesheet" href="/images/marketplace/basket/maker-plus.css?v=4">
@endpush
@section('content')
<div class="page-shell mplus">
    <section class="mplus-renew">
        <h1>Maker Plus billing</h1>
        <p>{{ $maker->name }} is suspended. Shop suspension does not cancel your subscription.</p>
        @if($billing['can_manage'])
            @include('marketplace.plus.portal')
        @else
            <p>Contact support to check or cancel your subscription.</p>
        @endif
        <a class="button secondary" href="{{ url('/help') }}">Contact support</a>
    </section>
</div>
@endsection
