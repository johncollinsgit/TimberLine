@extends('marketplace.layout')
@section('title', 'Weather update · '.$market->name)
@push('head')<link rel="stylesheet" href="/images/marketplace/basket/date-board.css">@endpush
@section('content')
<div class="date-board">
    <header class="date-heading">
        <h1>Weather update</h1>
        <a class="button compact secondary" href="{{ route('marketplace.public.organizer.dashboard', ['date' => $market->id]) }}">Organizer desk</a>
        <p><strong>{{ $market->name }}</strong><br>{{ $market->dateLabel() }}</p>
    </header>
    @if($policy)<p class="preserve-lines"><strong>Weather policy</strong> {{ $policy }}</p>@endif
    @if($preview)
        <section class="date-card">
            <h2>{{ $preview['vendors'] ? 'Vendors only' : 'Everyone affected' }}</h2>
            <p>{{ $preview['body'] }}</p>
            <dl class="date-reach">
                @foreach(['people' => 'In app', 'email' => 'Email', 'text' => 'Text'] as $key => $label)
                    <div><dt>{{ $label }}</dt><dd>{{ $preview[$key] }}</dd></div>
                @endforeach
            </dl>
            <small>{{ $preview['vendors'] ? 'Only confirmed vendors get an alert. Details stay in Vendor Q&A.' : 'Public on this date’s page. Alerts go to staff, vendors, attendees and pickup buyers.' }}</small>
            <form method="post">
                @csrf
                <input type="hidden" name="audience" value="{{ $preview['vendors'] ? 'vendors' : 'everyone' }}">
                <input type="hidden" name="body" value="{{ $preview['body'] }}">
                <input type="hidden" name="proof" value="{{ $preview['proof'] }}">
                <button class="button" name="action" value="send">Post and send update</button>
            </form>
        </section>
    @endif
    <form class="date-card" method="post">
        @csrf
        <h2>{{ $preview ? 'Edit update' : 'Who needs to know?' }}</h2>
        <label>Audience
            <select name="audience">
                <option value="everyone">Everyone affected</option>
                <option value="vendors" @selected(($preview['vendors'] ?? old('audience') === 'vendors'))>Vendors only</option>
            </select>
        </label>
        <label>Message
            <textarea required name="body" rows="3" maxlength="180" placeholder="Rain delay. We open at 10 a.m.">{{ $preview['body'] ?? old('body') }}</textarea>
        </label>
        <small>This posts a notice. The schedule and pickup orders stay unchanged.</small>
        <button class="button {{ $preview ? 'secondary' : '' }}" name="action" value="preview">Preview recipients</button>
    </form>
</div>
@endsection
