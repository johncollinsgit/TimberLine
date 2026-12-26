@if($setupEvent = app(\App\Services\Marketplace\ApplicationHandoff::class)->duringSetup(request(), $identity))
    <input type="hidden" name="application_market" value="{{ $setupEvent->id }}">
    <small>{{ $setupEvent->name }} · {{ $setupEvent->starts_at->timezone($setupEvent->timezone)->format('D, M j') }}</small>
@endif
