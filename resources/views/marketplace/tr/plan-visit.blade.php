<template id="visit-plan">
    <div class="copy visit-plan">
        <h2 id="title">{{ $profile['place'] ?: $pageName }}</h2>
        @if($profile['place'] !== $profile['address'])<p>{{ $profile['address'] }}</p>@endif
        <dl>
            @foreach(\App\Services\Marketplace\MarketPages::VISIT_LABELS as $key => $label)
                @if(!empty($visitNotes[$key]))
                    <div><dt>{{ $label }}</dt><dd>{{ $visitNotes[$key] }}</dd></div>
                @endif
            @endforeach
        </dl>
        <div class="actions">
            <a class="primary" target="_blank" rel="noopener" href="https://www.google.com/maps/dir/?api=1&amp;destination={{ rawurlencode($profile['address']) }}">Directions</a>
            @if($isTr)
                <button type="button" class="outline" data-map>Market map</button>
            @elseif($profile['official_url'])
                <a class="outline" target="_blank" rel="noopener" href="{{ $profile['official_url'] }}">Official website</a>
            @endif
        </div>
        @if($isTr)
            <a class="textlink" href="https://travelersrestsc.com/visit/trailblazer-park/" target="_blank" rel="noopener">Trailblazer Park information</a>
        @endif
    </div>
</template>
