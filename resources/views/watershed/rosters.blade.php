<section id="class-rosters" aria-labelledby="roster-heading">
    <h2 id="roster-heading">Student rosters</h2>
    <nav class="roster-views" aria-label="Group students">
        @foreach(['class' => 'By class', 'age' => 'By age', 'track' => 'By track'] as $key => $label)
            <a href="{{ route('watershed.workspace', ['tenant' => $tenant->slug, 'roster' => $key]) }}#class-rosters" @if($rosterView === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
    <p class="quiet roster-note">Accepted and registered students{{ $rosterView === 'age' ? ' · Age on September 1, '.$term->school_year : '' }}</p>
    <div class="roster-grid">
        @forelse($rosters as $card)
            <details class="roster-card">
                <summary>
                    <img src="{{ asset('images/watershed/'.$card['photo'].'.webp') }}" alt="" loading="lazy" width="76" height="76">
                    <span><strong>{{ $card['title'] }}</strong>@if($card['caption'])<small>{{ $card['caption'] }}</small>@endif<small>{{ count($card['students']) }} {{ Str::plural('student', count($card['students'])) }}</small></span>
                    <span class="roster-caret" aria-hidden="true">⌄</span>
                </summary>
                <ul>
                    @forelse($card['students'] as $student)
                        <li><b>{{ $student['name'] }}</b><small>{{ $student['track'] }} · {{ $student['status'] }}</small></li>
                    @empty
                        <li>No students yet.</li>
                    @endforelse
                </ul>
            </details>
        @empty
            <p>No students yet.</p>
        @endforelse
    </div>
</section>
