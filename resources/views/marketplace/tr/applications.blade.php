@php
    $eligibleDates = $dates->reject(fn ($date) => ($announcements['dates'][$date->id]['type'] ?? null) === 'cancelled');
    $applicationDates = app(\App\Services\Marketplace\MarketApplicationLinks::class)->forDates($eligibleDates);
    $states = $applicationDates->pluck('state')->unique();
    $badge = $states->contains('open') ? 'Open' : ($states->count() === 1 ? ['closed' => 'Closed', 'invite' => 'By invitation'][$states->first()] ?? null : null);
@endphp
@if($applicationDates->isNotEmpty())
    <button type="button" class="guide-action" id="show-vendor-applications" aria-haspopup="dialog" aria-controls="vendor-applications">
        <svg aria-hidden="true"><use href="#tenticon"/></svg>Vendor applications
        @if($badge)<span class="application-state">{{ $badge }}</span>@endif
    </button>
    <dialog class="small" id="vendor-applications" aria-labelledby="vendor-application-title">
        <form method="dialog" class="bar">
            <h2 id="vendor-application-title">Vendor applications</h2>
            <button class="close" aria-label="Close vendor applications"><svg aria-hidden="true"><use href="#x"/></svg></button>
        </form>
        <ul>
            @foreach($applicationDates as $option)
                @php
                    $date = $option['date'];
                    $start = $date->starts_at->timezone($date->timezone);
                    $deadline = $option['call']->closes_at?->timezone($date->timezone);
                @endphp
                <li>
                    <div>
                        <strong><time datetime="{{ $start->toIso8601String() }}">{{ $start->format('D, M j, Y') }}</time></strong>
                        @if(!$event)<span>{{ $date->name }}</span>@endif
                        @if($option['state'] === 'open')
                            <small>Open @if($deadline) · Apply by {{ $deadline->format('M j, g:i a T') }}@endif</small>
                        @elseif($option['state'] === 'closed')
                            <small>Applications closed</small>
                        @elseif($option['state'] === 'invite')
                            <small>By invitation only</small>
                        @endif
                    </div>
                    @if($option['state'] === 'open')
                        <a class="primary" href="{{ route('marketplace.public.applications.apply', $date->id) }}" aria-label="Apply as a maker for {{ $date->name }} on {{ $start->format('F j, Y') }}">Apply as a maker</a>
                    @elseif($option['external'])
                        <a class="outline" href="{{ $option['external'] }}" rel="nofollow noopener noreferrer" target="_blank">Apply on {{ parse_url($option['external'], PHP_URL_HOST) }}</a>
                    @endif
                </li>
            @endforeach
        </ul>
    </dialog>
    <style>
        .guide-action .application-state{padding:3px 8px;border-radius:12px;font-size:12px;background:var(--soft);color:var(--ink)}
        #vendor-applications .bar{border-bottom:1px solid var(--line)}
        #vendor-applications .close{flex:none}
        #vendor-applications h2{font-size:24px}
        #vendor-applications ul{list-style:none;margin:0;padding:0 20px}
        #vendor-applications li{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:16px 0;overflow-wrap:anywhere}
        #vendor-applications li+li{border-top:1px solid var(--line)}
        #vendor-applications li div{display:grid;gap:4px;min-width:0;font-size:15px}
        #vendor-applications li small{font-size:14px;color:var(--gray)}
        #vendor-applications li a{padding:9px 12px;font-size:14px;flex:none;max-width:48%;text-align:center}
        @media(max-width:460px){
            #vendor-applications li{flex-direction:column;align-items:stretch}
            #vendor-applications li a{max-width:none}
        }
    </style>
    <script>
        document.getElementById('show-vendor-applications').addEventListener('click', () => {
            document.getElementById('vendor-applications').showModal();
        });
    </script>
@elseif($isTr || (!$event && $venue === \App\Services\Marketplace\TravelersRest::VENUE))
    <a class="guide-action" href="https://www.travelersrestfarmersmarket.com/vendor-portal" target="_blank" rel="noopener noreferrer">
        <svg aria-hidden="true"><use href="#tenticon"/></svg>Vendor applications
    </a>
@endif
