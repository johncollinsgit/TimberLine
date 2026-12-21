@extends('marketplace.management-layout', [
    'consoleRole' => 'maker', 'consoleContext' => $maker->name, 'consoleBase' => '/maker/'.$maker->id,
    'consoleTab' => 'home', 'consoleTitle' => 'New post',
])
@section('title', 'Post an update · '.$maker->name)
@section('content')
    @include('marketplace.community.story-editor', ['writingForShop' => true])
@endsection
