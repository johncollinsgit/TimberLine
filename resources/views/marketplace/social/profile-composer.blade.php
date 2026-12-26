@push('head')
    <link rel="stylesheet" href="/images/marketplace/basket/profile-post.css">
    <script src="/images/marketplace/basket/profile-post.js?v=2" defer></script>
@endpush
@php($retry = $errors->any() && (string) old('profile_owner') === (string) $target)
<div class="sp-write" data-profile-post @if($retry || request()->boolean('compose')) data-open @endif>
    @include('marketplace.social.shopper-avatar')
    <a href="#write-post" class="sp-prompt" data-start-post aria-haspopup="dialog">What’s on your mind?</a>
    <a href="#write-post" class="sp-add" data-start-post data-start-photo aria-label="Add a photo" aria-haspopup="dialog">
        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="4"/><circle cx="9" cy="9" r="2"/><path d="m3 18 5-5 3 3 5-6 5 6"/></svg>
    </a>
    <dialog aria-labelledby="write-heading"></dialog>
    <form id="write-post" method="post" action="{{ route('marketplace.public.community.store') }}" enctype="multipart/form-data">
        @csrf
        <input type="hidden" name="request_key" value="{{ $retry ? old('request_key') ?: Str::uuid() : Str::uuid() }}">
        <input type="hidden" name="profile_owner" value="{{ $target }}">
        <input type="hidden" name="actor" value="customer">
        <input type="hidden" name="public_name" value="{{ $name }}">
        <header>
            <h2 id="write-heading" tabindex="-1" autofocus>Create post</h2>
            <button type="button" data-close aria-label="Close and keep draft" hidden>
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M6 18 18 6"/></svg>
            </button>
        </header>
        <div class="sp-write-body">
            <div class="sp-author">
                @include('marketplace.social.shopper-avatar')
                <div><strong>{{ $name }}</strong><small>Public after review · Profile &amp; Community</small></div>
            </div>
            @if($retry)<p role="alert">{{ $errors->first() }}</p>@endif
            <textarea aria-label="Your post" name="body" rows="4" maxlength="3000" placeholder="What’s on your mind?">{{ $retry ? old('body') : '' }}</textarea>
            <div class="sp-attachment">
                <label class="sp-file">Add photo<input type="file" name="photo" accept="image/jpeg,image/png,image/webp"></label>
                <img hidden alt="Photo preview">
                <button hidden type="button" data-remove>Remove photo</button>
                <label data-alt>Describe your photo<input type="text" name="alt" maxlength="200" value="{{ $retry ? old('alt') : '' }}"></label>
                <small role="alert" data-photo-error hidden></small>
            </div>
        </div>
        <footer>
            <button type="button" data-choose hidden>
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="4"/><circle cx="9" cy="9" r="2"/><path d="m3 18 5-5 3 3 5-6 5 6"/></svg>
                Photo
            </button>
            <button type="submit">Post</button>
        </footer>
    </form>
</div>
@if(session('profile_submitted'))
    <div role="status" class="sp-receipt">Submitted for review <a href="{{ route('marketplace.public.community.mine') }}#contribution-{{ session('profile_submitted') }}">My posts</a></div>
@endif
