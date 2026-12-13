@extends('marketplace.management-layout', [
    'consoleRole' => 'maker', 'consoleContext' => $maker->name, 'consoleBase' => '/maker/'.$maker->id,
    'consoleTab' => 'home', 'consoleTitle' => 'New post',
])
@section('title', 'Post an update · '.$maker->name)
@push('head')
<style>
.mm-main .maker-note { width:min(100%,620px); margin:0 auto; color:#183e31; overflow-wrap:anywhere }
.maker-note .note-row { display:flex; gap:12px; align-items:center }
.maker-note .note-row a + a { margin-left:auto }
.maker-note .note-row a { display:inline-flex; align-items:center; min-height:44px; font-size:15px; font-weight:600; text-decoration:underline; text-underline-offset:3px }
.maker-note h1 { margin:12px 0 20px; font:normal clamp(29px,5vw,38px)/1.14 Georgia,serif; letter-spacing:-.8px }
.maker-note form { padding:clamp(16px,4vw,26px); border:1px solid #d9dfd4; border-radius:20px; background:white; gap:16px }
.maker-note .craft-avatar { display:grid; place-items:center; width:44px; height:44px; flex:none; border-radius:50%; background:#ffe6b0; color:#183e31 }
.maker-note small { display:block; color:#556757; font-weight:400; font-size:14px }
.maker-note strong { font-size:17px }
.maker-note label, .maker-note summary { font-size:15px; font-weight:600 }
.maker-note .note-market { overflow:clip; padding:7px; margin:-7px }
.maker-note :is(input,textarea,select) { width:100%; font-size:16px; min-height:46px; border-radius:10px; line-height:1.45; background:#fffefa }
.maker-note textarea { font-size:18px; padding:14px }
.maker-note details { padding:0; border-block:1px solid #e4e6da }
.maker-note summary { padding:14px 0; color:#194a35 }
.maker-note details label, .maker-note details img { margin-bottom:14px }
.maker-note details .text-button { min-height:44px; font-size:15px }
.maker-note details img { max-height:240px; border-radius:12px; object-fit:contain }
.maker-note input[type=file] { padding:6px; font-size:14px }
.maker-note input::file-selector-button { padding:10px; border:0; border-radius:7px; background:#e8efdf; color:#193d2e; font-weight:600 }
.maker-note .note-target { background:#fdf4dc; padding:10px 12px; border-radius:12px }
.maker-note .note-target a { display:block; min-width:0; font-weight:600 }
.maker-note .note-target a:hover { text-decoration:underline }
.maker-note .button { min-height:48px; font-size:16px; border-radius:12px; background:#183e31 }
.maker-note .button:hover { background:#235b43 }
.maker-note p { font-size:14px; margin:0; text-align:center; line-height:1.4 }
</style>
@endpush
@section('content')
@php
    $draft = $neighbor ? 'Thank you, '.$neighbor->name.'!' : ($market ? 'Come say hello!' : '');
    $selectedMarket = (int) old('market', $market);
    $body = old('body', $draft);
@endphp
<section class="maker-note">
    <div class="note-row">
        <a href="{{ route('marketplace.public.maker.dashboard', $maker->id) }}">← Home</a>
        @if($studio)<a href="{{ route('marketplace.public.maker.videos.new', $maker->id) }}">Create a Short</a>@endif
    </div>
    <h1>{{ $neighbor ? 'Thank a neighbor' : 'Post an update' }}</h1>
    <form class="stack" method="post" action="{{ route('marketplace.public.maker.update.store', $maker->id) }}" enctype="multipart/form-data">
        @csrf
        <input type="hidden" name="request_key" value="{{ (string) Str::uuid() }}">
        <div class="note-row">
            @include('marketplace.partials.craft-avatar', ['maker' => $maker])
            <div><small>Posting as</small><strong>{{ $maker->name }}</strong></div>
        </div>
        <label>
            <span class="sr-only">Your update</span>
            <textarea name="body" rows="4" maxlength="3000" placeholder="{{ $neighbor ? 'What did they do that made your day?' : 'What’s new in your shop?' }}">{{ is_string($body) ? $body : '' }}</textarea>
        </label>
        @if($neighbor)
            <input type="hidden" name="neighbor" value="{{ $neighbor->id }}">
            <div class="note-row note-target">
                @include('marketplace.partials.craft-avatar', ['maker' => $neighbor])
                <div><small>Links to</small><a href="{{ route('marketplace.public.maker', $neighbor->slug) }}">{{ $neighbor->name }}</a></div>
            </div>
        @elseif($events->isNotEmpty())
            <label class="note-market">Link a market
                <select name="market">
                    <option value="">No market</option>
                    @foreach($events as $eventId => $event)
                        <option value="{{ $eventId }}" data-label="{{ $event['label'] }}" @selected($eventId === $selectedMarket)>{{ $event['option'] }}</option>
                    @endforeach
                </select>
                <small aria-live="polite" data-market-label>{{ $events->get($selectedMarket)['label'] ?? '' }}</small>
            </label>
        @endif
        <details @if($errors->hasAny(['photo', 'alt']) || old('alt')) open @endif>
            <summary>Add a photo</summary>
            <label>JPEG, PNG or WebP up to 4 MB
                <input type="file" name="photo" accept="image/jpeg,image/png,image/webp">
            </label>
            <img data-photo-preview hidden alt="Selected photo">
            <label>Describe your photo
                <input name="alt" maxlength="200" value="{{ is_string(old('alt')) ? old('alt') : '' }}" placeholder="What can you see in this picture?">
            </label>
            <button type="button" class="text-button" data-remove-photo hidden>Remove photo</button>
        </details>
        <button class="button" type="submit">Submit for review</button>
        <p>Your update will be public once approved.</p>
    </form>
</section>
@endsection
@push('scripts')
<script>
(() => {
    const form = document.querySelector('.maker-note form');
    const market = form.elements.market;
    market?.addEventListener('change', () => {
        form.querySelector('[data-market-label]').textContent = market.selectedOptions[0]?.dataset.label ?? '';
    });
    const photo = form.elements.photo;
    const preview = form.querySelector('[data-photo-preview]');
    const remove = form.querySelector('[data-remove-photo]');
    function refreshPhoto() {
        const file = photo.files[0];
        if (preview.src) URL.revokeObjectURL(preview.src);
        preview.removeAttribute('src');
        preview.hidden = remove.hidden = !file;
        form.elements.alt.required = Boolean(file);
        if (file) preview.src = URL.createObjectURL(file);
    }
    photo.addEventListener('change', refreshPhoto);
    remove.addEventListener('click', () => {
        photo.value = form.elements.alt.value = '';
        refreshPhoto();
        photo.focus();
    });
    refreshPhoto();
})();
</script>
@endpush
