@if($pending)
    <div class="plus-invite">
        <strong>Invitation requested for {{ $shop->name }}</strong>
        <p>Your trial hasn’t started. The market team will review your request.</p>
    </div>
@else
    <form method="post" action="{{ route('marketplace.public.plus.invite', $shop->id) }}" class="plus-invite">
        @csrf
        @if(request()->routeIs('marketplace.public.plus.films'))
            <input type="hidden" name="source" value="films">
        @endif
        <strong>{{ $shop->name }}</strong>
        <p>Maker Plus is by invitation. Request one now. Your free 30 days start only when Market Monday is ready and the team grants your trial. No card or automatic charge.</p>
        <button class="button compact">Request an invite<span class="sr-only"> for {{ $shop->name }}</span></button>
    </form>
@endif
