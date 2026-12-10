<dialog class="community-prompt" id="community-prompt" aria-labelledby="community-prompt-title">
    <form method="dialog"><button class="welcome-close" aria-label="Back to preview">×</button></form>
    <div class="prompt-art" aria-hidden="true"></div>
    <div class="prompt-copy">
        <h2 id="community-prompt-title">Join the community</h2>
        <p>Follow the makers you love, save your finds, and shop their work.</p>
        <a class="button" data-preview-join href="{{ route('marketplace.public.join') }}">Create an account</a>
        <a class="text-link" href="{{ route('marketplace.public.account') }}">Already a member? Sign in</a>
    </div>
</dialog>
<noscript><a class="preview-fallback" href="{{ route('marketplace.public.join') }}">Join to explore the community</a></noscript>
