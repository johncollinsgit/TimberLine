<a class="mm-opening-bar" href="{{ route('marketplace.public.opening') }}" data-opening-trigger aria-haspopup="dialog" aria-controls="mm-opening">
    <span>{{ \App\Services\Marketplace\OpeningAnnouncement::CHECKOUT_TARGET }}</span><strong>Notify me</strong>
</a>
<dialog class="mm-opening" id="mm-opening" aria-labelledby="mm-opening-title">
    @include('marketplace.partials.opening', ['inDialog' => true])
</dialog>
