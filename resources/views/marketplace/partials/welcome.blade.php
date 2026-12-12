<template id="market-welcome-template">
    <dialog class="market-welcome" aria-label="Welcome to Markets &amp; Makers">
        <div class="welcome-card">
            <form method="dialog"><button class="welcome-close" aria-label="Close welcome">×</button></form>
            <div class="welcome-copy">
                <img class="welcome-wordmark" src="/images/marketplace/markets-makers-wordmark.png?v=tent" width="800" height="270" alt="Markets &amp; Makers">
                <h2 tabindex="-1" autofocus>Support local in the most fun way possible.</h2>
                <p>The social network for makers.</p>
                <a class="button" data-community-preview href="{{ route('marketplace.public.home', ['preview' => 'community']) }}">Join the community</a>
                <div class="welcome-members">
                    @include('marketplace.partials.social-login')
                </div>
                <a class="welcome-sign-in" href="{{ route('marketplace.public.account') }}">Already a member? Sign in</a>
            </div>
        </div>
    </dialog>
</template>
@vite('resources/js/marketplace-welcome.js')
