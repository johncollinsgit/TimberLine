<section class="mb-maker-schedule">
    <div class="mb-maker-line">
        <h2>My markets</h2>
        <a class="mb-maker-btn outline" href="?tab=markets">All events</a>
    </div>
    <div class="mb-maker-dates">
        @foreach(['attending' => 'Attending', 'applied' => 'Applied'] as $group => $label)
            <section>
                <h3>{{ $label }} <span>{{ $home[$group]->count() }}</span></h3>
                @forelse($home[$group] as $event)
                    @if($loop->iteration === 3)
                        <details>
                            <summary>
                                <span>Show all {{ $loop->count }}</span><span>Show fewer</span>
                                @include('marketplace.partials.maker-glyph', ['glyph'=>'down'])
                            </summary>
                    @endif
                    @php
                        $date = $event->starts_at->copy()->timezone($event->timezone);
                        $status = match (true) {
                            $group === 'attending' => filled($event->booth)
                                ? (preg_match('/^booth\b/i', $event->booth) ? $event->booth : 'Booth '.$event->booth)
                                : 'Confirmed',
                            $event->application_status === 'offered' => 'Review offer',
                            $event->application_status === 'revision' => 'Changes requested',
                            $event->application_status === 'waitlisted' => 'Waitlisted',
                            default => 'In review',
                        };
                    @endphp
                    <a href="?tab=markets#market-{{ $event->id }}">
                        <time datetime="{{ $date->toDateString() }}">{{ $date->format('M') }} <b>{{ $date->format('j') }}</b></time>
                        <span>{{ $event->name }}<small>{{ $status }}</small></span>
                        @include('marketplace.partials.maker-glyph', ['glyph'=>'next'])
                    </a>
                    @if($loop->last && $loop->count > 2)
                        </details>
                    @endif
                @empty
                    <p>{{ $group === 'attending' ? 'No confirmed dates yet.' : 'No pending applications.' }}</p>
                @endforelse
            </section>
        @endforeach
    </div>
</section>
