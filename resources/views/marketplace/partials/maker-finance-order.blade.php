<details class="mf-payout mf-order" @if($expanded) open @endif>
    <summary>
        <span>
            {{ $item['title'] }}
            <small>{{ $item['number'] }} · {{ $item['date'] }}</small>
            @if($item['state'])<small class="mf-stage">{{ $item['state'] }}</small>@endif
        </span>
        <strong>{{ $money($item['amount']) }}</strong>
    </summary>
    @foreach($item['rows']->groupBy('line') as $lineId => $entries)
        <div class="mf-line">
            @if($item['multiple'])<b>{{ $entries->first()['title'] }}</b>@endif
            <dl>
                @foreach($entries as $entry)
                    @foreach($entry['sale'] ?? [] as $label => $amount)
                        <div><dt>{{ $label }}</dt><dd>{{ $money($amount) }}</dd></div>
                    @endforeach
                    <div @class(['mf-net' => $entry['sale']])>
                        <dt>
                            {{ $entry['sale'] ? 'Net earnings' : $entry['label'] }}
                            @if($entry['date'] !== $item['date'])<small>{{ $entry['date'] }}</small>@endif
                            @if(isset($entry['state']) && $entry['state'] !== $item['state'])<small>{{ $entry['state'] }}</small>@endif
                        </dt>
                        <dd>{{ $money($entry['amount']) }}</dd>
                    </div>
                @endforeach
            </dl>
            <div class="mf-row mf-actions">
                <a href="{{ route('marketplace.public.maker.dashboard', ['id' => $maker->id, 'tab' => 'orders', 'detail' => 'line-'.$lineId]) }}">
                    @include('marketplace.partials.maker-glyph', ['glyph' => 'orders'])
                    {{ $entries->contains('state', 'Needs fulfillment') ? 'Review fulfillment' : 'View order' }}
                </a>
                @if($maker->status === 'approved')
                    @foreach($entries->whereNotNull('payout')->pluck('payout_date', 'payout') as $uuid => $date)
                        <a href="{{ route('marketplace.public.maker.payouts.statement', [$maker->id, $uuid]) }}">{{ $loop->count > 1 ? 'Payout · '.$date : 'View payout' }}</a>
                    @endforeach
                @endif
            </div>
        </div>
    @endforeach
</details>
