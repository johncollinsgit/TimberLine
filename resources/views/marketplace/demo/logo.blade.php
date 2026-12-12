<svg class="mm-profile-avatar" aria-hidden="true" viewBox="0 0 100 100" width="100" height="100">
    <circle cx="50" cy="50" r="50" fill="#204b3a"/>
    <circle cx="50" cy="50" r="44" fill="none" stroke="#efd5a0"/>
    @if($kind === 'soap')
        <g transform="translate(45 62) rotate(18) scale(.32)" color="#f6e4bd"><use href="#rf-sprig"/></g>
        <text x="50" y="77" font-family="Georgia,serif" font-size="17" fill="#f6e4bd" text-anchor="middle">R &amp; F</text>
    @else
        <g fill="#f6e4bd">
            <path d="M20 45L50 23L80 45ZM20 48H32V52A6 6 0 0 1 20 52ZM44 48H56V52A6 6 0 0 1 44 52ZM68 48H80V52A6 6 0 0 1 68 52ZM24 59H28V75H24ZM72 59H76V75H72ZM32 64H68V75H32Z"/>
            <circle cx="50" cy="18" r="2"/>
        </g>
    @endif
</svg>
