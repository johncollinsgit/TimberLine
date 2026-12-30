<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    @switch($icon)
        @case('down') <path d="M12 3v17m-7-7 7 7 7-7"/> @break
        @case('open') <path d="M5 19 19 5M6 5h13v13"/> @break
        @case('lift') <path d="M12 2v20M7 7l5-5 5 5M7 17l5 5 5-5"/> @break
        @case('previous') <path d="m15 5-7 7 7 7"/> @break
        @case('next') <path d="m9 5 7 7-7 7"/> @break
        @case('close') <path d="m5 5 14 14M19 5 5 19"/> @break
        @case('minus') <path d="M5 12h14"/> @break
        @case('plus') <path d="M5 12h14M12 5v14"/> @break
        @case('reset') <path d="M4 4v6h6M4 10a8.2 8.2 0 1 1 1 7"/> @break
        @case('turn') <path d="M9 8 5 12l4 4M6 12h8c4 0 7 2 7 4s-3 4-7 4M3 8C3 5 7 3 12 3s9 2 9 5"/> @break
        @case('photo') <path d="M3 6h4l2-3h6l2 3h4a1 1 0 0 1 1 1v12a1 1 0 0 1-1 1H3a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1Z"/><circle cx="12" cy="13" r="4"/> @break
    @endswitch
</svg>
