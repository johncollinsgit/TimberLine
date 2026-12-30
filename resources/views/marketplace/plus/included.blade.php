<details class="mplus-extra">
    <summary>
        @isset($billedShop)
            <span class="mplus-for" data-plus-billed-shop>Maker Plus for {{ $billedShop }}</span>
        @endisset
        <span class="mplus-perks">Benefits @include('marketplace.partials.maker-glyph', ['glyph'=>'down'])</span>
    </summary>
    <p>Filter by craft and distance. @if(!empty($applicationPreview)) Read tips from past vendors. @endif Get a booth calculator, QR signs, Story graphics and a Plus badge. Verified Maker and Organizer badges stay free.</p>
    <p>The public market calendar and saved answers stay free. Approved makers can apply for free to markets that take applications here.</p>
    @if($hasFilms ?? false)<a href="{{ route('marketplace.public.plus.films') }}">Maker Plus Clips</a>@endif
</details>
