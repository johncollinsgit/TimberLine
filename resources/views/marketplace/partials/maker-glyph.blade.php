<svg class="mh-icon" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    @switch($glyph)
        @case('home')<path d="M2 11 12 3l10 8m-17-2v12h5v-7h4v7h5V9"/>@break
        @case('orders')<path d="m3 7 9-5 9 5v10l-9 5-9-5zM3 7l9 5 9-5m-9 5v10M7.5 4.5l9 5"/>@break
        @case('markets')<path d="M2 9 12 3l10 6M2 9h20v1a3.3 3.3 0 0 1-6.7 0 3.3 3.3 0 0 1-6.6 0A3.3 3.3 0 0 1 2 10zM4 14v7m16-7v7M4 17h16"/>@break
        @case('audience')<path d="M5 17c-2-1.5-3-3.2-3-6C2 6 6 3 12 3s10 3 10 8-4 8-10 8H9l-6 3z"/>@break
        @case('more')<g fill="currentColor"><circle cx="4" cy="12" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="20" cy="12" r="1.6"/></g>@break
        @case('down')<path d="m6 9 6 6 6-6"/>@break
        @case('next')<path d="m9 6 6 6-6 6"/>@break
        @case('bag')<path d="M4 8h16l1.5 13h-19zM8 10V6a4 4 0 0 1 8 0v4"/>@break
        @case('qr')<path d="M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14v3h3v4h4M21 14h-2v2M14 21v-1M6.5 6.5h.1m10.9 0h.1m-11.1 11h.1"/>@break
        @case('pen')<path d="M3 21l1-5L17 3a2.8 2.8 0 0 1 4 4L8 20zM15 5l4 4"/>@break
        @case('eye')<path d="M1.5 12S5 5 12 5s10.5 7 10.5 7S19 19 12 19 1.5 12 1.5 12Z"/><circle cx="12" cy="12" r="3.2"/>@break
        @case('share')<path d="M12 15V2M7 7l5-5 5 5M7 11H4v10h16V11h-3"/>@break
        @case('plus')<path d="M5 12h14M12 5v14"/>@break
    @endswitch
</svg>
