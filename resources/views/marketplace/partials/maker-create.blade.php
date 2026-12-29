@php
    $canUpload = \App\Models\Marketplace\MakerVideo::invited($maker->id);
    $newStory = route('marketplace.public.maker.update', $maker->id);
    $studio = route('marketplace.public.maker.videos', $maker->id);
@endphp
<a class="mb-maker-btn" href="{{ $newStory }}" data-open-create>
    @include('marketplace.partials.maker-glyph', ['glyph'=>'plus']) Create
</a>
<dialog class="mm-maker-create" id="mm-maker-create" aria-labelledby="mm-create-title">
    <header>
        <h2 id="mm-create-title">Create for {{ $maker->name }}</h2>
        <form method="dialog"><button type="submit" aria-label="Close" autofocus>
            <svg aria-hidden="true" viewBox="0 0 24 24" width="21" height="21" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18"/></svg>
        </button></form>
    </header>
    <a href="{{ $newStory }}">@include('marketplace.partials.maker-glyph', ['glyph'=>'pen'])
        <span>New post<small>Share a photo or shop update</small></span>
    </a>
    @if($canUpload)
        <a href="{{ route('marketplace.public.maker.videos.new', [$maker->id, 'format'=>'short']) }}">@include('marketplace.partials.maker-glyph', ['glyph'=>'clip'])
            <span>Upload clip<small>Short, vertical video</small></span>
        </a>
        <a href="{{ route('marketplace.public.maker.videos.new', [$maker->id, 'format'=>'long']) }}">@include('marketplace.partials.maker-glyph', ['glyph'=>'video'])
            <span>Upload video<small>Longer stories and demonstrations</small></span>
        </a>
        <a class="mm-manage-media" href="{{ $studio }}">Manage videos</a>
    @else
        <a href="{{ $studio }}">@include('marketplace.partials.maker-glyph', ['glyph'=>'video'])
            <span>Clips &amp; videos<small>{{ !empty($maker->private_details['video_access_requested']) ? 'Access request pending' : 'Request video access' }}</small></span>
        </a>
    @endif
</dialog>
