{{-- Original botanical packaging. Shared paint definitions keep the artwork local and scalable. --}}
<svg width="0" height="0" aria-hidden="true" style="position:absolute" xmlns="http://www.w3.org/2000/svg">
    <defs>
        <linearGradient id="rf-light" x1="0" y1="0" x2="1" y2=".6">
            <stop stop-color="white" stop-opacity=".4"/><stop offset=".42" stop-color="white" stop-opacity=".03"/>
            <stop offset=".92" stop-color="#241006" stop-opacity=".09"/><stop offset="1" stop-color="#341b0a" stop-opacity=".33"/>
        </linearGradient>
        <linearGradient id="rf-paper">
            <stop stop-color="#ccbfa9"/><stop offset=".04" stop-color="#fffdf3"/><stop offset=".74" stop-color="#fff9e9"/>
            <stop offset=".96" stop-color="#efe7d8"/><stop offset="1" stop-color="#b5a994"/>
        </linearGradient>
        <pattern id="rf-flecks" width="59" height="52" patternUnits="userSpaceOnUse">
            <g fill="#32291b" opacity=".28">
                <path d="M11 14l6 2-1-2zM31 5l3 1-1 1zM36 30l3-4-2 5zM8 43l2-3-1 4z"/>
                <circle cx="49" cy="21" r="1.4"/><circle cx="23" cy="34" r="1"/><circle cx="27" cy="15" r=".7"/>
            </g>
            <path d="M45 41l6-3-2 3zM10 28l4 1-1-2zM1 6l4-2-2 4z" fill="#fff9de" opacity=".55"/>
        </pattern>
        <g id="rf-sprig" fill="currentColor">
            <path d="M1 0Q-3-59 15-128" stroke="currentColor" stroke-width="2.3" fill="none"/>
            @foreach([1, .96, .88, .72, .54, .36] as $i => $scale)
                <g transform="translate({{ $i * $i * .4 }} {{ -10 - $i * 18 }}) scale({{ $scale }})">
                    <path d="M0 0Q2-14 43-27Q29-4 0 0M0-8Q-29-16-33-46Q-8-34 0-8"/>
                    <path d="M2-1L36-22M0-9L-29-39" stroke="#fffbdd" opacity=".4" fill="none"/>
                </g>
            @endforeach
            <path d="M10-104Q9-125 23-146Q26-124 10-104"/>
        </g>
        <clipPath id="rf-mold"><rect width="186" height="232" rx="9"/></clipPath>
        @foreach($bars as $key => $bar)
            @php([$bg, $base, $swirl, $ink, $light] = $bar['colors'])
            <symbol id="rf-art-{{ $key }}" viewBox="0 0 360 360">
                <rect width="360" height="360" fill="{{ $bg }}"/>
                <path d="M0 0h360v60L0 190Z" fill="#fff" opacity=".18"/>
                <path d="M0 278L360 144v216H0Z" fill="{{ $swirl }}" opacity=".07"/>
                <g color="{{ $ink }}" opacity=".75">
                    <use href="#rf-sprig" transform="translate(34 385) rotate(-2) scale(1.48)"/>
                    <use href="#rf-sprig" transform="translate(36 372) rotate(38) scale(1.35)"/>
                    <use href="#rf-sprig" transform="translate(364 -22) rotate(192) scale(1.25)"/>
                </g>
                <g transform="translate(179 174) rotate({{ $bar['angle'] }}) translate(-93 -116)">
                    <rect x="11" y="16" width="192" height="237" rx="12" fill="{{ $ink }}" opacity=".09"/>
                    <rect x="4" y="11" width="190" height="235" rx="10" fill="{{ $ink }}" opacity=".22"/>
                    <rect x="2" y="6" width="186" height="232" rx="9" fill="{{ $ink }}"/>
                    <g clip-path="url(#rf-mold)">
                        <rect width="186" height="232" fill="{{ $base }}"/>
                        <g transform="{{ $loop->even ? 'translate(186 0) scale(-1 1)' : '' }}">
                            <path d="M-6 73C22 14 125 89 194 8V125H-6ZM0 176Q70 141 188 210L194 248H0Z" fill="{{ $swirl }}"/>
                            <path d="M-5 44C48 -21 90 81 192 -8C100 97 41 3-5 44M-3 188Q55 165 105 203T194 210Q164 251 92 208T-3 200" fill="{{ $light }}"/>
                            <path d="M0 77C46 15 88 101 188 28M-2 231Q53 198 115 242" fill="none" stroke="{{ $ink }}" opacity=".55" stroke-width="3"/>
                        </g>
                        <rect width="186" height="232" fill="url(#rf-flecks)"/>
                        <rect width="186" height="232" fill="url(#rf-light)"/>
                        <rect x="2" y="2" width="182" height="228" rx="9" stroke="#fffdf2" stroke-opacity=".34" stroke-width="3" fill="none"/>
                    </g>
                    <rect y="66" width="188" height="119" fill="{{ $ink }}" opacity=".25"/>
                    <rect x="-1" y="62" width="190" height="119" rx="2" fill="url(#rf-paper)"/>
                    <g fill="{{ $ink }}" text-anchor="middle" font-family="Georgia, serif">
                        <use href="#rf-sprig" transform="translate(91 95) rotate(15) scale(.19)" color="{{ $ink }}"/>
                        <text x="93" y="118" font-size="25" letter-spacing="-1">Rill &amp; Fern</text>
                        <text x="93" y="132" font-size="8" letter-spacing="3">SOAP CO.</text>
                        <path d="M33 141H153" stroke="{{ $ink }}" opacity=".46"/>
                        <text x="93" y="158" font-size="14" font-style="italic">{{ $bar['name'] }}</text>
                        <text x="93" y="172" font-size="7" letter-spacing="1.6">NET WT 4 OZ</text>
                    </g>
                </g>
            </symbol>
        @endforeach
    </defs>
</svg>
