@extends('marketplace.management-layout', ['consoleRole'=>'maker', 'consoleContext'=>$maker->name, 'consoleBase'=>'/maker/'.$maker->id, 'consoleTab'=>'audience', 'consoleTitle'=>'Followers & messages'])
@section('title', 'Followers & messages')
@section('hide-footer', 'true')
@section('content')
@include('marketplace.partials.chat-style')
<div class="inbox-shell" data-inbox>
    @include('marketplace.partials.chat-list', ['current'=>null])
</div>
@endsection
