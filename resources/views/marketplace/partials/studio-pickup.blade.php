<details class="studio-pickup">
    <summary>Studio pickup hours</summary>
    @unless($inlinePickup ?? false)<p>Wait for your ready notice before visiting.</p>@endunless
    @if($studio['hours'])<p><strong>{{ $studio['hours'] }}</strong></p>@endif
    @if($studio['closure'])<p>Closed {{ $studio['closure'] }}</p>@endif
    @unless($inlinePickup ?? false)<p>{{ $studio['address'] }}</p>@endunless
    <a class="studio-directions" href="{{ $studio['maps'] }}" rel="external noreferrer">@include('marketplace.partials.icon', ['name' => 'pin']) Open Google Maps</a>
</details>
