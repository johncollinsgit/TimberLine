@extends('marketplace.layout')
@section('title','Pickup chat')
@section('content')
<div class="page-shell narrow">
    <a class="back-link" href="{{ route('marketplace.public.account') }}">Your account</a>
    <h1>Pickup with {{ $shopName }}</h1>
    <section class="panel stack" style="overflow-wrap:anywhere">
        <p>A buyer listed you as a pickup contact. Messages with this shop are saved under their order. Never send a pickup code in chat.</p>
        @if($accepted)
            @forelse($events as $event)
                <article class="section-box">
                    <strong>{{ $event['from_shop'] ? $shopName : 'You' }}</strong>
                    <small> · {{ \Illuminate\Support\Carbon::parse($event['time'])->timezone('America/New_York')->format('M j, g:i A T') }}</small>
                    <p class="preserve-lines">{{ $event['body'] }}</p>
                </article>
            @empty
                <p>You can now coordinate pickup with the shop.</p>
            @endforelse
        @endif
        <form method="post" class="stack">@csrf
            <input type="hidden" name="request_id" value="{{ Str::uuid() }}">
            <input type="hidden" name="recipient" value="{{ $recipient }}">
            @if($accepted)
                <label>Pickup message<textarea name="body" required maxlength="1500" rows="3"></textarea></label>
                <button class="button" name="action" value="message">Send in app</button>
            @else
                <button class="button" name="action" value="accept">Accept pickup chat</button>
            @endif
        </form>
        <form method="post">@csrf
            <input type="hidden" name="request_id" value="{{ Str::uuid() }}">
            <input type="hidden" name="recipient" value="{{ $recipient }}">
            <button class="button compact secondary" name="action" value="leave">{{ $accepted ? 'Leave pickup chat' : 'Decline' }}</button>
        </form>
    </section>
</div>
@endsection
