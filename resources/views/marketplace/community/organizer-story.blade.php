@extends('marketplace.layout')
@section('title', 'New market story · '.$event->name)
@section('hide-footer', true)
@section('content')
    <div class="page-shell">
        @include('marketplace.community.story-editor', ['writingForShop' => false])
    </div>
@endsection
