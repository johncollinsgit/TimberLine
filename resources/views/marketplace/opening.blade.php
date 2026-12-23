@extends('marketplace.layout')
@section('title', 'Early access')
@section('content')
<section class="mm-opening" aria-labelledby="mm-opening-title">
    @include('marketplace.partials.opening', ['inDialog' => false])
</section>
@endsection
