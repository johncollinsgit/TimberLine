<details class="vessel-reference" id="vessel-reference" @if($standaloneReference ?? false) open @endif>
    <summary>16 oz candle jar reference</summary>
    <div id="vessel-reference-details" tabindex="-1">
        <figure class="vessel-figure">
            <div class="vessel-plate">
                <img alt="Watercolor illustration of the filled River Birch candle in its clear mason jar with a black lid." src="{{ $orderImages['vessel'] ?? asset('images/operations-display/river-birch-16oz.webp') }}" width="700" height="933">
                <span class="measure-height" aria-hidden="true"><b>≈ 5.5 in</b></span>
                <span class="measure-width" aria-hidden="true"><b>≈ 3 in</b></span>
            </div>
            <figcaption>River Birch · Finished 16 oz candle</figcaption>
        </figure>
        <div class="vessel-copy">
        <dl>
            <div><dt>Finished candle</dt><dd>{{ $vesselSpec['finished'] }}.<small>{{ $vesselSpec['finished_source'] }}</small></dd></div>
            <div><dt>Bare glass</dt><dd>{{ $vesselSpec['glass'] }}.<small>{{ $vesselSpec['supplier'] }} · {{ $vesselSpec['item'] }}. {{ $vesselSpec['purchase_source'] }}</small></dd></div>
            <div><dt>Case of 12 empty jars</dt><dd>{{ $vesselSpec['case'] }}.<small>Supplier carton for incoming glass.</small></dd></div>
            <div><dt>Outgoing parcel</dt><dd>Measure the outside length, width and height of the sealed parcel and weigh it with the protective packing in place.</dd></div>
        </dl>
        <a href="{{ $vesselSpec['product_url'] }}" target="_blank" rel="noopener noreferrer">Fillmore Container specifications ↗</a>
        </div>
    </div>
</details>
<style>
    .vessel-reference { margin-top:13px; border:1px solid #ccd1c1; border-radius:8px; background:#fffdf6; color:#213c31; padding:10px 15px; font-size:14px; }
    .vessel-reference summary { cursor:pointer; font-weight:650; }
    #vessel-reference-details { display:grid; grid-template-columns:minmax(145px,215px) minmax(0,1fr); align-items:center; gap:14px 20px; margin-top:10px; }
    .vessel-figure { width:100%; margin:0; max-width:240px; }
    .vessel-plate { position:relative; width:100%; color:#33402f; border:1px solid #d2c8af; background:#f8e8c5; border-radius:4px; overflow:hidden; }
    .vessel-plate img { display:block; width:100%; height:auto; }
    .vessel-figure figcaption { color:#53645a; font-weight:600; text-align:center; font-size:12px; margin:5px 0 0; }
    .measure-height,.measure-width { position:absolute; display:flex; align-items:center; justify-content:center; font:650 11px/1.1 Arial,sans-serif; }
    .measure-height { inset:8.4% 9% 8.8% auto; width:6px; border-block:1px solid #535f4b; background:linear-gradient(90deg,transparent calc(50% - .5px),#535f4b 50%,transparent calc(50% + 1px)); }
    .measure-width { inset:auto 22.5% 4.7% 21.5%; height:6px; border-inline:1px solid #535f4b; background:linear-gradient(0deg,transparent calc(50% - .5px),#535f4b 50%,transparent calc(50% + 1px)); }
    .measure-width b,.measure-height b { white-space:nowrap; padding:1px 3px; background:#fbebc9; font-weight:650; }
    .measure-height b { writing-mode:vertical-rl; }
    .vessel-reference dl { margin:10px 0; }
    .vessel-reference dl > div { display:grid; grid-template-columns:minmax(120px, .45fr) minmax(0,1fr); gap:6px 14px; border-top:1px solid #d5d9ca; padding:8px 0; }
    .vessel-reference dt { font-weight:650; } .vessel-reference dd { margin:0; }
    .vessel-reference a { color:#244d3a; text-decoration:underline; text-underline-offset:.18em; }
    .vessel-reference small { display:block; color:#53645a; font-size:12px; margin-top:2px; }
    @media(max-width:540px) { #vessel-reference-details { grid-template-columns:1fr; gap:2px; } .vessel-figure { max-width:166px; margin-inline:auto; } .vessel-reference dl > div { grid-template-columns:1fr; gap:2px; } }
    @media print { body:not(.standalone-vessel) .vessel-reference,.vessel-link { display:none!important; } }
</style>
<script>
    document.querySelectorAll('a[href="#vessel-reference-details"]').forEach(link => {
        link.addEventListener('click', () => { document.getElementById('vessel-reference').open = true; });
    });
</script>
