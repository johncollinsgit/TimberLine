@extends('marketplace.layout')
@section('title', 'My market notes · '.$maker->name)
@push('head')
    @vite(['resources/css/marketplace-maker-notes.css', 'resources/js/marketplace-maker-notes.js'])
@endpush
@section('content')
<div class="page-shell mn-page mn-mine">
    <a class="mn-back" href="{{ route('marketplace.public.maker.dashboard', ['id'=>$maker->id, 'tab'=>'markets']) }}">@include('marketplace.partials.maker-glyph', ['glyph'=>'next']) My markets</a>
    <h1>My market notes</h1>
    <p>Share a tip as <strong>{{ $maker->name }}</strong>. Only Maker Plus members can read it.</p>
    @forelse($dates as $row)
        @php($event = $row['event'])
        <details class="mn-date" id="date-{{ $event->id }}" @if($dates->count() === 1 || (int)old('market') === $event->id) open @endif>
            <summary>
                <span><strong>{{ $event->name }}</strong>
                    <time>{{ $event->starts_at->copy()->timezone($event->timezone)->format('M j, Y') }}</time></span>
                <span>{{ $row['selected'] ? 'Edit note' : 'Add note' }} @include('marketplace.partials.maker-glyph', ['glyph'=>'down'])</span>
            </summary>
            <form method="post" action="{{ route('marketplace.public.plus.notes.save', [$maker->id, $event->id]) }}">
                @csrf
                <input type="hidden" name="market" value="{{ $event->id }}">
                <input type="hidden" name="edition" value="{{ $row['edition'] }}">
                @foreach($options as $topic => $choices)
                    <fieldset>
                        <legend>{{ $topic }}</legend>
                        @foreach($choices as $value => $text)
                            <label><input type="checkbox" name="tips[]" value="{{ $value }}"
                                @checked(in_array($value, (int)old('market') === $event->id ? (array)old('tips', []) : $row['selected'], true))>
                                <span>{{ $text }}</span>
                            </label>
                        @endforeach
                    </fieldset>
                @endforeach
                <label class="mn-attended"><input type="checkbox" name="attended" value="yes" required> I sold here on this date.</label>
                <div class="mn-top">
                    <button class="mn-button">{{ $row['selected'] ? 'Save changes' : 'Share note' }}</button>
                    @if($row['selected'])
                        <button name="_method" value="DELETE" class="mn-remove" formnovalidate>Remove note</button>
                    @endif
                </div>
            </form>
        </details>
    @empty
        <p>Your confirmed markets appear here after they end.</p>
    @endforelse
</div>
@endsection
