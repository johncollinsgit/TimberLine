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
        <h1>Markets &amp; Makers</h1>
        <p>Connect this retail store to the private maker pilot. You choose which product to import from your maker workspace.</p>
        <button id="connect" type="button">Connect retail store</button>
        <p id="result" role="status"></p>
    </main>
    <script>
        const button = document.getElementById('connect');
        const message = document.getElementById('result');
        button.addEventListener('click', async () => {
            button.disabled = true;
            try {
                const token = await shopify.idToken();
                const response = await fetch(@js(route('evergrove-market-channel.connect', [], false)), {
                    method: 'POST', headers: {Authorization: 'Bearer ' + token, Accept: 'application/json'}
                });
                message.textContent = response.ok ? 'Retail store connected. Open your maker workspace to continue.' : 'Shopify could not verify this store for the pilot.';
            } catch {
                message.textContent = 'Open the channel in your Shopify admin and try again.';
            } finally {
                button.disabled = false;
            }
        });
    </script>
</body>
</html>
