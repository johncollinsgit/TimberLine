@php
    $description = Str::squish((string) $about);
    $lead = $description;
    if (Str::length($description) > 170) {
        preg_match('/^(.{1,169}[.!?])\s/u', $description, $sentence);
        $lead = $sentence[1] ?? Str::limit($description, 167, '', preserveWords: true);
    }
    $remaining = trim(Str::substr($description, Str::length($lead)));
@endphp
@if($description !== '')
    <div class="mb-market-blurb">
        <p>{{ $lead }}@if($remaining !== '' && ! preg_match('/[.!?]$/u', $lead))…@endif</p>
        @if($remaining !== '')
            <details>
                <summary><span>Read more</span><span>Show less</span></summary>
                <p>{{ $remaining }}</p>
            </details>
        @endif
    </div>
@endif
