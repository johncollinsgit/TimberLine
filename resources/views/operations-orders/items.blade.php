<ul class="item-list" aria-label="Order items">
    @foreach($items as $item)
        <li class="item">
            <div class="item-heading">
                <span class="item-title">{{ $item['title'] }}</span>
                <span class="qty"><span class="sr-only">Quantity </span>{{ $item['quantity'] ?? '—' }}</span>
            </div>
            @php($detail = array_filter([$item['variant'] ?? null, $item['sku'] ?? null], static fn ($value) => filled($value) && !in_array(mb_strtolower(trim((string) $value)), ['default title', 'default'], true)))
            @if($detail)<p class="item-meta">{{ implode(' · ', $detail) }}</p>@endif
            @if(!empty($item['vessel_match']) && !empty($vesselSpec))
                <p class="item-meta vessel-link">{{ $vesselSpec['finished'] }}. <a href="#vessel-reference-details">Jar dimensions</a></p>
            @endif
            @if(($item['requires_shipping'] ?? null) === false)
                <p class="item-meta">No physical shipment</p>
            @elseif(isset($item['remaining']) && (int) $item['remaining'] !== (int) ($item['quantity'] ?? 0))
                <p class="item-meta">{{ $item['remaining'] }} left to fulfill</p>
            @endif
            @if(!empty($item['choices']))
                <dl class="choices" aria-label="Selections for {{ $item['title'] }}">
                    @foreach($item['choices'] as $choice)
                        <div><dt>{{ $choice['name'] }}</dt><dd>{{ $choice['value'] }}</dd></div>
                    @endforeach
                </dl>
            @endif
        </li>
    @endforeach
</ul>
