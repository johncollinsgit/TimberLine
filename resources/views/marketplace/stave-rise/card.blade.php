<a class="sr-card" href="#{{ $slug }}" data-open-piece data-model="{{ $piece['model'] }}">
    <div class="sr-display">
        @if($piece['model'] === 'convertible')
            {{-- Use the open-door profile from the source showroom for the room and card. --}}
            <svg aria-hidden="true" width="0" height="0" style="position:absolute">
                <clipPath id="sr-door">
                    <path d="M181 54 Q184 43 222 44 L419 45 Q451 45 454 54 Q476 235 454 361 L427 484 Q423 509 330 518 Q237 517 218 471 Q178 493 179 553 L164 555 L155 517 L150 512 L139 441 L135 438 L134 399 L140 395 L139 327 L133 324 L133 296 L143 289 L145 220 Q147 209 168 198 Z"/>
                </clipPath>
            </svg>
            <svg class="sr-still" aria-hidden="true" viewBox="129 40 342 517">
                <image href="{{ $art }}/convertible.webp" width="600" height="600" clip-path="url(#sr-door)"/>
            </svg>
        @else
            <img class="sr-still" src="{{ $art }}/{{ $piece['model'] === 'table' ? 'table-angle' : $piece['model'] }}.webp" alt="" loading="lazy" decoding="async" draggable="false">
        @endif
    </div>
    <div class="sr-caption">
        <h3>{{ $piece['name'] }}</h3>
        @include('marketplace.stave-rise.icon', ['icon' => 'open'])
    </div>
    @if($piece['offers'])
        @php($prices = array_unique(array_column($piece['offers'], 'price_cents')))
        <span class="sr-price">{{ count($prices) > 1 ? 'From ' : '' }}${{ number_format(min($prices) / 100, 2) }}</span>
    @endif
</a>
