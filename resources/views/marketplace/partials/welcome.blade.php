<template id="market-welcome-template">
    <dialog class="market-welcome" aria-labelledby="market-welcome-title">
        <form method="dialog" class="welcome-card">
            <button class="welcome-close" value="close" aria-label="Close welcome"><span aria-hidden="true">×</span></button>
            <img class="welcome-art" src="/images/marketplace/welcome/market.webp" width="960" height="640" alt="">
            <div class="welcome-copy">
                <h2 id="market-welcome-title" tabindex="-1" autofocus>Welcome to Markets &amp; Makers</h2>
                <p>Markets and makers aims to use technology to reconnect us with our community.</p>
                <p>Purchase real products from real makers. Visit real markets and be able to find all of your favorite products with a handmade story behind every purchase.</p>
                <p>If you want to support local businesses and you want to know quality when you see it. Markets and Makers is where you'll find real.</p>
            </div>
            <div class="welcome-actions"><button class="button" value="enter">Enter the market @include('marketplace.partials.icon', ['name' => 'arrow'])</button></div>
        </form>
    </dialog>
</template>
@vite('resources/js/marketplace-welcome.js')
