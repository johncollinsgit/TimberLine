@if(filled($response['category'] ?? null))<p><strong>{{ $response['category'] }}</strong></p>@endif
@if(filled($response['statement'] ?? null))<p class="call-note">{{ $response['statement'] }}</p>@endif
@if($response['portfolio'] ?? null)<a class="text-link" target="_blank" rel="nofollow noopener noreferrer" href="{{ $response['portfolio'] }}">Portfolio on {{ parse_url($response['portfolio'], PHP_URL_HOST) }}</a>@endif
@if(($response['photos'] ?? []) && $shop->status === 'approved')
    @php
        $gallery = app(\App\Services\Marketplace\MakerProfile::class)->photos($shop);
        $purposes = ['work_1' => 'Work sample 1', 'work_2' => 'Work sample 2', 'work_3' => 'Work sample 3', 'booth' => 'Booth setup', 'process' => 'Making process'];
    @endphp
    <div class="samples">
        @foreach($response['photos'] as $photo)
            @php($purpose = $purposes[array_search($photo, $response['jury_photos'] ?? [], true)] ?? null)
            @if(isset($gallery[$photo]))
                <a href="{{ route('marketplace.public.maker.photo', [$shop->slug, $photo]) }}" target="_blank" rel="noopener">
                    <img src="{{ route('marketplace.public.maker.photo', [$shop->slug, $photo]) }}" alt="{{ $gallery[$photo] }}" loading="lazy">
                    @if($purpose)<small>{{ $purpose }}</small>@endif
                </a>
            @elseif($purpose)
                <small>{{ $purpose }} · No longer in the gallery</small>
            @endif
        @endforeach
    </div>
@endif
@if($response['booth_needs'] ?? null)<p><strong>Booth needs</strong><br>{{ $response['booth_needs'] }}</p>@endif
@if($response['question'] ?? null)<p><strong>{{ $response['question'] }}</strong><br>{{ $response['answer'] ?? 'No answer' }}</p>@endif
@foreach([...($response['responses'] ?? []), ...($response['custom'] ?? [])] as $item)
    @if(filled($item['value'] ?? null))
        <p class="call-note"><strong>{{ $item['label'] }}</strong><br>{{ $item['value'] }}</p>
    @endif
@endforeach
@if(isset($response['event'][0], $response['event'][2], $response['event'][3]))
    <p>Agreed for {{ \Illuminate\Support\Carbon::createFromTimestamp($response['event'][0], $response['event'][2])->format('M j, Y · g:i a T') }} · {{ $response['event'][3] }}</p>
@endif
@if($response['fee'] ?? null)<p>Booth fee · {{ $response['fee'] }}</p>@endif
@if($response['terms'] ?? null)<p class="call-note">{{ $response['terms'] }}</p>@endif
