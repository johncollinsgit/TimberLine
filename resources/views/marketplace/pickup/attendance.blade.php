@if(config('marketplace.market_reminders') || config('marketplace_alerts.pickup_reminders'))
    @php
        // Resume from the checkout's agreed event, even if the market listing has changed.
        $visit = isset($attendanceOrder) && str_starts_with($attendanceOrder->group_key, 'pickup:')
            ? collect($attendanceOrder->snapshot['lines'] ?? [])->pluck('pickup_terms')->first(fn ($terms) => !empty($terms['market_id']))
            : null;
    @endphp
    @if($visit || ($eventSelected ?? false))
        @once
            @push('head')
                <style>
                    .pickup-visit { display:grid; gap:4px; min-width:0; overflow-wrap:anywhere; color:var(--leaf); }
                    .pickup-visit .pickup-window { display:block; font-weight:600; }
                    .pickup-visit .pickup-date { display:inline-block; }
                    .pickup-visit .pickup-privacy { font-size:14px; line-height:1.4; text-wrap:pretty; }
                    #mm-card .pickup-visit { padding:0 0 12px; font-size:14px; }
                </style>
            @endpush
        @endonce
        <div class="pickup-visit" data-pickup-attendance>
            @if($visit)
                @if(($showVenue ?? false) || ($visit['market'] ?? null) !== ($attendanceOrder->snapshot['pickup']['name'] ?? null))
                    <strong>{{ $visit['market'] }}</strong>
                @endif
                @if(($showVenue ?? false) && filled($visit['address'] ?? null))<span>{{ $visit['address'] }}</span>@endif
                @if(!empty($visit['starts_at']) && !empty($visit['ends_at']) && !empty($visit['timezone']))
                    @php
                        $from = \Illuminate\Support\Carbon::parse($visit['starts_at'])->timezone($visit['timezone']);
                        $until = \Illuminate\Support\Carbon::parse($visit['ends_at'])->timezone($visit['timezone']);
                    @endphp
                    <span class="pickup-window">
                        <time class="pickup-date" datetime="{{ $from->toIso8601String() }}">{{ $from->format('D, M j · g:i a') }}</time>
                        – <time class="pickup-date" datetime="{{ $until->toIso8601String() }}">{{ $until->format($from->isSameDay($until) ? 'g:i a T' : 'D, M j · g:i a T') }}</time>
                    </span>
                @endif
            @endif
            <span class="pickup-privacy">Payment counts you as going. Choose email reminders in Market alerts. Sharing your name is optional.</span>
        </div>
    @endif
@endif
