@extends('marketplace.layout')
@section('title', $item['title'].' · '.$maker->name)
@section('public-share')
    @include('marketplace.partials.share-preview', ['share' => [
        'title' => $item['title'], 'description' => $maker->name.' · '.$item['product'],
        'url' => route('marketplace.public.maker.feature', [$maker->slug, $clip]),
        'images' => [\App\Services\Marketplace\MakerFeatures::artwork($maker, $clip.'.jpg')],
    ]])
@endsection
@push('head')
<style>
.mm-feature{box-sizing:border-box;width:min(calc(100% - 32px),820px);margin:clamp(14px,4vh,44px) auto 40px;display:grid;grid-template-columns:minmax(0,.95fr) minmax(0,1fr);gap:clamp(18px,4vw,48px);align-items:center}
.mm-feature video{width:100%;height:auto;aspect-ratio:9/16;border-radius:18px;display:block;background:#172e24;max-height:75svh;object-fit:contain}
.mm-feature h1{font:normal clamp(26px,3.3vw,42px)/1.1 Georgia,serif;color:#173b2d;letter-spacing:-.02em;margin:12px 0 18px;text-wrap:balance}
.mm-feature a{display:inline-flex;align-items:center;gap:10px;text-decoration:none;min-height:44px;font-weight:600;color:#204b37}
.mm-feature .mf-profile{font-size:18px}
.mm-feature .mf-profile img{border-radius:50%;border:1px solid #d5dacf}
.mm-feature .mf-actions{display:flex;gap:8px;flex-wrap:wrap}
.mm-feature .mf-actions a{padding:9px 17px;border-radius:24px;border:1px solid #bbccbf;font-size:15px;box-sizing:border-box}
.mm-feature .mf-actions a:first-child{background:#204b37;color:white;border-color:#204b37}
.mm-feature small{display:block;color:#4c6454;margin:14px 0;font-size:13px}
.mm-feature a:hover{text-decoration:underline}
@media(max-width:660px){.mm-feature{grid-template-columns:minmax(0,1fr);max-width:440px;gap:12px}.mm-feature video{max-height:55svh;width:auto;max-width:100%;justify-self:center}.mm-feature h1{font-size:24px;margin:6px 0 14px}.mm-feature .mf-actions a{font-size:14px;padding-inline:14px}.mm-feature small{margin-top:10px}}
</style>
@endpush
@section('content')
@php($media = fn ($ext) => \App\Services\Marketplace\MakerFeatures::artwork($maker, $clip.'.'.$ext))
<article class="mm-feature">
    <video controls playsinline preload="none" poster="{{ $media('jpg') }}" src="{{ $media('mp4') }}" aria-label="{{ $item['title'] }}">
        <track kind="captions" label="English" srclang="en" src="{{ $media('vtt') }}">
    </video>
    <div>
        <a class="mf-profile" href="{{ route('marketplace.public.maker', $maker->slug) }}">
            <img alt="" width="40" height="40" src="{{ \App\Services\Marketplace\MakerFeatures::artwork($maker, 'logo.webp') }}">{{ $maker->name }}
        </a>
        <h1>{{ $item['title'] }}</h1>
        <div class="mf-actions">
            <a href="{{ $item['url'] }}" rel="external noopener">Shop {{ Str::lower($item['product']) }}</a>
            <a href="{{ $media('mp4') }}?download=1" download>Download</a>
        </div>
        <small>By {{ \App\Services\Marketplace\MarketplaceBrand::name() }} · {{ $item['duration'] }}</small>
    </div>
</article>
@endsection
