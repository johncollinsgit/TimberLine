<p><strong>{{ $response['category'] }}</strong></p>
<p class="call-note">{{ $response['statement'] }}</p>
@if($response['portfolio'] ?? null)<a class="text-link" target="_blank" rel="nofollow noopener noreferrer" href="{{ $response['portfolio'] }}">Portfolio on {{ parse_url($response['portfolio'], PHP_URL_HOST) }} ↗</a>@endif
@if(($response['photos'] ?? []) && $shop->status === 'approved')
    @php($gallery = app(\App\Services\Marketplace\MakerProfile::class)->photos($shop))
    <div class="samples">
        @foreach($response['photos'] as $photo)
            @if(isset($gallery[$photo]))
                <a href="{{ route('marketplace.public.maker.photo', [$shop->slug, $photo]) }}" target="_blank" rel="noopener">
                    <img src="{{ route('marketplace.public.maker.photo', [$shop->slug, $photo]) }}" alt="{{ $gallery[$photo] }}" loading="lazy">
                </a>
            @endif
        @endforeach
    </div>
@endif
@if($response['booth_needs'] ?? null)<p><strong>Booth needs</strong><br>{{ $response['booth_needs'] }}</p>@endif
@if($response['question'] ?? null)<p><strong>{{ $response['question'] }}</strong><br>{{ $response['answer'] }}</p>@endif
<p>Agreed for {{ \Illuminate\Support\Carbon::createFromTimestamp($response['event'][0], $response['event'][2])->format('M j, Y · g:i a T') }} · {{ $response['event'][3] }}</p>
@if($response['fee'] ?? null)<p>Booth fee · {{ $response['fee'] }}</p>@endif
@if($response['terms'] ?? null)<p class="call-note">{{ $response['terms'] }}</p>@endif
