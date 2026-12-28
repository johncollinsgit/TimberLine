@php
    $lead = $organizerHome['lead'] ?? null;
    $rows = $organizerHome['rows'] ?? null;
    $next = $organizerHome['next'] ?? null;
    $glyphs = ['check-in' => 'customers', 'booths' => 'markets', 'forms' => 'pen', 'payments' => 'fees',
        'review' => 'stamp', 'inbox' => 'audience', 'questions' => 'email'];
@endphp
<section class="mb-organizer-home{{ $rows?->count() ? ' has-tasks' : '' }}" data-organizer-home aria-label="Organizer tasks">
    @if($lead)
        <div class="mb-organizer-lead" data-organizer-lead data-market-id="{{ $lead['id'] }}" data-task="{{ $lead['kind'] }}">
            <span class="mb-desk-label">Up next @if($lead['note']) · {{ $lead['note'] }} @endif</span>
            <h2>{{ $lead['title'] }}</h2>
            <p><strong>{{ $lead['name'] }}</strong><br><span class="mb-task-time">{{ $lead['when'] }}</span></p>
            <a class="button compact" data-organizer-action href="{{ $lead['url'] }}" tabindex="0">
                {{ $lead['action'] }} @include('marketplace.partials.maker-glyph', ['glyph' => 'next'])
            </a>
        </div>
        @if($rows->count())
            <nav id="organizer-tasks" class="mb-organizer-list" aria-label="More event tasks">
                <div class="desk-line">
                    <strong>Also coming up</strong>
                    @if($rows->hasPages())
                        <div class="mb-task-pages">
                            @if($rows->previousPageUrl())
                                <a href="{{ $rows->previousPageUrl() }}" rel="prev" aria-label="Previous tasks" tabindex="0">@include('marketplace.partials.maker-glyph', ['glyph' => 'next'])</a>
                            @endif
                            <span>{{ $rows->firstItem() }}–{{ $rows->lastItem() }} of {{ $rows->total() }}</span>
                            @if($rows->nextPageUrl())
                                <a href="{{ $rows->nextPageUrl() }}" rel="next" aria-label="More tasks" tabindex="0">@include('marketplace.partials.maker-glyph', ['glyph' => 'next'])</a>
                            @endif
                        </div>
                    @endif
                </div>
                @foreach($rows as $task)
                    <a class="mb-organizer-row" data-organizer-task data-market-id="{{ $task['id'] }}" data-task="{{ $task['kind'] }}" href="{{ $task['url'] }}" tabindex="0">
                        <span class="mb-task-symbol">@include('marketplace.partials.maker-glyph', ['glyph' => $glyphs[$task['kind']]])</span>
                        <span>
                            <strong>{{ $task['title'] }} @if($task['note'])<em>· {{ $task['note'] }}</em>@endif</strong>
                            <small><span>{{ $task['name'] }}</span> <span class="mb-task-time">{{ $task['when'] }}</span></small>
                        </span>
                        @include('marketplace.partials.maker-glyph', ['glyph' => 'next'])
                    </a>
                @endforeach
            </nav>
        @endif
    @elseif($organizerHome === null)
        <div class="mb-organizer-lead" role="status" data-organizer-error>
            <h2>Tasks couldn’t load</h2>
            <p>Open a market tool below or refresh your list.</p>
            <a class="button compact" href="{{ request()->fullUrl() }}">Try again</a>
        </div>
    @elseif($next)
        <div class="mb-organizer-lead" data-organizer-quiet>
            <span class="mb-desk-label">No open tasks</span>
            <h2>{{ $next['name'] }}</h2>
            <p><span class="mb-task-time">{{ $next['when'] }}</span></p>
            <a class="button compact" href="{{ $dateFilter ? '#market-tools' : route('marketplace.public.organizer.dashboard', ['date' => $next['id']]) }}">View market tools</a>
        </div>
    @elseif(!$dateFilter)
        <div class="mb-organizer-lead" data-organizer-empty>
            <h2>No upcoming dates</h2>
            <p>Start a new date or check on a request.</p>
            @if($selected)
                <a class="button compact" href="{{ route('marketplace.public.organizer.setup', ['action' => 'propose']) }}">Add a date</a>
            @endif
            <a class="mb-date-all" href="{{ route('marketplace.public.organizer.setup', ['view' => 'requests']) }}#requests">View your organizer requests</a>
        </div>
    @endif
</section>
