<svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round">
    @switch($findIcon)
        @case('saved')<path d="M6 3h12a1 1 0 0 1 1 1v17l-7-4.5L5 21V4a1 1 0 0 1 1-1z"/>@break
        @case('liked')<path d="M12 21 3.6 12.6C-1.2 7.3 6.4.3 11.3 5.5l.7.8.7-.8c4.9-5.2 12.5 1.8 7.7 7.1Z"/>@break
        @case('makers')<path d="m12 2 3 6.4 7 1-5 4.9 1.2 7L12 18l-6.2 3.3L7 14.3 2 9.4l7-1Z"/>@break
        @case('lock')<rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3m-4 5v2"/>@break
    @endswitch
</svg>
