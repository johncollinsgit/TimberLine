@extends('marketplace.management-layout', ['consoleRole' => 'operator', 'consoleTab' => 'support', 'consoleBase' => route('marketplace.operator.index'), 'consoleContext' => 'Markets & Makers', 'consoleTitle' => 'Support inbox'])
@section('title', 'Support message')
@section('content')
<a class="text-link" href="{{ route('marketplace.operator.support') }}">Support inbox</a>
<h1>{{ match ($message->kind) { 'web' => 'Support request MM-'. $message->id, 'voicemail' => 'Voicemail', default => 'Text message' } }}</h1>
<article class="panel">
    <h2>From {{ $message->sender }}</h2>
    <p><time datetime="{{ $message->created_at->toIso8601String() }}">{{ $message->created_at->timezone(config('marketplace.timezone'))->format('l, F j, Y · g:i a T') }}</time></p>
    @if($message->body !== '')<p class="preserve-lines">{{ $message->body }}</p>@endif
    @foreach($message->media as $sid)
        @if($message->kind === 'voicemail')
            <audio controls preload="none" aria-label="Play voicemail" src="{{ route('marketplace.operator.support.media', [$message->id, $sid]) }}"></audio>
            <a class="text-link" href="{{ route('marketplace.operator.support.media', [$message->id, $sid]) }}">Open recording</a>
        @else
            <p><a class="text-link" href="{{ route('marketplace.operator.support.media', [$message->id, $sid]) }}">Open attachment {{ $loop->iteration }}</a></p>
        @endif
    @endforeach
    @if($alert)
        @include('marketplace.partials.support-receipt')
        @if($alert->status === 'accepted')
            <form method="post" action="{{ route('marketplace.operator.support.receipt', $message->id) }}">
                @csrf
                <button class="button secondary compact">Check delivery receipt</button>
            </form>
        @endif
    @endif
    @if($message->read_at)
        <p class="fine-print">Marked as read {{ $message->read_at->timezone(config('marketplace.timezone'))->format('M j, Y · g:i a T') }}</p>
    @else
        <form method="post" action="{{ route('marketplace.operator.support.read', $message->id) }}">@csrf<button class="button compact">Mark as read</button></form>
    @endif
</article>
@endsection
