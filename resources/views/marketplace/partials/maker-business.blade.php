@if($tab === 'markets')
    @if($maker->status === 'approved')
        <div class="inline-actions">
            <a class="button" href="{{ route('marketplace.public.plus.workspace', $maker->id) }}">Upcoming markets</a>
            <a class="button secondary" href="?tab=booth-fees">Maker desk &amp; booth fees</a>
            <a class="button secondary" href="?tab=pickups">Pickups</a>
            <a class="button secondary" href="{{ route('marketplace.public.maker.closeout', $maker->id) }}">Cash box &amp; SNAP closeout</a>
        </div>
    @endif
<section data-mm-pane class="panel subsection" id="markets">
    <div class="heading-row">
        <h2>Markets and shows.</h2>
        @if($canPlanMarkets)
            <a class="button compact" href="{{ route('marketplace.public.maker.market-plan', $maker->id) }}">Choose market dates</a>
        @endif
    </div>
    <p>Apply for a date or accept an invitation to join the roster. Withdrawing from an approved date sends outstanding pickups to the team for review.</p>
    @php
        $calls = app(\App\Services\Marketplace\MarketApplications::class)->availableCalls(collect($markets)->pluck('id'));
        $vendorDates = \App\Models\Marketplace\VendorAccount::where('maker_id', $maker->id)->whereIn('market_id', collect($markets)->pluck('id'))->whereIn('status', ['invited','confirmed'])->get()->keyBy('market_id');
        $applicationStatuses = \App\Models\Marketplace\MakerApplication::where('maker_id', $maker->id)->whereIn('market_id', collect($markets)->pluck('id'))->pluck('status', 'market_id');
    @endphp
    @forelse($markets as $market)
        @php($participation = $market->makers->first()?->pivot)
        <div class="section-box" id="market-{{ $market->id }}"><div class="heading-row"><h3>{{ $market->name }}</h3>@if($participation)<span class="badge">{{ $participation->status }}</span>@endif</div>
            @php($start = $market->starts_at->timezone($market->timezone))
            @php($end = $market->ends_at->timezone($market->timezone))
            <p>{{ $start->format('D, M j, Y · g:i a') }}–{{ $end->format($start->isSameDay($end) ? 'g:i a T' : 'D, M j, Y · g:i a T') }} · {{ $market->address }}@if($participation?->booth)<br>Your booth: {{ $participation->booth }}@endif</p>
            @include('marketplace.partials.event-pickup-details')
            @if($vendorDates->has($market->id))
                <a class="button compact" href="{{ $vendorDates->get($market->id)->privateUrl() }}">Booth offer &amp; forms · {{ $vendorDates->get($market->id)->rosterStatus() }}</a>
            @endif
            <form method="post" action="/maker/{{ $maker->id }}/markets">@csrf
                <input type="hidden" name="market_id" value="{{ $market->id }}">
                @if($participation?->status === 'invited' && ! $vendorDates->has($market->id))
                    @if($maker->status === 'approved')<button class="button compact" name="action" value="accept">Accept invitation</button>
                    @else<p>Your shop needs approval before you can accept.</p>@endif
                    <button class="button compact secondary" name="action" value="decline">Decline invitation</button>
                @elseif(in_array($participation?->status, ['applied','approved'], true))
                    <button class="button compact secondary" name="action" value="withdraw">Withdraw participation</button>
                @endif
            </form>
            @if($applicationStatuses->has($market->id))
                <a class="text-link" href="{{ route('marketplace.public.applications.apply', ['marketId' => $market->id, 'maker' => $maker->id]) }}">
                    View application · {{ \App\Models\Marketplace\MakerApplication::STATES[$applicationStatuses->get($market->id)] }}
                </a>
            @elseif(! in_array($participation?->status, ['invited','applied','approved'], true))
                @include('marketplace.applications.invitation', ['marketCall' => $calls->get($market->id), 'applyingShop' => $maker, 'callsLoaded' => true])
            @endif
        </div>
    @empty<p>Upcoming market opportunities will appear here.</p>@endforelse
</section>
@elseif($tab === 'business-details')
<section data-mm-pane class="panel subsection" id="business-details"><h2>Your business details.</h2><p>Shared privately with Markets and Makers for supplier support. These details are not shown on your public maker profile.</p><form method="post" action="/maker/{{ $maker->id }}/details" class="form-grid">@csrf @foreach(['legal_business_name'=>'Legal business name','contact_name'=>'Contact name','phone'=>'Phone','business_address'=>'Business address'] as $field=>$label)<label>{{ $label }}<input name="{{ $field }}" value="{{ $maker->private_details[$field] ?? '' }}" maxlength="{{ $field==='business_address' ? 2000 : 160 }}"></label>@endforeach<label class="full">Supplier or support notes<textarea name="notes">{{ $maker->private_details['notes'] ?? '' }}</textarea></label><button class="button compact">Save business details</button></form></section>
@elseif($tab === 'storefronts')
<section data-mm-pane class="panel subsection" id="storefronts"><h2>Your other storefronts.</h2><p>Share a storefront address for the Markets &amp; Makers team. Wix and Squarespace orders currently go through your own checkout. Catalog and order permissions require a separate provider connection.</p>
@if($maker->status === 'approved' && ! $maker->tenant_id)
    <p><a class="button secondary" href="{{ route('marketplace.public.selected-catalog', $maker->id) }}">Manage Shopify products</a></p>
@endif
@if($maker->status === 'approved' && $maker->tenant_id)
    <p><a class="button secondary" href="{{ route('marketplace.public.selected-catalog', $maker->id) }}">Manage connected store products</a> <a class="button secondary" href="{{ route('marketplace.public.external-orders', $maker->id) }}">Store order delivery</a></p>
@endif
@foreach($storeLinks as $link)<div class="section-box inline-actions"><a class="text-link" href="{{ $link->url }}" target="_blank" rel="noopener noreferrer">{{ \App\Models\Marketplace\StoreLink::PLATFORMS[$link->platform] ?? ucfirst($link->platform) }} · {{ $link->label ?: parse_url($link->url,PHP_URL_HOST) }}</a><form method="post" action="/maker/{{ $maker->id }}/store-links/{{ $link->id }}">@csrf<button class="text-button">Remove shared link</button></form></div>@endforeach<form method="post" action="/maker/{{ $maker->id }}/store-links" class="form-grid section-box">@csrf<label>Store platform<select name="platform">@foreach(\App\Models\Marketplace\StoreLink::PLATFORMS as $key=>$name)<option value="{{ $key }}">{{ $name }}</option>@endforeach</select></label><label>Store name<input name="label" maxlength="160"></label><label class="full">Public store URL<input name="url" type="url" placeholder="https://…" required maxlength="1000"></label><button class="button compact">Share storefront</button></form></section>
@endif
