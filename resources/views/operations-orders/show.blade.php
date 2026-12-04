@php
    $preview = $isPreview ?? false;
    $team = $order['team'] ?? 'Everbranch';
    $number = ltrim((string) $order['number'], '#');
    $lines = $order['lines'] ?? [];
    $shipping = $order['shipping'] ?? [];
    $documents = array_values($shipping['labels'] ?? []);
    $primary = $documents[0] ?? $shipping['action'] ?? null;
    $secondary = array_slice($documents, 1);
    if ($documents && !empty($shipping['action']) && ($shipping['action']['url'] ?? '') !== ($primary['url'] ?? '')) {
        $secondary[] = $shipping['action'];
    }
    $parcelOrder = ($shipping['mode'] ?? null) === 'parcel';
    $rateProviders = ['easypost' => 'EasyPost', 'shopify' => 'Shopify', 'pirate_ship' => 'Pirate Ship'];
    $rateGroups = $rateBoard['service_groups'] ?? [];
    $recordedRates = (bool) ($rateBoard['recorded'] ?? $preview);
    $recordedDate = !empty($rateBoard['recorded_at']) ? \Illuminate\Support\Carbon::parse($rateBoard['recorded_at'])->format('M j, Y') : null;
    $handoffLabel = $primary['label'] ?? '';
    if ($documents && str_starts_with($handoffLabel, 'Open original')) {
        $handoffLabel = 'Reprint original 4 × 6 label';
    } elseif ($parcelOrder && !$documents && ($order['source'] ?? '') === 'Shopify') {
        $handoffLabel = !empty($shipping['tracking']) || ($shipping['status'] ?? '') === 'Fulfilled'
            ? 'Find original label in Shopify' : 'Review label in Shopify';
    }
    $mountains = $orderImages['background'] ?? asset('images/operations-display/mountains.webp');
    $packingArt = $orderImages['packing'] ?? asset('images/operations-display/packing-bench.webp');
    $date = $order['date'] ?? null;
    if ($date && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $date)) {
        $date = \Illuminate\Support\Carbon::parse($date)->format('M j, Y');
    }
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>Order #{{ $number }} · {{ $team }}</title>
    @if($preview)
        <style>{!! file_get_contents(public_path('css/everbranch-search.css')) !!}</style>
    @else
        <link rel="stylesheet" href="{{ asset('css/everbranch-search.css') }}">
    @endif
    @include('operations-orders.styles')
