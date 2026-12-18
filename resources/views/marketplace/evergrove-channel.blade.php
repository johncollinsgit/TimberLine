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
        header,.measure,footer{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}
        header{padding-bottom:18px;border-bottom:1px solid #e4eae6}
        img{max-width:100%;height:auto}
        h1,h2,p{margin:0}
        h1{font-size:1.45rem}
        h2{font-size:1.05rem}
        p{margin:8px 0 12px;color:#505050}
        .identity{margin:18px 0 14px}
        .domain{margin:4px 0 0;font-size:14px}
        s-banner:not(:defined),#result{display:block;border-radius:10px;background:#fdf3dc;padding:12px;font-size:14px;margin:12px 0}
        s-banner[tone=info]:not(:defined){background:#eef4f9}
        .annotated{display:grid;grid-template-columns:1fr 2fr;gap:20px}
        aside{padding:12px 4px 0}
        s-section{display:block}
        .content{display:grid;gap:12px}
        .content p,aside p{margin-bottom:0}
        @media(max-width:660px){footer details{flex-basis:100%}footer summary{justify-content:center;border-top:1px solid #d9e1db}}
        .measure{font-size:15px;padding:10px 0;border-bottom:1px solid #e5eae6}
        .measure strong{font-size:17px}
        a,summary{font:inherit;font-weight:600;color:#005bd3;cursor:pointer;text-underline-offset:3px}
        footer a,summary{display:flex;align-items:center;min-height:44px}
        .fees{padding:0 8px;margin:0}
        footer{margin-top:8px;justify-content:center;gap:2px 24px}
        footer details[open]{width:100%;background:white;border-radius:12px;padding:10px 18px}
        :focus-visible{outline:3px solid #14795d;outline-offset:3px}
        @media(max-width:660px){.annotated{grid-template-columns:1fr;gap:10px}header img{width:144px}footer{gap:0 14px}}
        @media(max-width:370px){header img{width:126px}header{gap:8px}}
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
    async function readCount(after = null, offset = 0) {
        const number = byId('published');
        if (!number) return;
        const edit = byId('bulk-edit'), next = byId('next-page'), first = byId('first-page');
        for (const id of ['publish-error','no-products','none-visible']) {
            if (byId(id)) byId(id).hidden = true;
        }
        for (const control of [edit, next, first]) control.parentElement.hidden = true;
        edit.removeAttribute('href');
        number.textContent = 'Checking…';
        try {
            const result = await post(@js(route('evergrove-market-channel.publication', [], false)), {after});
            number.textContent = result.count + (result.exact ? '' : '+');
            byId('no-products').hidden = result.count > 0;
            if (byId('none-visible')) byId('none-visible').hidden = result.count === 0;
            if (result.editor) {
                edit.setAttribute('href', result.editor);
                edit.textContent = 'Bulk edit published products' + (after || result.next ? ' (' + (offset + 1) + '–' + (offset + result.size) + ')' : '');
                edit.parentElement.hidden = false;
            }
            next.parentElement.hidden = !result.next;
            first.parentElement.hidden = !after;
            next.onclick = () => readCount(result.next, offset + result.size);
        } catch {
            number.textContent = 'Unavailable';
            byId('publish-error').hidden = false;
        }
    }
    function loadCatalog() {
        byId('refresh')?.addEventListener('click', () => readCount());
        byId('first-page')?.addEventListener('click', () => readCount());
        readCount();
    }
    if (byId('start')) {
        byId('start').addEventListener('click', prepareLink);
        prepareLink();
    }
    loadCatalog();
    byId('connect')?.addEventListener('click', async event => {
        const button = event.currentTarget;
        button.disabled = true;
        button.textContent = 'Connecting…';
        message.textContent = '';
        try {
            const result = await post(@js(route('evergrove-market-channel.connect', [], false)));
            if (!result.connected || !result.panel) throw new Error();
            byId('panel').innerHTML = result.panel;
            document.querySelector('h1').focus();
            loadCatalog();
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
