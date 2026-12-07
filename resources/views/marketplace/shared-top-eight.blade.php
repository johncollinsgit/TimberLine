@extends('marketplace.layout')
@section('title', 'Top 8 makers')
@section('content')
<div class="page-shell customer-account favorite-page">
    <a class="back-link" href="{{ route('marketplace.public.makers') }}">← Maker directory</a>
    <h1>Top 8 makers</h1>
    @include('marketplace.partials.top-eight', ['editable' => false])
</div>
@endsection
