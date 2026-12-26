@php($terms = \App\Services\Marketplace\PilotPolicy::current())
<form method="post" action="{{ route('marketplace.public.plus.start', $shop->id) }}" class="mplus-start">
    @csrf
    <input type="hidden" name="days" value="{{ $terms['trial_days'] }}">
    <input type="hidden" name="price" value="{{ $terms['plus_cents'] }}">
    <button type="submit" class="button mp-request">Start {{ $terms['trial_days'] }} days free<span class="sr-only"> for {{ $shop->name }}</span></button>
</form>
