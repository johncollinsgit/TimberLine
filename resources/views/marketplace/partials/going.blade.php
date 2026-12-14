@if($planner)
    <form method="post" action="{{ route('marketplace.public.market-life.going', $market->id) }}" class="market-going">
        @csrf
        <input type="hidden" name="going" value="{{ $going ? '0' : '1' }}">
        <button type="submit" aria-pressed="{{ $going ? 'true' : 'false' }}" aria-label="Going to {{ $market->name }}">{{ $going ? '✓ Going' : 'Going' }}</button>
    </form>
@else
    <a class="market-going" href="{{ route('marketplace.public.join.path', ['path'=>'shopper', 'market'=>$market->id]) }}" aria-label="Sign in to mark Going to {{ $market->name }}">Going</a>
@endif
