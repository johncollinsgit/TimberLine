@php
    $organizing = $role === 'market';
    $audience = $organizing ? 'organizer' : 'shopper';
    $filmRoot = '/images/marketplace/films/';
    $opening = $organizing ? 'anderson' : 'travelers-rest';
    $filmTitle = $organizing ? 'Before the first tent' : 'Your Saturday matters';
@endphp
<button type="button" class="join-film-open" aria-haspopup="dialog" data-join-film-open hidden>
    <img width="68" height="48" alt="" src="{{ $filmRoot.$opening }}.webp">
    <span>{{ $filmTitle }}<small>Watch film · 19 sec</small></span>
    <svg width="32" height="32" viewBox="0 0 32 32" aria-hidden="true"><circle cx="16" cy="16" r="16" fill="currentColor"/><path fill="#fffdf5" d="M13 10v12l9-6z"/></svg>
</button>
<dialog class="join-film" data-join-film aria-label="{{ $filmTitle }}" aria-describedby="join-film-text">
    <video playsinline controls preload="none" aria-label="{{ $audience }} welcome"
           data-film-src="{{ $filmRoot.'welcome-'.$audience }}" data-poster="{{ $filmRoot.$opening }}.webp"></video>
    <p id="join-film-text" class="sr-only">{{ $organizing
        ? 'Before the first tent goes up… You bring a whole town together. Invite your makers. Build your lineup. Give them a Saturday to remember.'
        : 'For you, it’s a walk through the market. For your neighbor, it’s a living. Every order helps them keep making. Bring a friend next Saturday.' }}</p>
    <button type="button" autofocus>Back to signup</button>
</dialog>
