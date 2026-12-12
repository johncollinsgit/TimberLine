<div class="clip-shop" data-clip-shop-url="{{ route('marketplace.public.watch.clip-shop', $video->id) }}">
    <a class="clip-shop-row clip-shop-maker" href="{{ route('marketplace.public.maker', ['slug' => $video->maker->slug, 'section' => 'products']) }}#maker-goods">
        @include('marketplace.partials.craft-avatar', ['maker' => $video->maker])
        <span><strong>{{ $video->maker->name }}</strong><small>Visit shop</small></span>
    </a>
    <div data-clip-shop-items aria-live="polite"></div>
</div>

@pushOnce('head', 'clip-shop-styles')
    <style>
        .clip-shop{font:500 14px/1.35 system-ui,sans-serif;text-align:left;color:inherit}
        .clip-shop .clip-shop-row{display:flex;align-items:center;gap:12px;text-align:left;min-height:52px;width:100%;box-sizing:border-box;padding:8px;border:0;border-radius:12px;background:transparent;color:inherit;text-decoration:none;font:inherit;cursor:pointer}
        .clip-shop .clip-shop-row:is(:hover,:focus-visible){background:color-mix(in srgb,currentColor 7%,transparent)}
        .clip-shop .clip-shop-row:after{content:"";width:7px;height:7px;flex:none;margin:0 6px 0 auto;border:solid currentColor;border-width:1.5px 1.5px 0 0;transform:rotate(45deg);opacity:.63}
        .clip-shop .clip-shop-maker{width:calc(100% - 38px);padding-left:4px}
        .clip-shop .clip-shop-row img,.clip-shop .craft-avatar,.clip-shop time{flex:none;width:56px;height:56px;object-fit:cover;border-radius:10px}
        .clip-shop .clip-shop-maker .craft-avatar{display:grid;place-items:center;border-radius:50%}
        .clip-shop .clip-shop-row span{min-width:0;overflow-wrap:anywhere}
        .clip-shop strong,.clip-shop small{display:block;line-height:1.35;letter-spacing:0;font-size:14px;color:inherit}
        .clip-shop small{margin-top:3px;font-weight:450;font-size:12px;opacity:.82}
        .clip-shop time{display:grid;place-content:center;text-align:center;font-size:11px;font-weight:650;text-transform:uppercase;background:#f9ead0;color:#613b21}
        .clip-shop time b{font-size:18px}
        .clip-shop form{margin:0;padding:0}
        .clip-shop h3{font:650 14px/1.3 system-ui,sans-serif;text-transform:none;letter-spacing:0;color:inherit;margin:16px 8px 4px;padding-top:14px;border-top:1px solid color-mix(in srgb,currentColor 14%,transparent)}
    </style>
@endPushOnce
@pushOnce('scripts', 'clip-shop-loader')
    <script type="module">
        for (const shop of document.querySelectorAll('[data-clip-shop-url]')) {
            const sheet = shop.closest('dialog');
            const items = shop.querySelector('[data-clip-shop-items]');
            if (!sheet || !items) continue;
            let request;
            async function refresh() {
                request?.abort();
                items.replaceChildren();
                if (!sheet.open) return;
                const {signal} = request = new AbortController();
                items.textContent = 'Checking products and dates…';
                try {
                    const response = await fetch(shop.dataset.clipShopUrl, {signal, mode:'same-origin', cache:'no-store', headers:{Accept:'application/json'}});
                    if (!response.ok) throw new Error();
                    const {html} = await response.json();
                    if (!signal.aborted) items.innerHTML = html;
                } catch {
                    if (!signal.aborted) items.textContent = 'Products and dates couldn’t load. Reopen to try again.';
                }
            }
            new MutationObserver(refresh).observe(sheet, {attributes:true, attributeFilter:['open']});
            if (sheet.open) refresh();
        }
    </script>
@endPushOnce
