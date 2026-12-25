@extends('marketplace.layout')
@section('title', 'Booth balance')
@include('marketplace.series.styles')
@section('content')
<section class="mm-series">
    <h1>{{ $vendor->market->name }}</h1>
    <p>Canceled · {{ $vendor->market->dateLabel() }}</p>
    <section class="series-box" style="margin-top:14px">
        <h2>{{ $vendor->name }}</h2>
        @include('marketplace.series.balance', ['staff' => false])
    </section>
</section>
@endsection
