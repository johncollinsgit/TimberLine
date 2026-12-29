<svg class="mh-icon" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    @switch($glyph)
        @case('email')<rect x="2.5" y="5" width="19" height="14" rx="3"/><path d="m3.5 6 8.5 6 8.5-6"/>@break
        @case('stamp')<path d="M4 21h16M3 18v-2a3 3 0 0 1 3-3h12a3 3 0 0 1 3 3v2H3ZM10 13c0-4-1.5-5-1.5-7a3.5 3.5 0 0 1 7 0c0 2-1.5 3-1.5 7"/>@break
        @case('gift')<path d="M4 11v10h16V11M2 7h20v4H2zM12 7v14M12 7C11 0 5 1 5 4c0 2 2 3 7 3Zm0 0c1-7 7-6 7-3 0 2-2 3-7 3Z"/>@break
        @case('star')<path d="m12 2 3 6 7 1-5 5 1 7-6-3-6 3 1-7-5-5 7-1z"/>@break
        @case('info')<circle cx="12" cy="12" r="10"/><path d="M12 11v5m0-9v.1"/>@break
        @case('pin')<path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.7"/>@break
        @case('bell')<path d="M5 10a7 7 0 1 1 14 0v4l2 3H3l2-3ZM10 20a2.5 2.5 0 0 0 4 0"/>@break
        @case('home')<path d="M2 11 12 3l10 8m-17-2v12h5v-7h4v7h5V9"/>@break
        @case('orders')<path d="m3 7 9-5 9 5v10l-9 5-9-5zM3 7l9 5 9-5m-9 5v10M7.5 4.5l9 5"/>@break
        @case('markets')<path d="M2 9 12 3l10 6M2 9h20v1a3.3 3.3 0 0 1-6.7 0 3.3 3.3 0 0 1-6.6 0A3.3 3.3 0 0 1 2 10zM4 14v7m16-7v7M4 17h16"/>@break
        @case('audience')<path d="M5 17c-2-1.5-3-3.2-3-6C2 6 6 3 12 3s10 3 10 8-4 8-10 8H9l-6 3z"/>@break
        @case('more')<g fill="currentColor"><circle cx="4" cy="12" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="20" cy="12" r="1.6"/></g>@break
        @case('down')<path d="m6 9 6 6 6-6"/>@break
        @case('next')<path d="m9 6 6 6-6 6"/>@break
        @case('pickups')<path d="M5 10h14l1 11H4L5 10zm4 0V7a3 3 0 0 1 6 0v3M9 15l2 2 4-4"/>@break
        @case('fees')<path d="M5 21V3l3 2 4-2 4 2 3-2v18l-3-2-4 2-4-2zM9 10h6m-6 4h4"/>@break
        @case('customers')<circle cx="9" cy="8" r="3.5"/><path d="M2 20v-1a7 6 0 0 1 14 0v1M16 5a3.5 3.5 0 0 1 0 6M18 14a6 6 0 0 1 4 6"/>@break
        @case('bag')<path d="M4 8h16l1.5 13h-19zM8 10V6a4 4 0 0 1 8 0v4"/>@break
        @case('qr')<path d="M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14v3h3v4h4M21 14h-2v2M14 21v-1M6.5 6.5h.1m10.9 0h.1m-11.1 11h.1"/>@break
        @case('pen')<path d="M3 21l1-5L17 3a2.8 2.8 0 0 1 4 4L8 20zM15 5l4 4"/>@break
        @case('eye')<path d="M1.5 12S5 5 12 5s10.5 7 10.5 7S19 19 12 19 1.5 12 1.5 12Z"/><circle cx="12" cy="12" r="3.2"/>@break
        @case('share')<path d="M12 15V2M7 7l5-5 5 5M7 11H4v10h16V11h-3"/>@break
        @case('chart')<path d="M3 3v17h18M7 16v-5m5 5V5m5 11V9"/>@break
        @case('community')<path d="M21 11a9 9 0 0 1-9 9H8l-5 2 1.4-5.6A9 9 0 1 1 21 11ZM8 9h8m-8 4h5"/>@break
        @case('video')<rect x="2" y="5" width="20" height="14" rx="4"/><path d="m10 9 5 3-5 3z"/>@break
        @case('clip')<rect x="5" y="2" width="14" height="20" rx="4"/><path d="m10 9 5 3-5 3z"/>@break
        @case('plus')<path d="M5 12h14M12 5v14"/>@break
    @endswitch
</svg>
