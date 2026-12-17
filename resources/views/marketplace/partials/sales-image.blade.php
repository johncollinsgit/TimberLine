<span class="ms-photo" aria-hidden="true" @isset($customerEmail) title="Most recent purchase" @endisset>
    @isset($customerEmail)
        {{ mb_strtoupper(mb_substr($customerEmail, 0, 1)) }}
    @else
        @include('marketplace.partials.maker-glyph',['glyph'=>$fallback ?? 'bag'])
    @endisset
    @if($photo)
        <img src="{{ $photo }}" width="32" height="32" alt="" loading="lazy" referrerpolicy="no-referrer">
    @endif
</span>
