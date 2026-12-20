@extends('marketplace.management-layout', ['consoleRole'=>'maker', 'consoleContext'=>$maker->name, 'consoleBase'=>'/maker/'.$maker->id, 'consoleTab'=>'markets', 'consoleTitle'=>'Application details'])
@section('title', 'Application details · '.$maker->name)
@push('head')
<style>
    .mh-main .application-details { max-width: 42rem; margin-inline: auto; }
    .application-details header { padding: 14px 16px; border-radius: 14px; background: linear-gradient(90deg,#fbf5e8 0%,#fbf5e8ed 45%,#fbf5e866), url('/images/marketplace/welcome/blue-ridge.webp') center / cover; }
    .mh-main .application-details h1 { margin: 4px 0 0; font-size: clamp(1.6rem,4vw,2rem); line-height: 1.1; }
    .application-details :is(form,details[open] > div) { display:grid; gap: 14px; }
    .application-details form { margin-block: 16px; }
    .application-details :is(label,input,textarea) { margin: 0; min-width: 0; width: 100%; }
    .application-details :is(input,textarea) { display: block; font-size: 16px; margin-top: 4px; min-height: 46px; }
    .application-details summary { cursor: pointer; min-height: 44px; font-weight: 600; display: flex; align-items: center; justify-content: space-between; }
    .application-details summary::-webkit-details-marker { display: none; }
    .application-details summary::after { content: '+'; font-size: 1.5rem; }
    .application-details details[open] summary::after { content: '−'; }
</style>
@endpush
@section('content')
@php
    $retry = old('revision') === $defaults['revision'];
    $value = static function ($field) use ($defaults, $retry) {
        $answer = $retry ? old($field) : data_get($defaults, $field);
        return is_string($answer) ? $answer : '';
    };
@endphp
<section class="application-details">
    <header>
        <a class="text-link" href="{{ route('marketplace.public.maker.dashboard', ['id' => $maker->id, 'tab' => 'markets']) }}">Find an event</a>
        <h1>Application details</h1>
    </header>
    <p>Save once. Review and edit for each show.</p>
    <form method="post" action="{{ route('marketplace.public.applications.details.save', $maker->id) }}">
        @csrf
        <input type="hidden" name="revision" value="{{ $defaults['revision'] }}">
        <label>Category<input name="category" maxlength="120" value="{{ $value('category') }}" placeholder="Ceramics, prints, candles…"></label>
        <label>What do you make, and how?<textarea rows="3" maxlength="2500" name="statement" placeholder="Use my shop profile">{{ $value('statement') }}</textarea></label>
        <label>Portfolio link<input type="url" name="portfolio" maxlength="1000" placeholder="https://" value="{{ $value('portfolio') }}"></label>
        <details @if($errors->hasAny(['answers', 'answers.*'])) open @endif>
            <summary>Common show questions</summary>
            <div>
                @foreach(\App\Services\Marketplace\MarketQuestions::reusable() as $code => $field)
                    <label>{{ $field['label'] }}
                        @if($field['type'] === 'text')
                            <input name="answers[{{ $code }}]" maxlength="1500" value="{{ $value('answers.'.$code) }}">
                        @else
                            <textarea rows="3" maxlength="1500" name="answers[{{ $code }}]">{{ $value('answers.'.$code) }}</textarea>
                        @endif
                    </label>
                @endforeach
            </div>
        </details>
        <button class="button">Save application details</button>
    </form>
</section>
@endsection
