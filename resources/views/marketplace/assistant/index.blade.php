@extends('marketplace.layout')
@section('title', 'My applications · '.$maker->name)
@push('head')
    @vite(['resources/css/marketplace-applications-desk.css','resources/js/marketplace-applications-desk.js'])
@endpush
@section('content')
<section class="ap-desk" data-application-desk>
    <div class="ap-nav"><a href="{{ route('marketplace.public.maker.dashboard',['id'=>$maker->id,'tab'=>'markets']) }}"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 5-7 7 7 7"/></svg>Markets</a><strong>{{ $maker->name }}</strong></div>
    <header class="ap-banner">
        <h1>{{ ($guide ?? null) ? 'Application wizard' : 'My applications' }}</h1>
        <span>Private to you · {{ $maker->name }}</span>
    </header>
    @if($active)
        @if($guide ?? null)
            <a class="ap-row" href="{{ route('marketplace.public.plus.directory', $maker->id) }}">← Event directory <span class="ap-tag">Beta</span></a>
        @endif
        <details class="ap-panel ap-start" @if($selected || ($guide ?? null) || $drafts->isEmpty() || $errors->any()) open @endif>
            <summary>{{ ($guide ?? null) ? 'Review event details' : 'Add application' }}</summary>
            <form method="post" action="{{ route('marketplace.public.assistant.store',$maker->id) }}" enctype="multipart/form-data">
                @csrf
                <label>Market name<input name="name" required maxlength="150" value="{{ $selected['market']->name ?? $guide['name'] ?? '' }}" placeholder="Spring market"></label>
                <label>Application link<input name="url" type="url" inputmode="url" maxlength="1800" value="{{ $selected['url'] ?? $guide['url'] ?? '' }}" placeholder="https://"></label>
                <label class="ap-file">Or choose a blank PDF<input name="pdf" type="file" accept=".pdf,application/pdf"></label>
                <div class="ap-pair">
                    <label>Organizer<input name="organizer" maxlength="100"></label>
                    <label>Season<input name="season" placeholder="Spring {{ now()->year + 1 }}" maxlength="80"></label>
                    <label>Event date<input type="date" name="event_date" value="{{ $guide['day'] ?? (isset($selected) ? $selected['market']->starts_at->timezone($selected['market']->timezone)->toDateString() : '') }}"></label>
                    <label>Apply by<input type="date" name="deadline" value="{{ ($selected['dates']['closes']['at'] ?? null)?->toDateString() ?? $guide['deadline'] ?? '' }}"></label>
                </div>
                @include('marketplace.assistant.dates',['chosen'=>isset($selected) ? [$selected['market']->id] : []])
                @include('marketplace.assistant.permission')
                @if($guide ?? null)<small>Creates a private draft. You review it and submit it to the organizer.</small>@endif
                <button class="ap-primary">Prepare application</button>
            </form>
        </details>
    @else
        <div class="ap-panel"><p>Your saved work stays here. Maker Plus is required to prepare or update applications.</p>
            <a class="ap-primary" href="{{ route('marketplace.public.plus.workspace',$maker->id) }}">View Maker Plus</a>
        </div>
    @endif
    @foreach($drafts as $draft)
        @php($details = $draft->details)
        <a class="ap-panel ap-row" href="{{ route('marketplace.public.assistant.show',[$maker->id,$draft->id]) }}">
            <span><strong>{{ $details['name'] }}</strong>
                <small>{{ implode(' · ',array_filter([$details['season'] ?? '', $details['organizer'] ?? '', !empty($details['deadline']) ? 'Apply by '.\Carbon\Carbon::parse($details['deadline'])->format('M j, Y') : null])) }}</small>
            </span>
            <span class="ap-tag">{{ $draft->submitted_at ? 'Marked submitted' : (count($details['check']) ? 'Review changes' : 'Draft') }}</span>
        </a>
    @endforeach
    {{ $drafts->links() }}
    <div class="ap-actions">
        <a href="{{ route('marketplace.public.applications.details',$maker->id) }}">Saved answers</a>
        @if($active)<a href="{{ route('marketplace.public.plus.workspace',['id'=>$maker->id,'tool'=>'tracker']) }}">Market tracker</a>@endif
    </div>
</section>
@endsection
