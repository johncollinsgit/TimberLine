@php
    $published = $market->status === 'published' && ! $market->superseded_by_market_id;
    $cover = $published ? app(\App\Services\Marketplace\MarketCovers::class)->display($market, 'card') : null;
    $art = ! $cover || $cover['scope'] === 'artwork';
    $missing = $attendance->sum('forms');
    $balance = $attendance->sum('balance');
    $actions = [
        ['applications', $applicationsTitle, $market->hasCancellationNotice ? 'History' : ($needsApplicationSetup ? 'Listing only' : ($submitted ? $submitted.' to review' : 'None pending')), $applications],
        ['vendors', 'Vendors', $missing ? $missing.' missing '.Str::plural('form', $missing) : $confirmed->count().' confirmed', route('marketplace.public.organizer.vendors', $market->id)],
        ['map', 'Booth map', $market->hasCancellationNotice ? 'History' : $confirmed->filter(fn ($row) => blank($row['booth']))->count().' to place', $map],
        ['check', $market->hasCancellationNotice ? 'Attendance' : 'Check-in', $confirmed->whereNotNull('arrived')->count().' of '.$confirmed->count().' here', $map.'#check-in'],
        ['fees', 'Booth payments', '$'.number_format($balance / 100, $balance % 100 ? 2 : 0).' due', route('marketplace.public.organizer.payments', $market->id)],
        ['messages', 'Messages', 'Team & vendors', route('marketplace.public.organizer.messages', $market->id)],
    ];
@endphp
<header class="mb-selected-market">
    <div class="mb-market-image">
        <img src="{{ $art ? '/images/marketplace/welcome/makers-meadow.webp' : $cover['src'] }}"
             alt="{{ $art ? '' : $cover['alt'] }}" width="680" height="425" @if($art) class="mb-market-art" @endif>
    </div>
    <div class="mb-market-info">
        <span class="mb-desk-label"><span>{{ $past ? 'Past market' : 'Selected market' }} · </span>{{ $market->hasCancellationNotice ? 'Canceled' : ucfirst($market->status) }}</span>
        <h2>{{ $market->name }}</h2>
        @if($start->isSameDay($end))
            <p class="mb-market-hours">
                <span>{{ $start->format('D, M j, Y') }}</span>
                <span><time datetime="{{ $start->toIso8601String() }}">{{ $start->format($start->minute ? 'g:i a' : 'g a') }}</time>
                    – <time datetime="{{ $end->toIso8601String() }}">{{ $end->format($end->minute ? 'g:i a T' : 'g a T') }}</time></span>
            </p>
        @else
            <p><time datetime="{{ $start->toIso8601String() }}">{{ $start->format('D, M j, Y · g:i a T') }}</time><br>
                to <time datetime="{{ $end->toIso8601String() }}">{{ $end->format('D, M j, Y · g:i a T') }}</time></p>
        @endif
        <p>{{ $market->address }}</p>
        @isset($cover['credit'])
            <small>@include('marketplace.partials.event-credit')</small>
        @endisset
    </div>
    <button type="button" class="button compact secondary" popovertarget="mb-choose-date">
        <svg aria-hidden="true" width="19" height="19" viewBox="0 0 24 24" stroke="currentColor" fill="none" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
            <rect x="3" y="5" width="18" height="16" rx="3"/><path d="M8 3v5m8-5v5M3 11h18M7 16h4"/>
        </svg>
        Change date
    </button>
</header>
@includeWhen($shopperRsvps !== null, 'marketplace.partials.organizer-shopper-rsvps')
<div class="desk-line mb-desk-heading">
    <h2>{{ $past || $market->hasCancellationNotice ? 'Market records' : 'Run this market' }}</h2>
    <button type="button" class="button compact secondary" popovertarget="mb-date-tools">
        @include('marketplace.partials.maker-glyph', ['glyph' => 'more']) More tools
    </button>
</div>
<nav class="mb-date-actions" aria-label="Run this date">
    @foreach($actions as [$icon, $title, $statusLine, $url])
        <a href="{{ $url }}">
            <span class="mb-action-icon">
                <svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" stroke="currentColor" fill="none" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    @switch($icon)
                        @case('applications')<path d="M5 4v18l4-2 3 2 3-2 4 2V3l-4 1-3-2-3 2-4-1ZM9 9h6m-6 5h4"/>@break
                        @case('vendors')<circle cx="9" cy="8" r="3.5"/><path d="M2 21a7 7 0 0 1 14 0M16 5a3 3 0 0 1 0 6m1 4a5 5 0 0 1 5 5"/>@break
                        @case('map')<path d="m2 6 7-3 6 3 7-3v15l-7 3-6-3-7 3V6Zm7-3v15m6-12v15"/>@break
                        @case('check')<path d="m4 12 5 5 11-11"/>@break
                        @case('fees')<rect x="2.5" y="6" width="19" height="15" rx="3"/><path d="M4 6l13-4 1 4m3 5h-5a2.5 2.5 0 1 0 0 5h5"/>@break
                        @case('messages')<path d="M21 11c0 5-4 9-9 9-2 0-3 0-5-1l-5 2 1.6-5.3A9.5 9.5 0 1 1 21 11ZM8 10h8m-8 4h5"/>@break
                    @endswitch
                </svg>
            </span>
            <span><strong>{{ $title }}</strong><small>{{ $statusLine }}</small></span>
        </a>
    @endforeach
</nav>
@if($published && $market->hasCancellationNotice && !$past)
    <div class="mb-next-task">
        <div><strong>Market canceled</strong></div>
        <a class="button compact" href="{{ route('marketplace.public.organizer.story', $market->id) }}">Post update</a>
    </div>
@elseif(!$market->hasCancellationNotice && ($submitted || $published))
    <div class="mb-next-task">
        @if($submitted)
            <div><strong>{{ $submitted }} vendor {{ Str::plural('application', $submitted) }}</strong></div>
            <a class="button compact" href="{{ $applications }}">Review</a>
        @else
            <div><strong>{{ $past ? 'Market recap' : 'Market stories' }}</strong></div>
            <a class="button compact" href="{{ route('marketplace.public.organizer.story', $market->id) }}">{{ $past ? 'Write a recap' : 'New post' }}</a>
        @endif
    </div>
@endif
