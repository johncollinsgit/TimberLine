<svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
    @switch($icon)
        @case('search')<circle cx="10.5" cy="10.5" r="7.3"/><path d="m16 16 5 5"/>@break
        @case('library')<path d="M7 7H3v14h14v-4"/><rect x="7" y="3" width="14" height="14" rx="1"/><path fill="currentColor" stroke="none" d="M12 6.5 18 10l-6 3.5z"/>@break
        @case('account')<circle cx="12" cy="12" r="10"/><circle cx="12" cy="9" r="3.5"/><path d="M5 19c3-6 11-6 14 0"/>@break
        @case('shop')<path d="M5 8h14l2 13H3L5 8Z"/><path d="M9 11V6a3 3 0 0 1 6 0v5"/>@break
        @case('share')<path d="m14 4 8 8-8 8v-5c-5.5 0-9 2.1-12 5 1-7.2 4.6-10.7 12-12Z"/>@break
        @case('watch')<rect x="2" y="4" width="20" height="16" rx="4"/><path fill="currentColor" stroke="none" d="M10 8.1v7.8l6-3.9z"/>@break
        @case('broadcast')<circle fill="currentColor" stroke="none" cx="12" cy="12" r="2.6"/><path d="M7.8 7.8a6 6 0 0 0 0 8.4m8.4-8.4a6 6 0 0 1 0 8.4M5 5a10 10 0 0 0 0 14M19 5a10 10 0 0 1 0 14"/>@break
        @case('shorts')<rect x="5" y="2" width="14" height="20" rx="4"/><path fill="currentColor" stroke="none" d="m10 8 6 4-6 4z"/>@break
        @case('next')<path d="M4 12h16m-7-7 7 7-7 7"/>@break
        @case('back')<path d="M20 12H4m7-7-7 7 7 7"/>@break
    @endswitch
</svg>
