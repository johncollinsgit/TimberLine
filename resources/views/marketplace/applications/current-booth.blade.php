<div class="call-booth" id="your-booth" tabindex="-1">
    @include('marketplace.partials.maker-glyph', ['glyph' => 'pin'])
    <div>
        <strong>{{ \App\Services\Marketplace\EventBooths::label($participation->booth) }}</strong>
        <small>{{ $maker->name }}</small>
    </div>
</div>
