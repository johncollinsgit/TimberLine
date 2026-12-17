@extends('marketplace.management-layout', ['consoleRole'=>'maker', 'consoleContext'=>$maker->name, 'consoleBase'=>'/maker/'.$maker->id, 'consoleTab'=>'audience', 'consoleTitle'=>'Followers & messages'])
@section('title', 'Followers & messages')
@section('content')
@include('marketplace.partials.chat-style')
<div class="mm-chat chat-index">
    @include('marketplace.partials.chat-heading',['asShop'=>true,'compose'=>$compose,'inboxUrl'=>route('marketplace.public.maker.audience',$maker->id)])
    @include('marketplace.partials.chat-list',['asShop'=>true])
    @unless($compose)
    <details class="chat-list">
        <summary>{{ $count }} {{ Str::plural('follower', $count) }}</summary>
        <p>Followers can choose to share their community name with your shop.</p>
        @if($visible->isNotEmpty())
            <ul>@foreach($visible as $follower)<li>{{ $follower->public_name }}</li>@endforeach</ul>
            {{ $visible->links('marketplace.partials.pagination') }}
        @endif
    </details>
    @endunless
</div>
@endsection
