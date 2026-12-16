<span class="mc-cover" aria-hidden="true">
    <svg viewBox="0 0 24 24" width="23" height="23" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" stroke-linecap="round">
        <path d="m3 7 9-4 9 4-9 4zM3 12l9 4 9-4M3 17l9 4 9-4"/>
    </svg>
    @if(!empty($collection['photo']))
        <img src="{{ $collection['photo'] }}" alt="" width="52" height="52" loading="lazy" decoding="async" referrerpolicy="no-referrer">
    @endif
</span>
