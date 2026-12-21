@if($planner && config('marketplace.market_reminders') && !$market->hasCancellationNotice)
    @include('marketplace.partials.attendance')
@elseif($planner)
    <form method="post" action="{{ route('marketplace.public.market-life.going', $market->id) }}" class="market-going">
        @csrf
        <input type="hidden" name="going" value="{{ $going ? '0' : '1' }}">
        <button type="submit" aria-pressed="{{ $going ? 'true' : 'false' }}" aria-label="{{ $going ? ($market->hasCancellationNotice ? 'Remove from My Markets' : 'Going') : 'Attend' }} · {{ $market->name }} · {{ $market->dateLabel() }}">{{ $going ? ($market->hasCancellationNotice ? 'Remove' : '✓ Going') : 'Attend' }}</button>
    </form>
@else
    <a class="market-going" href="{{ route('marketplace.public.join.path', ['path'=>'shopper', 'market'=>$market->id]) }}" aria-label="Sign in to attend {{ $market->name }} · {{ $market->dateLabel() }}">Attend</a>
@endif
