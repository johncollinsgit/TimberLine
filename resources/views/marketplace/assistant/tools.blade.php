<section class="ap-panel ap-next">
    @if($app->submitted_at)<h2>Files</h2>@endif
    @if($data['url'])
        <a class="ap-primary" href="{{ $data['url'] }}" target="_blank" rel="noopener noreferrer" data-leave>Open {{ parse_url($data['url'],PHP_URL_HOST) }}</a>
    @endif
    @if($prefill)
        <details class="ap-fold">
            <summary>Fill Google Form</summary>
            <p>Open a draft at Google with the saved answers below. Check the form before sending.</p>
            @php(parse_str(parse_url($prefill,PHP_URL_QUERY),$shared))
            @foreach($shared as $entry=>$answer)@if($entry !== 'usp')<p>{{ $answer }}</p>@endif @endforeach
            <form method="post" action="{{ route('marketplace.public.assistant.share',[$maker->id,$app->id]) }}" target="_blank" rel="noopener noreferrer" data-share>
                @csrf <input type="hidden" name="reviewed_version" value="{{ $app->version }}">
                <button class="ap-primary">Share answers with Google</button>
            </form>
        </details>
    @endif
    @if($active && !empty($data['fillable']) && !$data['check'] && empty($data['full']) && empty($data['unverified']))
        <a class="ap-primary" href="{{ $get('copy') }}" data-saved-link>Download filled draft</a>
    @endif
    @foreach(['original'=>'Original PDF','previous'=>'Earlier PDF','receipt'=>'Receipt','document'=>'Supporting document'] as $key=>$label)
        @if(isset($data['files'][$key]))<a class="ap-download" href="{{ $get($key) }}" download>{{ $label }}</a>@endif
    @endforeach
    @if(!empty($data['expires']))
        <p class="ap-warn">{{ $data['expires'] < now(config('marketplace.timezone'))->toDateString() ? 'Expired' : 'Document expires' }} · {{ $data['expires'] }}</p>
    @endif
    @if($editable)<a class="ap-applied" href="#ap-submission">Already applied?</a>@endif
</section>
@if($editable)
    <form method="post" action="{{ $post }}" class="ap-panel" id="ap-submission">
        @csrf <input type="hidden" name="version" value="{{ $app->version }}">
        <h2>Applied with the organizer?</h2>
        <p>This only updates your tracker.</p>
        <button name="action" value="submit">Mark as submitted</button>
    </form>
@endif
@if($editable)
    <details class="ap-panel">
        <summary>Recheck form</summary>
        <form method="post" action="{{ $post }}" enctype="multipart/form-data">
            @csrf <input type="hidden" name="version" value="{{ $app->version }}">
            <label>New blank PDF<input type="file" name="pdf" accept="application/pdf"></label>
            @include('marketplace.assistant.permission')
            <button name="action" value="recheck">Compare questions</button>
        </form>
    </details>
    <details class="ap-panel">
        <summary>Add supporting document</summary>
        <form method="post" action="{{ $post }}" enctype="multipart/form-data">
            @csrf <input type="hidden" name="version" value="{{ $app->version }}">
            <label>PDF or photo · 5 MB max<input type="file" name="attachment" accept=".pdf,image/png,image/jpeg" required></label>
            <label>Expires<input name="expires" type="date"></label>
            <button name="action" value="document">{{ isset($data['files']['document']) ? 'Replace document' : 'Save document' }}</button>
        </form>
    </details>
@endif
<section class="ap-panel">
    <h2>Market dates</h2>
    @forelse($data['dates'] as $id=>$snapshot)
        @php($marketDate=$dates[$id] ?? null)
        <p><strong>{{ $snapshot['label'] }}</strong><br>
            @if($marketDate && $marketDate['official'])Organizer · {{ $marketDate['official'] }}
            @elseif($marketDate)
                {{ $marketDate['cost'] ?? 'Fee unknown' }} · {{ $app->submitted_at ? 'You marked this submitted' : 'Draft' }}
                @if($marketDate['conflict'])<small class="ap-warn">Overlaps {{ $marketDate['conflict'] }}</small>@endif
                @if($marketDate['stamp'] !== $snapshot['stamp'] || $marketDate['cost'] !== $snapshot['cost'] || (!$app->submitted_at && ($marketDate['dates']['closes']['at'] ?? null)?->toDateString() !== $snapshot['deadline']))
                    <span class="ap-warn">Listing changed. Check the organizer’s link, cost and dates before reconnecting.</span>
                    <a class="ap-download" href="{{ $marketDate['url'] }}" target="_blank" rel="noreferrer noopener">Latest listing</a>
                @endif
            @else
                Date saved · Current status unavailable
            @endif
        </p>
    @empty
        <p>{{ $data['event_date'] ?? 'No linked dates' }}</p>
    @endforelse
    @if($editable && ($dates || $data['dates']))
        <form method="post" action="{{ $post }}">
            @csrf <input type="hidden" name="version" value="{{ $app->version }}">
            @include('marketplace.assistant.dates',['chosen'=>array_keys($data['dates'])])
            <button name="action" value="dates">Save linked dates</button>
        </form>
    @endif
</section>
<details class="ap-panel">
    <summary>Dates, fees &amp; notes</summary>
    <form method="post" action="{{ $post }}">
        @csrf <input type="hidden" name="version" value="{{ $app->version }}">
        @foreach(['name'=>'Market name','organizer'=>'Organizer','season'=>'Season','deadline'=>'Apply by','decision'=>'Decision date','event_date'=>'Market date','entry_fee'=>'Application fee ($)','booth_fee'=>'Booth fee ($)','extras'=>'Extras ($)'] as $key=>$caption)
            <label>{{ $caption }}<input name="{{ $key }}" value="{{ $data[$key] ?? '' }}" @required($key==='name') @readonly(!$active)
                @if(in_array($key,['deadline','decision','event_date'])) type="date" @elseif(in_array($key,['entry_fee','booth_fee','extras'])) type="number" min="0" step=".01" placeholder="Unknown" @endif></label>
        @endforeach
        <label>Private notes<textarea rows="4" name="notes" maxlength="2500" @readonly(!$active)>{{ $data['notes'] ?? '' }}</textarea></label>
        @if($active)<button name="action" value="details">Save details</button>@endif
    </form>
</details>
@if(!empty($data['checked']))<small>Last check · {{ \Carbon\Carbon::parse($data['checked'])->timezone(config('marketplace.timezone'))->format('M j, Y · g:i a T') }}</small>@endif
