<svg width="25" height="25" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
    @switch($icon)
        @case('stories')
            <path d="M21 11a8 8 0 0 1-8 8H5l-3 3V11a8 8 0 0 1 8-8h3a8 8 0 0 1 8 8Z"/><path d="M7 8h9M7 12h6"/>
            @break
        @case('home')
            <path d="M3 11 12 3l9 8M5 10v10h5v-6h4v6h5V10M16 6V4h2v4"/>
            @break
        @case('markets')
            <path d="m2 10 10-7 10 7v1c0 3-4 3-5 1-1 2-4 2-5 0-1 2-4 2-5 0-1 2-5 2-5-1zM5 14v7m14-7v7M8 21v-5h8v5M3 21h18M7 10l5-7 5 7"/>
            @break
        @case('shop')
            <path d="M3 10h18l-2 10H5L3 10ZM2 10h20M6 10l4-6m8 6-4-6M8 14l.5 2.5M12 14v2.5M16 14l-.5 2.5"/>
            @break
        @case('watch')
            <rect x="2" y="4.5" width="20" height="15" rx="4"/>
            <path d="m10 9 5 3-5 3z" fill="currentColor"/>
            @break
        @case('watch.clips')
            <g transform="rotate(11 12 12)">
                <rect x="5" y="2" width="14" height="20" rx="4"/>
                <path d="m10 9 5 3-5 3z" fill="currentColor"/>
            </g>
            @break
    @endswitch
</svg>
