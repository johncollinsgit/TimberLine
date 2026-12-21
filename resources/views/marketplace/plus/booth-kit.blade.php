@extends('marketplace.layout')
@section('title', 'Booth kit · '.$maker->name)
@push('head')
    @vite(['resources/css/marketplace-booth-kit.css', 'resources/js/marketplace-booth-kit.js'])
@endpush
@section('content')
<div class="page-shell booth-kit" data-booth-kit>
    <header>
        <a class="text-link" href="{{ route('marketplace.public.plus.workspace', $maker->id) }}">Upcoming markets</a>
        <h1>Booth kit</h1>
        <p>{{ $maker->name }} · {{ $event->name }} · {{ $date }}</p>
    </header>
    <section aria-labelledby="booth-print-title">
        <div class="booth-studio">
            <div class="booth-sign">
                <div class="booth-art"><img src="/images/marketplace/welcome/makers-meadow.webp" alt=""></div>
                <div class="booth-name" data-length="{{ mb_strlen($maker->name) > 78 ? 'long' : (mb_strlen($maker->name) > 34 ? 'medium' : 'short') }}">{{ $maker->name }}</div>
                <strong>Find us after the market</strong>
                <img class="booth-qr" width="720" height="720" src="{{ $qr }}" alt="QR code to {{ $maker->name }} on {{ \App\Services\Marketplace\MarketplaceBrand::name() }}">
                <div class="booth-scan">Scan to visit our shop and sign up<br>for Market Monday event alerts.</div>
                <img class="booth-logo" src="{{ ($basketPreview ?? false) ? '/images/marketplace/basket/ink.svg' : '/images/marketplace/markets-makers-wordmark.png' }}" alt="{{ \App\Services\Marketplace\MarketplaceBrand::name() }}">
            </div>
        </div>
        <div class="booth-tools">
            <span class="eyebrow">At the table</span>
            <h2 id="booth-print-title">A sign you can reuse</h2>
            <p>Print on letter paper at actual size, trim along the border and slip it into a 5 × 7 inch frame. Test the code on your phone before you pack.</p>
            <p>Scans open <a class="text-link" href="{{ $shopUrl }}">your public shop</a>. Shoppers choose whether to receive Market Monday.</p>
            <button type="button" class="button" data-print>Print table sign</button>
        </div>
    </section>
    <section aria-labelledby="booth-story-title">
        <div class="booth-studio">
            <canvas width="1080" height="1920" role="img" aria-label="{{ $caption }}"
                    data-maker="{{ $maker->name }}" data-market="{{ $event->name }}"
                    data-date="{{ $date }}" data-time="{{ $time }}" data-booth="{{ $booth }}"></canvas>
        </div>
        <div class="booth-tools">
            <span class="eyebrow">Before the market</span>
            <h2 id="booth-story-title">Invite them to your booth</h2>
            <p>Save the Story to your phone and share it where your customers follow you. Add a link sticker for <a class="text-link" href="{{ $shopUrl }}">your shop</a>.</p>
            <button class="button" type="button" data-download="{{ $maker->slug }}-{{ $event->slug }}.png" disabled>Download Story PNG</button>
            <small>1080 × 1920 pixels · Times shown in the market’s time zone</small>
            <p role="status" data-image-status></p>
            <label for="booth-copy">Post caption</label>
            <textarea id="booth-copy" rows="6" readonly>{{ $caption }}</textarea>
            <button class="button secondary" type="button" data-copy>Copy caption</button>
            <p role="status" data-copy-status></p>
        </div>
    </section>
    <noscript>Enable JavaScript to download the Story. You can also print the sign from your browser menu.</noscript>
</div>
@endsection
