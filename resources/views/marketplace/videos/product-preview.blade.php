@extends('marketplace.layout')
@section('title', $item['product'].' · '.$maker->name)
@push('head')
<style>
.mf-preview{display:grid;align-items:center;grid-template-columns:minmax(0,1.2fr) minmax(0,1fr);gap:clamp(20px,4vw,54px);width:min(960px,calc(100% - 32px));margin:clamp(16px,5vh,60px) auto 40px;color:#193b2b}
.mf-preview>img{border-radius:20px;aspect-ratio:1;width:100%;height:auto;object-fit:cover}
.mf-preview h1{font:400 clamp(28px,3vw,42px)/1.1 Georgia,serif;letter-spacing:-.02em;margin:16px 0 8px;text-wrap:balance}
.mf-preview p{font-size:15px;line-height:1.45;color:#526354;margin:0 0 20px}
.mf-preview .mf-shop{display:inline-flex;gap:10px;align-items:center;font-weight:600;text-decoration:none;color:inherit;min-height:44px}
.mf-preview .mf-shop img{border:1px solid #e0decf;border-radius:50%;object-fit:contain;background:white}
.mf-preview .mf-actions{display:flex;gap:8px;flex-wrap:wrap}
.mf-preview .mf-actions :is(a,button){box-sizing:border-box;display:inline-flex;align-items:center;justify-content:center;min-height:46px;text-decoration:none;background:#1b4632;color:white;border:1px solid #1b4632;font-size:15px;font-weight:600;line-height:1.25;padding:9px 18px;border-radius:30px;text-align:center}
.mf-preview .mf-actions .mf-clip-link{background:transparent;border-color:#bbcabf;color:#1b4632}
@media(max-width:660px){.mf-preview{grid-template-columns:1fr;max-width:430px;gap:14px}.mf-preview>img{max-height:46svh}.mf-preview h1{margin-top:10px}.mf-preview .mf-actions>*{flex:auto}}
</style>
@endpush
@section('content')
<article class="mf-preview">
    <img src="{{ $item['photo'] }}" alt="{{ $item['product'] }}" width="500" height="500">
    <div>
        <a class="mf-shop" href="{{ route('marketplace.public.maker', $maker->slug) }}">
            <img src="{{ \App\Services\Marketplace\MakerFeatures::artwork($maker,'logo.webp') }}" alt="" width="42" height="42">
            {{ $maker->name }}
        </a>
        <h1>{{ $item['product'] }}</h1>
        <p>@if(!empty($item['size'])){{ $item['size'] }} · @endif Not available to order yet</p>
        <div class="mf-actions">
            @if($isFollowing)
                <a href="{{ route('marketplace.public.maker', $maker->slug) }}">Visit shop</a>
            @elseif($identity)
                <form action="{{ route('marketplace.public.maker.follow', $maker->slug) }}" method="post">
                    @csrf
                    <button name="following" value="1">Follow {{ $maker->name }}</button>
                </form>
            @else
                <a href="{{ route('marketplace.public.join', ['maker'=>$maker->slug,'follow'=>1]) }}">Follow {{ $maker->name }}</a>
            @endif
            @if(isset($item['duration']))
                <a class="mf-clip-link" href="{{ route('marketplace.public.maker.feature', [$maker->slug,$clip]) }}">Watch Clip · {{ $item['duration'] }}</a>
            @endif
        </div>
    </div>
</article>
@endsection
