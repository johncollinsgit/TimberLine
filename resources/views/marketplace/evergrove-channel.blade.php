<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="shopify-api-key" content="{{ $clientId }}">
    <script src="https://cdn.shopify.com/shopifycloud/app-bridge.js"></script>
    <title>Markets &amp; Makers</title>
    <style>
        :root { font: 1rem/1.5 system-ui, sans-serif; color: #252623; background: #f6f6f3; }
        body { margin: 0; padding: clamp(1rem, 5vw, 3.5rem); }
        main { max-width: 38rem; margin: 0 auto; padding: clamp(1rem, 5vw, 2rem); background: white; border: 1px solid #d9dbd4; border-radius: 1rem; }
        h1 { font-size: 1.5rem; margin-top: 0; }
        button { font: inherit; font-weight: 600; padding: .55rem 1rem; background: #214e3d; border: 0; border-radius: .5rem; color: white; cursor: pointer; }
        button:focus-visible { outline: 3px solid #287c9e; outline-offset: 3px; }
        button:disabled { opacity: .65; }
        #result:empty { display: none; }
    </style>
</head>
<body>
    <main>
        <img src="/images/marketplace/markets-makers-wordmark.png?v=tent" alt="Markets &amp; Makers" width="166" height="56">
        <h1>Connect your shop</h1>
        @if($state === 'connected')
            <p>Your shop is connected. In Shopify Products, use Publishing to choose products for Markets &amp; Makers. Open Bring your shop in your maker workspace to review which options appear on your page.</p>
        @elseif($state === 'prepared')
            <p>Confirm the connection you started in your maker workspace. Customers can check out through Shopify, and your store handles fulfillment.</p>
        @else
            <p>Connect your Markets &amp; Makers maker profile or create one to share products from Shopify.</p>
        @endif
        @if(!in_array($state, ['prepared', 'connected'], true))
            <button id="start" type="button">Connect my maker profile</button>
            <p><a id="continue" hidden target="_blank" rel="noopener noreferrer">Continue to Markets &amp; Makers</a></p>
        @endif
        @if(in_array($state, ['prepared', 'connected'], true))
            <button id="connect" type="button">{{ $state === 'connected' ? 'Renew connection' : 'Confirm connection' }}</button>
        @endif
        @if(Route::has('marketplace.public.home'))
            <p><a target="_blank" rel="noopener" href="{{ route('marketplace.public.home') }}">Open Markets &amp; Makers</a></p>
        @endif
        <p id="result" role="status"></p>
    </main>
    <script>
        const button = document.getElementById('connect');
        const message = document.getElementById('result');
        const start = document.getElementById('start');
        start?.addEventListener('click', async () => {
            start.disabled = true;
            try {
                const response = await fetch(@js(route('evergrove-market-channel.start', [], false)), {
                    method: 'POST', headers: {Authorization: 'Bearer ' + await shopify.idToken(), Accept: 'application/json'}
                });
                if (!response.ok) throw new Error();
                const link = document.getElementById('continue');
                link.href = (await response.json()).url;
                link.hidden = false;
                link.focus();
            } catch {
                message.textContent = 'Reopen Markets & Makers in Shopify and try again.';
                start.disabled = false;
            }
        });
        button?.addEventListener('click', async () => {
            button.disabled = true;
            try {
                const token = await shopify.idToken();
                const response = await fetch(@js(route('evergrove-market-channel.connect', [], false)), {
                    method: 'POST', headers: {Authorization: 'Bearer ' + token, Accept: 'application/json'}
                });
                message.textContent = response.ok ? 'Your shop is connected. Publish items to Markets & Makers in Shopify, then review your selection in Bring your shop.' : 'Start the connection in your maker workspace, then approve the channel permissions in Shopify.';
            } catch {
                message.textContent = 'Open the channel in your Shopify admin and try again.';
            } finally {
                button.disabled = false;
            }
        });
    </script>
</body>
</html>