</head>
<body>
<main class="page">
    <header class="top">
        <div class="brand"><strong>{{ $team }}</strong><span>Shipping desk</span></div>
        <div id="packing-search" class="packing-search" data-order="{{ $number }}" data-source="{{ $order['source'] }}" data-status="{{ $order['status'] ?? '' }}"
             data-user="{{ $searchContext['user'] ?? '' }}" data-tenant="{{ $searchContext['tenant'] ?? '' }}"
             data-slug="{{ $searchContext['slug'] ?? '' }}" data-endpoint="{{ $searchContext['endpoint'] ?? '' }}"></div>
        @if($preview)
            <button class="text-btn nav-link" type="button" data-dialog="orders-dialog" aria-label="Orders">Orders</button>
        @elseif(!empty($order['index_url']))
            <a class="nav-link" href="{{ $order['index_url'] }}" aria-label="Orders">Orders</a>
        @endif
    </header>
    <section class="hero" aria-labelledby="order-title">
        <img class="hero-art" aria-hidden="true" alt="" src="{{ $mountains }}">
        <h1 id="order-title">Order #{{ $number }}</h1>
        <p class="hero-meta">
            @foreach(array_filter([$order['source'] ?? null, $order['status'] ?? null, $date]) as $meta)<span>{{ $meta }}</span>@endforeach
        </p>
    </section>
    <div class="order-grid">
        <aside class="panel ship" aria-labelledby="ship-title">
            <img class="ship-art" alt="" src="{{ $packingArt }}">
            <div class="ship-body">
                <h2 id="ship-title">{{ $parcelOrder ? '4 × 6 shipping label' : (($shipping['mode'] ?? null) === 'freight' ? 'Freight' : 'Shipping') }}</h2>
                @if(!empty($shipping['status']))<p class="ship-status">{{ $shipping['status'] }}</p>@endif
                @if(!empty($shipping['note']))<p class="ship-note">{{ $shipping['note'] }}</p>@endif
                @if(!$preview && !empty($shipping['tracking']))
                    <details class="tracking-box"><summary>Tracking number</summary><p>{{ $shipping['tracking'] }}</p></details>
                @endif
                @if($primary)
                    @if($preview)<button type="button" class="button" data-dialog="shipping-dialog">{{ $handoffLabel }} <span aria-hidden="true">↗</span></button>
                    @else<a class="button" href="{{ $primary['url'] }}">{{ $handoffLabel }} <span aria-hidden="true">↗</span></a>@endif
                @endif
                @if(isset($rateBoard))
                    @include('operations-orders.rate-winners')
                @endif
                @if($secondary)
                    <div class="ship-links">
                        @foreach($secondary as $link)
                            @if($preview)<button type="button" class="text-btn" data-dialog="shipping-dialog">{{ $link['label'] }}</button>
                            @else<a class="text-btn" href="{{ $link['url'] }}">{{ $link['label'] }}</a>@endif
                        @endforeach
                    </div>
                @endif
                @if($preview && !empty($calibrationPdf))
                    <button type="button" class="text-btn" data-dialog="printer-dialog">Test the 4 × 6 printer</button>
                @elseif(!$preview && !empty($shipping['test_url']))
                    <a class="text-btn" href="{{ $shipping['test_url'] }}" target="_blank" rel="noopener noreferrer">Open 4 × 6 no-postage test</a>
                @endif
            </div>
        </aside>
        <section class="panel items-panel" aria-labelledby="items-title">
            <div class="items-head">
                <h2 id="items-title">Packing list</h2>
                @if($lines)<span class="line-count">{{ count($lines) }} order {{ count($lines) === 1 ? 'line' : 'lines' }}</span>@endif
            </div>
            @if($lines)
                <div class="column-head" aria-hidden="true"><span>Item &amp; selections</span><span>Qty</span></div>
                @include('operations-orders.items', ['items' => $lines, 'vesselSpec' => $order['vessel_spec'] ?? null])
            @endif
            @if($order['lines_note'] ?? null)<p class="notice">{{ $order['lines_note'] }}</p>
            @elseif(!$lines)<p class="notice">Open the source order to confirm the purchased items.</p>@endif
            <div class="actions">
                @if($lines)
                    <button class="text-btn" type="button" data-dialog="slip-dialog">View packing slip</button>
                @endif
                @if(!empty($order['source_url']) && ($order['source_url'] !== ($primary['url'] ?? null) || !$lines))
                    @if($preview)<button class="text-btn" type="button" data-dialog="shipping-dialog">View source order</button>
                    @else<a class="text-btn" href="{{ $order['source_url'] }}">View source order</a>@endif
                @endif
            </div>
        </section>
    </div>
    @if(isset($rateBoard)) @include('operations-orders.rates') @endif
    @if(!empty($order['vessel_spec']))
        @include('operations-orders.vessel-reference', ['vesselSpec' => $order['vessel_spec']])
    @endif
    @if(!empty($order['planning_lines']))
        <details class="support panel"><summary>Production planning lines</summary>
            <p class="quiet">These quantities describe production work. Use the packing list to check the purchased items.</p>
            @include('operations-orders.items', ['items' => $order['planning_lines']])
        </details>
    @endif
    @if($preview)<p class="preview-foot">Offline preview · Order details verified December 4, 2026. Customer information is private.</p>@endif
</main>
@if($lines)
    <dialog id="slip-dialog" aria-labelledby="slip-title">
        <div class="dialog-head"><h2 id="slip-title">Packing slip</h2><button class="close" type="button" data-close aria-label="Close packing slip">×</button></div>
        <div class="dialog-body">
            <p class="doc-meta">{{ $team }} · Order #{{ $number }}</p>
            @include('operations-orders.items', ['items' => $lines])
            @if($order['lines_note'] ?? null)<p class="slip-note">{{ $order['lines_note'] }}</p>@endif
            @if($preview)<p class="slip-note">Packing slip preview. Carrier labels open in the shipping system.</p>
            @else<button class="button" type="button" id="print-slip">Print packing slip</button>@endif
        </div>
    </dialog>
