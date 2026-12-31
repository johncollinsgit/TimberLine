@extends('marketplace.layout')
@section('title', $item['product'].' · '.$maker->name)
@push('head')
<style>
.mf-preview{display:grid;align-items:center;grid-template-columns:minmax(0,1.2fr) minmax(0,1fr);gap:clamp(20px,4vw,54px);width:min(960px,calc(100% - 32px));margin:clamp(16px,5vh,60px) auto 40px;color:#193b2b}
.mf-photos{display:flex;position:relative;overflow:auto;min-width:0;scroll-snap-type:x mandatory;scrollbar-width:none;border-radius:20px;background:#f6f3eb}
.mf-photos>img{flex:0 0 100%;min-width:0;scroll-snap-align:start;aspect-ratio:1;width:100%;height:auto;object-fit:contain;cursor:zoom-in}
.mf-preview .mf-price{font-size:20px;font-weight:600;margin-bottom:14px;color:inherit}
.mf-preview label{display:block;font-weight:600;margin:0 0 14px}
.mf-preview select{display:block;margin-top:6px;background:#fffefa;border:1px solid #a8b7aa;border-radius:12px;color:inherit;width:100%;min-height:48px;padding:8px 12px;font:inherit;font-weight:400;font-size:16px;box-sizing:border-box}
.mf-media{position:relative;min-width:0}
.mf-media button{position:absolute;bottom:10px;right:10px;border:0;color:white;background:#14291fe6;border-radius:24px;padding:8px 16px;min-height:44px;font-size:14px;font-weight:600;cursor:pointer}
.mf-info{min-width:0}
.mf-preview h1{font:400 clamp(28px,3vw,42px)/1.1 Georgia,serif;letter-spacing:-.02em;margin:16px 0 8px;text-wrap:balance}
.mf-preview p{font-size:15px;line-height:1.45;color:#526354;margin:0 0 20px}
.mf-preview .mf-shop{display:inline-flex;gap:10px;align-items:center;font-weight:600;text-decoration:none;color:inherit;min-height:44px}
.mf-preview .mf-shop img{border:1px solid #e0decf;border-radius:50%;object-fit:contain;background:white}
.mf-preview .mf-actions{display:flex;gap:8px;flex-wrap:wrap}
.mf-preview .mf-actions :is(a,button){box-sizing:border-box;display:inline-flex;align-items:center;justify-content:center;min-height:46px;text-decoration:none;background:#1b4632;color:white;border:1px solid #1b4632;font-size:15px;font-weight:600;line-height:1.25;padding:9px 18px;border-radius:30px;text-align:center}
.mf-preview .mf-actions .mf-clip-link{background:transparent;border-color:#bbcabf;color:#1b4632}
@media(max-width:660px){.mf-preview{grid-template-columns:1fr;max-width:430px;gap:14px}.mf-photos>img{max-height:42svh}.mf-preview h1{margin-top:10px}.mf-preview .mf-actions>*{flex:auto}}
</style>
@endpush
@section('content')
<article class="mf-preview">
    @php($photos = $item['catalog']['photos'] ?? [$item['photo']])
    <div class="mf-media" data-product-photos>
        <div class="mf-photos">
            @foreach($photos as $photo)
                <img src="{{ isset($item['catalog']) ? $photo.'?format=750w' : $photo }}" alt="{{ $item['product'] }}, photo {{ $loop->iteration }}" width="750" height="750" @if(!$loop->first) loading="lazy" @endif>
            @endforeach
        </div>
        @if(count($photos)>1)
            <button type="button" data-product-open-gallery hidden aria-haspopup="dialog">{{ count($photos) }} photos</button>
        @endif
    </div>
    <div class="mf-info">
        <a class="mf-shop" href="{{ route('marketplace.public.maker', $maker->slug) }}">
            <img src="{{ \App\Services\Marketplace\MakerFeatures::artwork($maker,'logo.webp') }}" alt="" width="42" height="42">
            {{ $maker->name }}
        </a>
        <h1>{{ $item['product'] }}</h1>
        @isset($item['catalog'])
            <p class="mf-price">{{ '$'.number_format($item['catalog']['price_cents']/100, 2) }}@if($item['size']) · {{ $item['size'] }}@endif</p>
            @if($item['catalog']['options'])
                <label>Scent
                    <select data-scent>
                        <option value="">Choose a scent</option>
                        @foreach($item['catalog']['options'] as $name=>$index)
                            <option value="{{ $name }}" data-index="{{ $index }}">{{ $name }}</option>
                        @endforeach
                    </select>
                </label>
                @push('scripts')
                    <script type="module">
                        const select = document.querySelector('.mf-preview [data-scent]');
                        const photos = document.querySelector('.mf-photos');
                        select.addEventListener('change', () => {
                            const index = Number(select.selectedOptions[0].dataset.index || 0);
                            photos.scrollLeft = photos.children[index].offsetLeft;
                        });
                    </script>
                @endpush
            @endif
        @endisset
        <p>@if(empty($item['catalog']) && !empty($item['size'])){{ $item['size'] }} · @endif Not available to order yet</p>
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
