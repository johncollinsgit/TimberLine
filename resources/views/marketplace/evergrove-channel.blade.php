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
        :root{font:1rem/1.48 system-ui,sans-serif;color:#243c33;background:#f6f6f2;--green:#153b2d}
        *{box-sizing:border-box;min-width:0}
        body{margin:0;padding:clamp(12px,3vw,32px);overflow-wrap:anywhere}
        main{max-width:850px;margin:auto}
        main:has(#start),main:has(#connect){max-width:560px}
        [hidden],:empty#result{display:none!important}
        .account,s-section:not(:defined){display:block;padding:clamp(16px,3vw,26px);background:white;border:1px solid #d9e1db;border-radius:16px;box-shadow:0 2px 4px #19352b08}
        header,.measure,footer{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}
        header{padding-bottom:18px;border-bottom:1px solid #e4eae6}
        img{max-width:100%;height:auto}
        .status{font-size:13px;font-weight:650;background:#e8f2e9;color:#185339;border-radius:30px;padding:6px 12px}
        h1,h2,p{margin:0}
        h1{font:700 clamp(25px,4vw,34px)/1.12 Georgia,serif;color:var(--green)}
        h2{font:700 22px/1.2 Georgia,serif;color:var(--green);margin-bottom:14px}
        p{margin:12px 0 18px;color:#465e54}
        .identity{margin:18px 0 14px}
        .domain{margin:4px 0 0;font-size:14px}
        s-banner:not(:defined),#result{display:block;border-radius:10px;background:#fdf3dc;padding:12px;font-size:14px;margin:12px 0}
        s-banner[tone=info]:not(:defined){background:#eef4f9}
        .cards{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-top:16px}
        s-section{display:block}
        .content{padding:4px;font-size:15px}
        .content a{font-size:15px}
        .content p{margin:14px 0 18px}
        @media(min-width:760px){.content p{min-height:6em}.content .measure:last-of-type{margin-bottom:0}}
        @media(max-width:660px){footer details{flex-basis:100%}footer summary{justify-content:center;border-top:1px solid #d9e1db}}
        .measure{font-size:15px;padding:10px 0;border-bottom:1px solid #e5eae6}
        .measure strong{font-size:17px;color:var(--green)}
        a,button,summary{font:inherit;font-weight:600;color:#20513d;cursor:pointer;text-underline-offset:3px;display:flex;align-items:center;min-height:46px}
        .primary,.secondary,button,.quiet{width:100%;justify-content:center;border-radius:10px;padding:12px 14px;text-align:center;font-weight:650}
        .primary,button{background:var(--green);color:#fff;text-decoration:none;border:none}
        .secondary{border:1px solid #88a597;text-decoration:none}
        .quiet,footer,.fees{font-size:14px}
        .fees{padding:0 8px;margin:16px 0 2px}
        footer{margin-top:8px;justify-content:center;gap:2px 24px}
        footer details[open]{width:100%;background:white;border-radius:12px;padding:10px 18px}
        :focus-visible{outline:3px solid #14795d;outline-offset:3px}
        .primary:hover,button:hover{background:#245440}
        button:disabled{opacity:.72;cursor:wait}
        @media(max-width:660px){.cards{grid-template-columns:1fr}header img{width:144px}.status{font-size:12px}footer{gap:0 14px}}
        @media(max-width:370px){header img{width:126px}.status{padding:5px 8px}header{gap:8px}}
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
    async function post(url) {
        const token = await window.shopify.idToken();
        const response = await fetch(url, {
            method:'POST', headers:{Authorization: 'Bearer ' + token, Accept:'application/json'},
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
            link.href = result.url;
            link.hidden = false;
            start.hidden = true;
            setTimeout(() => {
                link.hidden = true;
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
    async function readCount() {
        const number = byId('published');
        if (!number) return;
        byId('publish-error').hidden = true;
        number.textContent = 'Checking…';
        try {
            const result = await post(@js(route('evergrove-market-channel.publication', [], false)));
            number.textContent = result.count + (result.exact ? '' : '+');
        } catch {
            number.textContent = 'Unavailable';
            byId('publish-error').hidden = false;
        }
    }
    function loadCatalog() {
        byId('refresh')?.addEventListener('click', readCount);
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
