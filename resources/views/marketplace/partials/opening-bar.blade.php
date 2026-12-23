<a class="mm-opening-bar" href="{{ route('marketplace.public.opening') }}" data-opening-trigger aria-haspopup="dialog" aria-controls="mm-opening">
    <span>Opening January 2027</span><strong>Get early access</strong>
</a>
<dialog class="mm-opening" id="mm-opening" aria-labelledby="mm-opening-title">
    @include('marketplace.partials.opening', ['inDialog' => true])
</dialog>
