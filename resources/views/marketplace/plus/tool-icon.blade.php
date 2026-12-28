<svg aria-hidden="true" width="34" height="32" viewBox="0 0 40 36" fill="none" stroke="#294a38" stroke-width="1.55" stroke-linecap="round" stroke-linejoin="round">
    @switch($icon)
        @case('assistant')
            <path fill="#fffaf1" d="M8 4h16l6 6v20a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2Z"/>
            <path fill="#dce8d9" d="M24 4v7h6M11 11h7m-7 5h12m-12 5h6"/>
            <path fill="#e59d6c" d="m18 26 12-12 4 4-12 12-5 1z"/>
            <path fill="#fff1c9" d="m32 12 2-2q1-1 2 0l2 2q1 1 0 2l-2 2z"/>
            @break
        @case('notes')
            <path fill="#ead2b9" d="M17 15h15a5 5 0 0 1 5 5v5a5 5 0 0 1-5 5h-1v4l-6-4h-8z"/>
            <path fill="#dce8d9" d="M8 4h16a6 6 0 0 1 6 6v8a6 6 0 0 1-6 6h-9l-7 5v-5a6 6 0 0 1-6-6v-8a6 6 0 0 1 6-6z"/>
            <path stroke-width="2.5" d="M10 14h.1m6 0h.1m6 0h.1"/>
            @break
        @case('markets')
            <path fill="#faf2d9" d="M5 13h30v18H5z"/>
            <path fill="#d6e1ce" d="M8 17h24v11H8z"/>
            <path fill="#fffcf3" d="M2 14 9 5h22l7 9v2c0 4-7 4-7 0 0 4-7 4-7 0 0 4-8 4-8 0 0 4-7 4-7 0 0 4-7 4-7 0z"/>
            <path fill="#cb724b" d="m9 14 5-9h4l-2 9v2c0 4-7 4-7 0zm15 0L22 5h4l5 9v2c0 4-7 4-7 0z"/>
            <path d="M2 14h36M9 26h22M12 26v-3h4v3m9-4h3v4h-3z"/>
            @break
        @case('tracker')
            <rect x="7" y="5" width="26" height="28" rx="4" fill="#bad1bd"/>
            <rect x="10" y="7.5" width="20" height="22.5" rx="2" fill="#fffdf4"/>
            <rect x="14" y="3" width="12" height="6" rx="2" fill="#e7af68"/>
            <path stroke="#b95131" stroke-width="2" d="m13 15 1.6 1.5L18 13m-5 10 1.6 1.5L18 21"/>
            <path d="M21 15h6m-6 8h6"/>
            @break
        @case('booth')
            <rect x="7" y="3" width="26" height="30" rx="5" fill="#f0dfbf"/>
            <rect x="11" y="7" width="18" height="7" rx="1.7" fill="#fffdf5"/>
            <rect x="24" y="18" width="5" height="11" rx="1.6" fill="#cb724b"/>
            <path stroke-width="3.3" d="M13 20h.5m5 0h.5m-6 7h.5m5 0h.5"/>
            @break
        @case('kit')
            <path fill="#d4dfc6" d="M5 12h30l2 17q0 3-3 3H6q-3 0-3-3z"/>
            <path stroke-width="2" d="M13 14v-4a7 7 0 1 1 14 0v4"/>
            <path fill="#fffdf5" d="M13 15h14v14H13z"/>
            <path d="M16 18h2v2h-2zm6 0h2v2h-2zm-6 6h2v2h-2zM22 24v2h2"/>
            <path fill="#ce7846" d="m30 7-4 4 7 7 5-5-7-7z"/>
            @break
    @endswitch
</svg>
