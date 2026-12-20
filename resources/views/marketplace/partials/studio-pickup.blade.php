<details class="studio-pickup">
    <summary>Studio pickup hours</summary>
    <p>For confirmed pickups only. Wait for your ready notice before visiting.</p>
    @if($studio['hours'])<p><strong>{{ $studio['hours'] }}</strong></p>@endif
    @if($studio['closure'])<p>Closed {{ $studio['closure'] }}</p>@endif
    <p>{{ $studio['address'] }}</p>
    <a class="text-link" href="{{ $studio['maps'] }}" rel="external noreferrer">Check today’s hours on Google Maps</a>
</details>
