<span class="pickup-deadline" data-pickup-clock data-now="{{ now()->getTimestampMs() }}">
    <span>{{ $deadlineLabel ?? 'Start checkout by' }} <time datetime="{{ $until->toIso8601String() }}">{{ $formatted ?? $until->format('D, M j, g:i a T') }}</time></span>
    <span class="pickup-left" role="timer" aria-live="off" hidden>
        <svg viewBox="0 0 20 20" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true">
            <circle cx="10" cy="10" r="8"/><path d="M10 10l3 2"/><path class="pickup-hand" d="M10 10V5"/>
        </svg>
        <span data-remaining></span>
    </span>
</span>