@endif
@if($preview)
    @if(!empty($calibrationPdf))
        <dialog id="printer-dialog" aria-labelledby="printer-title">
            <div class="dialog-head"><h2 id="printer-title">4 × 6 printer test</h2><button class="close" type="button" data-close aria-label="Close printer test">×</button></div>
            <div class="dialog-body">
                <p class="doc-meta">Calibration sheet · No postage</p>
                <p>Open the test PDF and choose Print. Select the DYMO LabelWriter 4XL, 4 × 6 stock, and print at actual size.</p>
                <p class="quiet">The shared printer was discovered as <strong>ImmaGoof2 @ Modern’s iMac</strong>. Check that it appears in your print dialog.</p>
                <a id="open-test" class="button" target="_blank" rel="noopener noreferrer">Open test PDF</a>
                <a id="save-test" class="text-btn" download="Everbranch-4x6-calibration.pdf">Save test PDF</a>
                <p id="test-note" class="quiet" role="status"></p>
            </div>
        </dialog>
        <script type="application/json" id="calibration-pdf">{!! json_encode($calibrationPdf, JSON_HEX_TAG | JSON_THROW_ON_ERROR) !!}</script>
    @endif
    <dialog id="orders-dialog" aria-labelledby="queue-title">
        <div class="dialog-head"><h2 id="queue-title">Orders</h2><button class="close" type="button" data-close aria-label="Close orders">×</button></div>
        <div class="dialog-body">
            <p class="quiet">{{ $order['source'] }} · {{ $order['status'] }}</p><button class="button" type="button" data-close>Open order #{{ $number }}</button>
            @if(!empty($order['create_url']))<a class="text-btn" target="_blank" rel="noopener noreferrer" href="{{ $order['create_url'] }}">Create Shopify draft ↗</a>@endif
        </div>
    </dialog>
    <dialog id="shipping-dialog" aria-labelledby="source-title">
        <div class="dialog-head"><h2 id="source-title">Shipping in {{ $order['source'] }}</h2><button class="close" type="button" data-close aria-label="Close shipping preview">×</button></div>
        <div class="dialog-body">
            <p class="doc-meta">Order #{{ $number }} · {{ $order['status'] }}</p>
            <p>Open the Shopify order and choose <strong>Create shipping label</strong>. Review the package, service and postage in Shopify.</p>
            <p class="quiet">This offline preview ends before postage purchase or printing. A carrier-issued label can be printed after purchase.</p>
            @if(!empty($order['source_url']))
                <a class="button" href="{{ $order['source_url'] }}" target="_blank" rel="noopener noreferrer">Open signed-in Shopify order ↗</a>
            @endif
            <button type="button" class="text-btn" data-close>Back to order</button>
        </div>
    </dialog>
@endif
<script>
    const testDocument = document.getElementById('calibration-pdf');
    if (testDocument) {
        const pdf = Uint8Array.from(atob(JSON.parse(testDocument.textContent)), char => char.charCodeAt(0));
        const href = URL.createObjectURL(new Blob([pdf], { type: 'application/pdf' }));
        const openTest = document.getElementById('open-test');
        openTest.href = href;
        document.getElementById('save-test').href = href;
        openTest.addEventListener('click', () => {
            openTest.textContent = 'Reopen test PDF to reprint';
            document.getElementById('test-note').textContent = 'Use the PDF print control for each copy.';
        });
    }
    document.querySelectorAll('[data-dialog]').forEach(button => {
        button.addEventListener('click', () => document.getElementById(button.dataset.dialog).showModal());
    });
    document.querySelectorAll('[data-close]').forEach(button => {
        button.addEventListener('click', () => button.closest('dialog').close());
    });
    document.getElementById('print-slip')?.addEventListener('click', () => {
        document.getElementById('slip-dialog').close();
        window.print();
    });
</script>
@if($preview)
    <script>{!! file_get_contents(public_path('js/everbranch-search.js')) !!}</script>
    <script>{!! file_get_contents(public_path('js/packing-search.js')) !!}</script>
@else
    <script defer src="{{ asset('js/everbranch-search.js') }}"></script>
    <script defer src="{{ asset('js/packing-search.js') }}?v={{ filemtime(public_path('js/packing-search.js')) }}"></script>
@endif
</body>
</html>
