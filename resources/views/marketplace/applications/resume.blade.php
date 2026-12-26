@if($resumeEvent = app(\App\Services\Marketplace\ApplicationHandoff::class)->resume(request(), $maker))
    <div class="inline-actions">
        <strong>{{ $resumeEvent['label'] }}</strong>
        <a class="button compact" href="{{ $resumeEvent['url'] }}">Continue application</a>
    </div>
@endif
