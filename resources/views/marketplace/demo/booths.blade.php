<section class="mm-profile-panel" data-board="{{ $side }}" id="booths-{{ $side }}">
    <div class="try-row"><h2>Booth map</h2><span class="try-badge" data-occupied>6 of 8 filled</span></div>
    <small>{{ $side === 'visitor' ? 'Pick a booth to see what’s on the table.' : 'Select a maker to move them to an open booth.' }}</small>
    <div class="fh-plan">
        @foreach(['A1','A2','A3','A4','B10','B11','B12','B13'] as $key)
            @if($key === 'B10')<div class="fh-path">Entry → &nbsp; Sycamore walk &nbsp; → Music lawn</div>@endif
            @php($tenant = collect($vendors)->firstWhere('booth', $key))
            <button type="button" data-booth="{{ $key }}" aria-pressed="{{ $key === 'B12' ? 'true' : 'false' }}">
                <strong>{{ $key }}</strong><span>{{ $tenant['craft'] ?? 'Open' }}</span>
            </button>
        @endforeach
    </div>
    <div class="try-row try-divider" aria-live="polite">
        <div class="try-spread">
            <strong data-selected-maker>Rill &amp; Fern Soap Co. · B12</strong>
            <small data-selected-goods>Handmade soap</small>
        </div>
        @if($side === 'visitor')
            <a class="try-btn" data-soap-link href="{{ route('marketplace.public.demo.soap') }}">See soap shop</a>
            <button class="try-alt" data-save-booth aria-pressed="false">Save stop</button>
        @else
            <label>Move to<select data-move-choice></select></label>
            <button class="try-alt" data-move>Move booth</button>
        @endif
    </div>
    @if($side === 'visitor')<p data-itinerary class="try-note" hidden></p>@endif
</section>
