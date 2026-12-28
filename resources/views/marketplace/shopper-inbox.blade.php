@extends('marketplace.layout')
@section('title', 'Your messages')
@section('hide-footer', 'true')
@section('content')
@include('marketplace.partials.chat-style')
<div class="inbox-shell" data-inbox>
    @include('marketplace.partials.chat-list', ['current'=>null])
</div>
@endsection
