<link rel="stylesheet" href="/images/marketplace/basket/signup-source.css">
<dialog class="signup-source" data-signup-source aria-labelledby="signup-source-title" aria-describedby="signup-source-note">
    <form action="{{ route('marketplace.public.signup-source') }}" method="post">
        @csrf
        <h2 id="signup-source-title" tabindex="-1" autofocus>How did you first hear about us?</h2>
        <p id="signup-source-note">Optional</p>
        <button class="source-close" name="source" value="skip" aria-label="Close and skip">
            <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="m6 6 12 12M6 18 18 6"/></svg>
        </button>
        @foreach(['market' => 'At a market', 'maker' => 'A maker', 'friend' => 'A friend', 'facebook' => 'Facebook', 'instagram' => 'Instagram', 'google' => 'Google', 'other' => 'Other'] as $value => $label)
            <button class="source-choice" name="source" value="{{ $value }}">
                {{ $label }}
                <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linejoin="round" stroke-linecap="round"><path d="m9 6 6 6-6 6"/></svg>
            </button>
        @endforeach
        <p role="status"></p>
        <button class="source-skip" name="source" value="skip">Skip</button>
    </form>
</dialog>
<script src="/images/marketplace/basket/signup-source.js" defer></script>
