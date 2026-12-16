<section id="compare-plans" class="eb-compare" aria-labelledby="comparison-title">
    <h2 id="comparison-title">Compare plans</h2>
    <p class="eb-all-plans" id="shared-features">Store, Solo Trades and Signature include website themes, products, customers and orders.</p>
    <table aria-labelledby="comparison-title" aria-describedby="shared-features">
        <thead>
            <tr>
                <th scope="col">Plan</th>
                @foreach($planCards as $card)
                    @php($key = $card['plan_key'])
                    <th scope="col">
                        @if($key === 'solo')
                            Solo<span class="eb-trades"> Trades</span>
                        @else
                            {{ \Illuminate\Support\Str::after($card['label'], 'Everbranch ') }}
                        @endif
                        <span class="eb-monthly" @if($key === 'store' && $deadline) data-regular-price="{{ $content['regular'] }}/mo" @endif>{{ $content['monthly'][$key] }}/mo</span>
                    </th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach($content['comparison'] as [$feature, $shortLabel, $values])
                <tr>
                    <th scope="row" aria-label="{{ $feature }}">
                        <span class="eb-long">{{ $feature }}</span>
                        <span class="eb-short">{{ $shortLabel }}</span>
                    </th>
                    @foreach($planCards as $card)
                        @php($value = $values[$card['plan_key']])
                        <td>
                            @if($value === true)
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="m4 12 5 5L20 6"/>
                                </svg>
                                <span class="sr-only">Included</span>
                            @elseif($value === false)
                                <span class="eb-excluded" aria-hidden="true">—</span>
                                <span class="sr-only">Not included</span>
                            @else
                                {{ $value }}
                            @endif
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
    <p>Switching to Store ends included developer time. We’ll review your custom features and integrations first.</p>
</section>
