@php
    $providers = $rateProviders;
    $parcel = $rateBoard['parcel'] ?? [];
    $rows = $rateBoard['rows'] ?? [];
    $groupByQuote = [];
    foreach ($rateGroups as $group) {
        foreach ($group['rows'] as $offer) {
            $groupByQuote[$offer['provider']][$offer['service']] = $group['key'];
        }
    }
    $formKey = $rateBoard['form_key'] ?? '';
    $form = $preview ? [] : session('postage_form', []);
    $sameForm = $formKey !== '' && ($form['key'] ?? null) === $formKey;
    $postageErrors = $sameForm && isset($errors) ? $errors->getBag('postage') : null;
    $field = static fn ($key, $default = '') => $sameForm ? ($form['input'][$key] ?? $default) : $default;
    $safeValue = static fn ($value) => is_scalar($value) ? (string) $value : '';
    $inputRows = $preview ? [] : $field('rates', []);
    $inputRows = is_array($inputRows) ? array_values(array_slice(array_filter($inputRows, 'is_array'), 0, 12)) : [];
    $afterSave = !$preview && $formKey !== '' && session('show_postage') === $formKey;
    $opened = !$preview && $postageErrors?->any();
@endphp
<details id="postage" class="postage panel" @if($afterSave) data-after-save @endif @if($opened) open @endif>
    <summary>
        <span>Compare postage</span>
        <span class="rate-summary">Sources and parcel details</span>
    </summary>
    <div class="rate-body">
        @if($rows)
            <p class="rate-context">
                {{ $parcel['length'] }} × {{ $parcel['width'] }} × {{ $parcel['height'] }} in · {{ $parcel['weight_lb'] }} lb · {{ $parcel['ship_date'] }}
                @if($recordedRates) · Recorded estimates{{ $recordedDate ? ' · '.$recordedDate : '' }} @endif
            </p>
            <ul class="postage-list" aria-label="Postage options, lowest quote first">
                @foreach($rows as $quote)
                    <li data-source="{{ $quote['provider'] }}" data-provider-label="{{ $providers[$quote['provider']] ?? $quote['provider'] }}" data-service-group="{{ $quote['group_key'] ?? $groupByQuote[$quote['provider']][$quote['service']] ?? '' }}" data-total="{{ $quote['total_cents'] }}" @if(!empty($quote['expires_at'])) data-expires="{{ $quote['expires_at'] }}" @endif>
                        <div><strong>{{ $quote['service'] }}</strong>
                            <small>{{ $providers[$quote['provider']] ?? $quote['provider'] }} · {{ $quote['provider'] === 'easypost' ? (($quote['account_scope'] ?? $rateBoard['easy_scope'] ?? '') === 'platform' ? ($quote['account_label'] ?? $rateBoard['easy_account_label'] ?? 'Evergrove').' account estimate' : 'Workspace account quote') : ($recordedRates ? 'Recorded estimate' : 'Provider estimate entered by staff') }}
                                @if($quote['provider'] !== 'easypost' && !empty($quote['account_label'])) · {{ $quote['account_label'] }} @endif
                                @if(!empty($quote['eta_date'])) · Est. arrival {{ $quote['eta_date'] }} @endif
                                @if($quote['days'] ?? null) · Est. {{ $quote['days'] }} {{ (int)$quote['days'] === 1 ? 'day' : 'days' }} @endif
                                @if(!empty($quote['checked_at'])) · <time datetime="{{ $quote['checked_at'] }}" data-rate-time>{{ $quote['checked_at'] }}</time>@endif
                                @if(!empty($quote['source_service']) && $quote['source_service'] !== $quote['service']) · {{ $quote['source_service'] }} @endif
                            </small>
                        </div>
                        <div class="rate-money"><strong>{{ '$'.number_format($quote['total_cents'] / 100, 2) }}</strong>
                            @if(($quote['fees_cents'] ?? 0) > 0)<small>Includes {{ '$'.number_format($quote['fees_cents'] / 100, 2) }} in fees</small>@endif
                        </div>
                    </li>
                @endforeach
            </ul>
            <p class="rate-help" data-expiry-notice role="status" hidden></p>
            <p class="rate-help">USD postage and known fees for the same US parcel, without added insurance or signature. Final carrier adjustments and payment-method fees can change the cost.</p>
        @endif
        @if(!empty($rateBoard['note']))<p class="rate-help" role="status">{{ $rateBoard['note'] }}</p>@endif
        <div class="rate-sources" aria-label="Quote sources">
            @foreach($providers as $key => $provider)
                @php($state = $rateBoard['sources'][$key] ?? 'unquoted')
                <span data-status-for="{{ $key }}">{{ $provider }} · <span>{{ ['ready' => $recordedRates ? 'Recorded' : 'Current', 'partial' => 'Some services available', 'unavailable' => 'Unavailable', 'checking' => 'Checking', 'unquoted' => 'No quote'][$state] ?? 'No quote' }}</span></span>
            @endforeach
        </div>
        @unless($preview)
            @if($postageErrors?->any())
                <ul role="alert" class="rate-errors">@foreach($postageErrors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            @endif
            <form method="post" action="{{ $rateBoard['submit_url'] }}" class="quote-form">
                @csrf
                <fieldset><legend>Packed parcel</legend>
                    <div class="rate-fields">
                        @foreach(['length' => 'Length (in)', 'width' => 'Width (in)', 'height' => 'Height (in)', 'weight_lb' => 'Weight (lb)'] as $key => $label)
                            <label>{{ $label }}<input required name="{{ $key }}" type="number" inputmode="decimal" min="{{ $key === 'weight_lb' ? '0.001' : '0.01' }}" step="{{ $key === 'weight_lb' ? '0.001' : '0.01' }}" max="150" value="{{ $safeValue($field($key, $parcel[$key] ?? '')) }}"></label>
                        @endforeach
                        @foreach(['from_zip' => 'Origin ZIP', 'to_zip' => 'Destination ZIP'] as $key => $label)
                            <label>{{ $label }}<input required name="{{ $key }}" inputmode="numeric" maxlength="5" pattern="[0-9]{5}" value="{{ $safeValue($field($key, $parcel[$key] ?? '')) }}"></label>
                        @endforeach
                        <label>Ship date<input name="ship_date" type="date" required min="{{ now()->toDateString() }}" value="{{ $safeValue($field('ship_date', $recordedRates ? now()->toDateString() : ($parcel['ship_date'] ?? now()->toDateString()))) }}"></label>
                        <label>Delivery address<select name="delivery_type">
                            @foreach(['unspecified' => 'Unspecified', 'residential' => 'Residential', 'business' => 'Business'] as $key => $label)
                                <option value="{{ $key }}" @selected($field('delivery_type', $parcel['delivery_type'] ?? '') === $key)>{{ $label }}</option>
                            @endforeach
                        </select></label>
                    </div>
                </fieldset>
                <fieldset><legend>Quote source</legend>
                    <label class="rate-provider"><span class="sr-only">Quote source</span><select name="provider" id="rate-provider">
                        @foreach($providers as $key => $label)
                            <option value="{{ $key }}" @selected($field('provider', $rateBoard['easy_ready'] ? 'easypost' : 'shopify') === $key) @disabled($key === 'easypost' && !$rateBoard['easy_ready'])>{{ $label }}{{ $key === 'easypost' && !$rateBoard['easy_ready'] ? ' · Setup needed' : '' }}</option>
                        @endforeach
                    </select></label>
                    @if(!$rateBoard['easy_ready'])
                        <p class="rate-help">Connect a production EasyPost account to request this workspace’s rates.@if(!empty($rateBoard['setup_url'])) <a href="{{ $rateBoard['setup_url'] }}">Open account setup</a>.@else Ask a workspace manager to open Settings → Integrations → EasyPost shipping account.@endif</p>
                    @endif
                    <fieldset id="hosted-rates"><legend class="sr-only">Provider estimates</legend>
                        <p class="rate-help">Enter fresh estimates from the provider for the parcel above. Saving replaces the previous estimates from that source.</p>
                        @foreach(($inputRows ?: [[]]) as $i => $row)
                            <div class="quote-row">
                                <label>Carrier and service<input name="rates[{{ $i }}][service]" list="carrier-services" required maxlength="90" placeholder="USPS Ground Advantage" value="{{ $safeValue($row['service'] ?? '') }}"></label>
                                <label>Postage ($)<input name="rates[{{ $i }}][postage]" type="number" inputmode="decimal" min="0" max="99999.99" step=".01" required value="{{ $safeValue($row['postage'] ?? '') }}"></label>
                                <label>Fees ($)<input name="rates[{{ $i }}][fees]" type="number" inputmode="decimal" min="0" max="99999.99" step=".01" placeholder="Optional" value="{{ $safeValue($row['fees'] ?? '') }}"></label>
                                <button type="button" class="text-btn remove-rate" aria-label="Remove service">Remove</button>
                            </div>
                        @endforeach
                        <datalist id="carrier-services">@foreach(['USPS Ground Advantage Cubic','USPS Ground Advantage','USPS Priority Mail Cubic','USPS Priority Mail','UPS Ground','UPS Ground Saver','FedEx Ground','FedEx Home Delivery'] as $service)<option>{{ $service }}</option>@endforeach</datalist>
                        <button type="button" id="add-rate" class="text-btn">Add another service</button>
                    </fieldset>
                </fieldset>
                <button class="button" id="pull-rates" type="submit">Compare rates</button>
            </form>
        @endunless
    </div>
</details>
<script>
(() => {
    const panel = document.getElementById('postage');
    document.querySelector('[data-open-comparison]')?.addEventListener('click', () => { panel.open = true; });
    if (panel.hasAttribute('data-after-save') && location.hash === '#postage') {
        history.replaceState(history.state, '', '#rate-winners-title');
        document.getElementById('rate-winners-title')?.focus();
    } else if (location.hash === '#postage') {
        panel.open = true;
    }
    panel.querySelectorAll('[data-rate-time]').forEach(node => {
        const date = new Date(node.dateTime);
        if (Number.isFinite(date.getTime())) {
            node.textContent = date.toLocaleString([], {month:'short', day:'numeric', hour:'numeric', minute:'2-digit'});
        }
    });
    const quotes = Array.from(panel.querySelectorAll('[data-service-group]'));
    const winnerBox = document.querySelector('.rate-winners');
    const expiryTimes = quotes.flatMap(quote => {
        const expiry = Date.parse(quote.dataset.expires);
        return Number.isFinite(expiry) ? [expiry] : [];
    });
    if (winnerBox && expiryTimes.length) {
        let timer;
        const checkExpiry = () => {
            clearTimeout(timer);
            const now = Date.now();
            const active = quotes.filter(quote => {
                const expiry = Date.parse(quote.dataset.expires);
                quote.hidden = Number.isFinite(expiry) && expiry <= now;
                return !quote.hidden;
            });
            if (active.length !== quotes.length) {
                const notice = panel.querySelector('[data-expiry-notice]');
                notice.hidden = false;
                notice.textContent = active.length ? 'Some quotes expired. Refresh those sources for current prices.' : 'All quotes expired. Refresh the sources for current prices.';
                panel.querySelectorAll('[data-status-for]').forEach(source => {
                    const matches = quote => quote.dataset.source === source.dataset.statusFor;
                    if (quotes.some(matches) && !active.some(matches)) source.querySelector('span').textContent = 'Expired';
                });
                const ranked = [];
                const winners = winnerBox.querySelectorAll('[data-winning-group]');
                winners.forEach(winner => {
                    const offers = active.filter(quote => quote.dataset.serviceGroup === winner.dataset.winningGroup);
                    winner.hidden = !offers.length;
                    if (!offers.length) return;
                    const price = Math.min(...offers.map(quote => Number(quote.dataset.total)));
                    const tied = [...new Set(offers.filter(quote => Number(quote.dataset.total) === price).map(quote => quote.dataset.providerLabel))];
                    const sources = new Set(offers.map(quote => quote.dataset.source));
                    ranked.push({winner, price});
                    winner.querySelector('.winner-price').textContent = '$' + (price / 100).toFixed(2);
                    winner.querySelector('.winner-source').textContent = tied.join(' and ') + (tied.length > 1 ? ' · Tied' : (sources.size === 1 ? ' · Only source' : ''));
                });
                ranked.sort((a, b) => a.price - b.price || a.winner.querySelector('.winner-service').textContent.localeCompare(b.winner.querySelector('.winner-service').textContent));
                const first = winnerBox.querySelector('[data-winner-list=primary]');
                const extras = winnerBox.querySelector('[data-winner-list=extra]');
                ranked.forEach(({winner}, index) => (index < 3 ? first : extras).append(winner));
                const more = winnerBox.querySelector('.more-winners');
                const remaining = Math.max(0, ranked.length - 3);
                more.hidden = remaining === 0;
                more.querySelector('[data-extra-count]').textContent = remaining + ' more ' + (remaining === 1 ? 'service' : 'services');
                const empty = winnerBox.querySelector('.winner-empty');
                empty.hidden = !!active.length;
                empty.textContent = 'All quotes expired. Refresh the sources for current prices.';
            }
            const next = Math.min(...expiryTimes.filter(expiry => expiry > now));
            if (Number.isFinite(next)) timer = setTimeout(checkExpiry, Math.max(next - now + 25, 25));
        };
        checkExpiry();
        window.addEventListener('pageshow', checkExpiry);
        document.addEventListener('visibilitychange', () => { if (!document.hidden) checkExpiry(); });
    }
    const provider = panel.querySelector('#rate-provider');
    if (!provider) return;
    const hosted = panel.querySelector('#hosted-rates'), submit = panel.querySelector('#pull-rates');
    const add = panel.querySelector('#add-rate');
    const rows = () => Array.from(hosted.querySelectorAll('.quote-row'));
    const refresh = () => {
        const automatic = provider.value === 'easypost';
        hosted.disabled = hosted.hidden = automatic;
        submit.textContent = automatic ? 'Get EasyPost rates' : 'Save and compare';
        const all = rows();
        add.disabled = all.length >= 12;
        all.forEach((row, index) => {
            row.querySelector('.remove-rate').hidden = all.length === 1;
            row.querySelectorAll('input').forEach(input => { input.name = input.name.replace(/rates\[\d+\]/, 'rates[' + index + ']'); });
        });
    };
    provider.addEventListener('change', refresh);
    add.addEventListener('click', () => {
        if (rows().length >= 12) return;
        const copy = rows()[0].cloneNode(true);
        copy.querySelectorAll('input').forEach(input => { input.value = ''; });
        rows().at(-1).after(copy); refresh(); copy.querySelector('input').focus();
    });
    hosted.addEventListener('click', event => {
        if (event.target.matches('.remove-rate') && rows().length > 1) {
            event.target.closest('.quote-row').remove(); refresh(); add.focus();
        }
    });
    refresh();
})();
</script>
