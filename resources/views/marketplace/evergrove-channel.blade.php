<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="shopify-api-key" content="{{ $clientId }}">
    <script src="https://cdn.shopify.com/shopifycloud/app-bridge.js"></script>
    <script src="https://cdn.shopify.com/shopifycloud/polaris-2.js"></script>
    <title>Markets &amp; Makers</title>
    <style>
        :root{font:14px/1.45 system-ui,sans-serif;color:#303030;background:#f1f1f1}
        *{box-sizing:border-box;min-width:0}
        body{margin:0;padding:clamp(12px,3vw,32px);overflow-wrap:anywhere}
        main{max-width:920px;margin:auto}
        #panel{display:grid;gap:16px}
        main:has(#start),main:has(#connect){max-width:560px}
        [hidden],:empty#result{display:none!important}
        s-section:not(:defined){display:block;padding:16px;background:white;border:1px solid #dedede;border-radius:12px}
        .measure{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}
        h1,h2,p{margin:0}
        h1{font-size:1.45rem}
        h2{font-size:1.05rem}
        p{margin:8px 0 12px;color:#505050}
        .identity{margin:18px 0 14px}
        .domain{margin:4px 0 0;font-size:14px}
        s-banner:not(:defined),#result{display:block;border-radius:10px;background:#fdf3dc;padding:12px;font-size:14px;margin:12px 0}
        s-banner[tone=info]:not(:defined){background:#eef4f9}
        s-section,s-query-container{display:block}
        s-grid:not(:defined){display:grid;gap:16px}
        .content{display:grid;grid-template-columns:minmax(0,1fr);gap:12px}
        .content p{margin-bottom:0}
        .measure{font-size:15px;padding:10px 0;border-bottom:1px solid #e5eae6}
        .measure strong{font-size:17px}
        #published-products{list-style:none;margin:0;padding:0;max-height:260px;overflow-y:auto}
        #published-products li{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:4px 12px;padding:9px 3px;border-bottom:1px solid #e5eae6}
        #published-products li>span:first-child{flex:1 1 155px;font-weight:550}
        #published-products li>span:last-child{color:#555;font-size:13px}
        a{font:inherit;font-weight:600;color:#005bd3;cursor:pointer;text-underline-offset:3px}
        .fees{padding:0 8px;margin:0}
        :focus-visible{outline:3px solid #14795d;outline-offset:3px}
    </style>
</head>
<body>
<main>
    <div id="panel">@include('marketplace.partials.channel-panel')</div>
    <p id="result" role="status"></p>
</main>
<script>
    const byId = id => document.getElementById(id);
    const message = byId('result');
    async function post(url, data = {}) {
        const token = await window.shopify.idToken();
        const response = await fetch(url, {
            method:'POST', headers:{Authorization: 'Bearer ' + token, Accept:'application/json', 'Content-Type':'application/json'},
            body:JSON.stringify(data),
            signal:AbortSignal.timeout(30000)
        });
        if (!response.ok) throw new Error(String(response.status));
        return response.json();
    }
    // Request an online sign-in only on the owner's click, never during a background channel refresh.
    async function signInOwner(event) {
        const button = event.currentTarget;
        button.disabled = true;
        message.textContent = '';
        try {
            const {url} = await post(@js(route('evergrove-market-channel.sign-in', [], false)));
            const link = byId('maker-login-next');
            link.href = url;
            link.hidden = false;
            button.hidden = true;
            setTimeout(() => {
                link.removeAttribute('href');
                link.hidden = true;
                button.hidden = button.disabled = false;
            }, 110000);
            try { window.open(url, '_top'); } catch { link.focus(); }
        } catch (error) {
            button.disabled = false;
            message.textContent = error.message === '403'
                ? 'Use the store owner’s verified Shopify account, or connect with your Markets & Makers account.'
                : 'Reopen Markets & Makers in Shopify and try signing in again.';
        }
    }
    byId('maker-login')?.addEventListener('click', signInOwner);
    async function prepareLink() {
        const start = byId('start'), link = byId('continue');
        start.disabled = true;
        message.textContent = '';
        try {
            const result = await post(@js(route('evergrove-market-channel.start', [], false)));
            link.setAttribute('href', result.url);
            link.parentElement.hidden = false;
            start.hidden = true;
            setTimeout(() => {
                link.parentElement.hidden = true;
                link.removeAttribute('href');
                start.hidden = start.disabled = false;
                start.textContent = 'Get a fresh link';
            }, 29 * 60 * 1000);
        } catch {
            message.textContent = 'Reopen the channel from Shopify or try again.';
            start.textContent = 'Try again';
            start.disabled = false;
        }
    }
    async function readPublication(after = null, offset = 0) {
        const number = byId('published');
        if (!number) return;
        const products = byId('published-products'), refresh = byId('refresh');
        if (refresh.disabled) return;
        refresh.disabled = true;
        products.hidden = true;
        products.replaceChildren();
        if (byId('public-shop')) byId('public-shop').hidden = true;
        const edit = byId('bulk-edit'), next = byId('next-page'), first = byId('first-page');
        for (const id of ['publish-error','no-products','none-visible','waiting-for-sync']) {
            if (byId(id)) byId(id).hidden = true;
        }
        for (const control of [edit, next, first]) control.parentElement.hidden = true;
        edit.removeAttribute('href');
        number.textContent = 'Checking…';
        byId('shared-count').textContent = 'Checking…';
        try {
            const result = await post(@js(route('evergrove-market-channel.publication', [], false)), {after});
            const labels = {shared:'On maker page', private:'Private', syncing:'Updating options'};
            for (const item of result.products) {
                const row = document.createElement('li'), name = document.createElement('span'), state = document.createElement('span');
                name.textContent = item.title;
                if (item.state === 'shared' && /^[1-9][0-9]*$/.test(item.selection)) {
                    const link = document.createElement('a');
                    link.href = products.dataset.shop + item.selection;
                    link.target = '_blank';
                    link.rel = 'noopener noreferrer';
                    link.textContent = 'View product';
                    link.setAttribute('aria-label', 'View product: ' + item.title);
                    state.append(link);
                } else {
                    state.textContent = labels[item.state];
                }
                row.append(name, state);
                products.append(row);
            }
            products.hidden = !result.products.length;
            products.scrollTop = 0;
            byId('waiting-for-sync').hidden = !result.products.some(item => item.state === 'syncing');
            byId('shared-count').textContent = result.visible;
            if (byId('public-shop')) byId('public-shop').hidden = result.visible === 0;
            number.textContent = result.count + (result.exact ? '' : '+');
            byId('no-products').hidden = result.count > 0;
            byId('none-visible').hidden = result.count === 0 || result.visible > 0;
            if (result.editor) {
                edit.setAttribute('href', result.editor);
                edit.textContent = 'Bulk edit published products' + (after || result.next ? ' (' + (offset + 1) + '–' + (offset + result.size) + ')' : '');
                edit.parentElement.hidden = false;
            }
            next.parentElement.hidden = !result.next;
            first.parentElement.hidden = !after;
            next.onclick = () => readPublication(result.next, offset + result.size);
        } catch {
            number.textContent = 'Unavailable';
            byId('shared-count').textContent = 'Unavailable';
            byId('publish-error').hidden = false;
        } finally {
            refresh.disabled = false;
        }
    }
    function loadCatalog() {
        byId('refresh')?.addEventListener('click', () => readPublication());
        byId('first-page')?.addEventListener('click', () => readPublication());
        readPublication();
    }
    if (byId('start')) {
        byId('start').addEventListener('click', prepareLink);
        prepareLink();
    }
    loadCatalog();
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) readPublication();
    });
    byId('connect')?.addEventListener('click', async event => {
        const button = event.currentTarget;
        button.disabled = true;
        button.textContent = 'Connecting…';
        message.textContent = '';
        try {
            const result = await post(@js(route('evergrove-market-channel.connect', [], false)));
            if (!result.connected || !result.panel) throw new Error();
            byId('panel').innerHTML = result.panel;
            byId('maker-login')?.addEventListener('click', signInOwner);
            document.querySelector('h1').focus();
            loadCatalog();
            const picker = (byId('private-picker') || byId('connected-picker'))?.getAttribute('href');
            if (picker) {
                // Keep the visible button if Shopify Admin blocks top-level navigation.
                try { window.open(picker, '_top'); } catch { (byId('private-picker') || byId('connected-picker')).focus(); }
            }
        } catch (error) {
            button.disabled = false;
            button.textContent = 'Try again';
            if (error.message === '403') {
                message.textContent = 'The request may have expired. Reopen the app with the same Shopify account.';
                const reopen = document.createElement('a');
                reopen.href = @js('https://admin.shopify.com/store/'.Str::before($shop, '.').'/apps/'.$clientId);
                reopen.target = '_top';
                reopen.textContent = 'Reopen Markets & Makers';
                message.appendChild(reopen);
            } else if (error.message === '409') {
                message.textContent = 'Check which maker profile is linked to this store before reconnecting.';
            } else if (error.message === '423') {
                message.textContent = 'Check the channel permissions and confirm that your US market is active in Shopify.';
            } else {
                message.textContent = 'We couldn’t finish connecting. Try again in a moment. If this continues, reopen Markets & Makers from Shopify.';
            }
        }
    });
</script>
</body>
</html>
