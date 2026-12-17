@extends('marketplace.layout')
@section('title', 'Your messages')
@section('content')
@include('marketplace.partials.chat-style')
<div class="mm-chat chat-index">
    @include('marketplace.partials.chat-heading',['asShop'=>false,'compose'=>false,'inboxUrl'=>route('marketplace.public.account.messages')])
    @include('marketplace.partials.organizer-conversations')
    @unless($filter)
    @if($shops->isNotEmpty())
        <section class="chat-list">
            <h2>Shop inboxes</h2>
            @foreach($shops as $shop)
                <a class="chat-entry" href="{{ route('marketplace.public.maker.audience', $shop->id) }}">
                    <strong>{{ $shop->name }}</strong>
                    @if($shop->unread_count)<span class="chat-unread">{{ $shop->unread_count }} unread</span>@else<small>Open inbox</small>@endif
                </a>
            @endforeach
        </section>
    @endif
    @if($threads->total() || !$inquiries->total())
        @include('marketplace.partials.chat-list',['asShop'=>false])
    @endif
    @if($contacts->isNotEmpty())
    <section class="chat-list">
        <h2>Start a conversation</h2>
        @foreach($contacts as $maker)
            <a class="chat-entry" href="{{ route('marketplace.public.account.maker-messages', $maker->id) }}">
                <strong>{{ $maker->name }}</strong><span>Message maker</span>
            </a>
        @endforeach
        {{ $contacts->links('marketplace.partials.pagination') }}
    </section>
    @endif
    @endunless
</div>
@endsection
