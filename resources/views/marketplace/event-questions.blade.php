@extends('marketplace.layout')
@section('title', 'Market Q&A · '.$market->name)
@push('head')<link rel="stylesheet" href="/images/marketplace/basket/date-board.css">@endpush
@section('content')
@php
    $base = [$market->id, $audience];
    $action = route('marketplace.public.market.questions.post', $base);
    $faq = $policy[$vendors ? 'vendor_faq' : 'faq'] ?? null;
@endphp
<div class="date-board">
    <header class="date-heading">
        <h1>{{ $market->name }}</h1>
        <p>{{ $market->dateLabel() }}</p>
        <a class="button secondary compact" href="{{ route('marketplace.public.markets.show', $market->slug) }}">View market</a>
    </header>
    @if($canReadPrivate)
        <nav class="date-board-tabs" aria-label="Question audience">
            @foreach(['public' => 'Public Q&A', 'vendors' => 'Vendor Q&A'] as $key => $label)
                <a class="button {{ $key === $audience ? '' : 'secondary' }}" @if($key === $audience) aria-current="page" @endif
                   href="{{ route('marketplace.public.market.questions', [$market->id, $key]) }}">{{ $label }}</a>
            @endforeach
        </nav>
    @endif
    @if($notice && $open)<p class="notice"><strong>{{ $vendors ? 'Vendor update' : 'Weather update' }}</strong> · {{ $notice->payload['body'] }}</p>@endif
    @if($vendors && filled($policy['setup']))<p class="preserve-lines"><strong>Setup</strong> {{ $policy['setup'] }}</p>@endif
    @if($faq)
        <section class="date-card">
            <h2>{{ $vendors ? 'Vendor FAQ' : 'Market FAQ' }}</h2>
            <p class="preserve-lines">{{ $faq }}</p>
        </section>
    @endif
    <section class="date-card">
        <h2>{{ $vendors ? 'Private vendor questions' : 'Public questions' }}</h2>
        @if($open && $identity)
            <form method="post" action="{{ $action }}" class="date-compose">
                @csrf
                <input type="hidden" name="nonce" value="{{ \Illuminate\Support\Str::uuid() }}">
                <input type="hidden" name="action" value="ask">
                <label>{{ $vendors ? 'Confirmed vendors and organizers only' : 'Visible to everyone' }}
                    <textarea name="body" placeholder="Ask about this date…" required maxlength="800" rows="1">{{ old('action') === 'ask' ? old('body') : '' }}</textarea>
                </label>
                <button class="button compact">{{ $vendors ? 'Ask vendors' : 'Ask publicly' }}</button>
            </form>
        @elseif($open)
            <a class="button compact" href="{{ route('marketplace.public.account', ['role' => 'customer', 'return_to' => 'questions-public-'.$market->id]) }}">Sign in to ask or reply</a>
        @else
            <p>This discussion is closed.</p>
        @endif
    </section>
    @if($questions->count() || $q || $unanswered)
    <form method="get" class="date-search">
        <input type="search" name="q" aria-label="Search this discussion" placeholder="Search questions" value="{{ $q }}" maxlength="100">
        <button class="button secondary compact">Search</button>
        @if($unanswered)<input type="hidden" name="unanswered" value="1">@endif
        <a class="button compact secondary" href="{{ route('marketplace.public.market.questions', $base + ['unanswered' => (int) !$unanswered, 'q' => $q]) }}">{{ $unanswered ? 'All questions' : 'Unanswered' }}</a>
    </form>
    @endif
    @forelse($questions as $question)
        <article class="date-card" id="question-{{ $question->id }}">
            @foreach(collect([$question])->merge($groups->get($question->id, collect())->reverse()) as $entry)
                @php($post = $entry->payload)
                <div @class(['date-reply' => $post['reply']])>
                    <div class="date-byline">
                        <strong>{{ $post['team'] ? 'Official organizer' : ($post['author'] === $identity?->id ? 'You' : $post['name']) }}</strong>
                        <time datetime="{{ $entry->created_at->toIso8601String() }}">{{ $entry->created_at->timezone($market->timezone)->format('M j · g:i a') }}</time>
                    </div>
                    <p class="preserve-lines">{{ $post['body'] }}</p>
                    @if($identity && $post['author'] !== $identity->id)
                        <form method="post" action="{{ $action }}">
                            @csrf
                            <input type="hidden" name="entry" value="{{ $entry->id }}">
                            <button class="date-flag" name="action" value="report">Report</button>
                        </form>
                    @elseif($canSave && $post['team'] && $post['reply'])
                        @if($entry->result['saved'] ?? false)
                            <small>Saved to series FAQ</small>
                        @else
                            <form method="post" action="{{ $action }}">
                                @csrf
                                <input type="hidden" name="entry" value="{{ $entry->id }}">
                                <button class="button secondary compact" name="action" value="faq">Save to {{ $vendors ? 'vendor' : 'public' }} series FAQ</button>
                            </form>
                        @endif
                    @endif
                </div>
            @endforeach
            @if($identity && $open)
                <form method="post" action="{{ $action }}" class="date-reply-form">
                    @csrf
                    <input type="hidden" name="entry" value="{{ $question->id }}">
                    <input type="hidden" name="nonce" value="{{ \Illuminate\Support\Str::uuid() }}">
                    <input type="hidden" name="action" value="reply">
                    <textarea rows="1" name="body" required maxlength="800" aria-label="Reply to question"
                        placeholder="{{ $vendors ? 'Vendor reply…' : 'Public reply…' }}">{{ (int) old('entry') === $question->id ? old('body') : '' }}</textarea>
                    <button class="button secondary compact">Reply</button>
                </form>
            @endif
        </article>
    @empty
        <p>{{ $unanswered || $q !== '' ? 'No matching questions.' : 'No questions yet.' }}</p>
    @endforelse
    <nav class="date-board-tabs" aria-label="Other questions">
        @if($questions->previousPageUrl())<a class="button secondary" href="{{ $questions->previousPageUrl() }}">Newer</a>@endif
        @if($questions->nextPageUrl())<a class="button secondary" href="{{ $questions->nextPageUrl() }}">Older</a>@endif
    </nav>
</div>
@endsection
