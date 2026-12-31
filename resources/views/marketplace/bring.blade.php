@extends('marketplace.management-layout', ['consoleRole'=>'maker', 'consoleContext'=>$maker->name, 'consoleBase'=>'/maker/'.$maker->id, 'consoleTitle'=>'Bring your shop'])
@section('title', 'Bring your shop · '.$maker->name)
@push('head')
<style>
.mm-console .mh-main:has(#bring-picker){max-width:1480px;margin-inline:auto}
.bring{max-width:1380px;margin:auto;overflow-wrap:anywhere;padding-bottom:2rem}
.bring [hidden]{display:none!important}
.bring-square-shop{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px 18px;background:#edf2e8;padding:14px;border-radius:16px;margin-block:14px}
.bring-square-shop div{flex:1 1 208px;min-width:0}
.bring-square-shop small{display:block;font-size:14px;margin-top:3px}
.bring-square-shop form{margin:0}
.bring-square-shop .button{border-radius:12px;min-height:46px}
@media(max-width:560px){.bring-square-shop :is(form,.button){width:100%}}
.bring .bring-line{display:flex;flex-wrap:wrap;align-items:center;gap:.75rem 1.25rem}
.bring .bring-intro{display:grid;grid-template-columns:1.5fr minmax(200px,1fr);gap:clamp(1rem,4vw,3.5rem);align-items:center}
.bring .bring-intro img{height:100%;max-height:160px;width:100%;border-radius:.85rem;object-fit:cover}
.bring .bring-sources{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.65rem;margin:1rem 0;align-items:start}
.bring .bring-sources>.panel{margin:0;padding:0 1rem;border-radius:12px}
.bring .bring-sources>.panel>summary{cursor:pointer;display:flex;align-items:center;justify-content:space-between;list-style:none;font-size:17px;font-weight:650;line-height:1.2;padding:0;gap:8px;min-height:52px}
.bring .bring-sources>.panel>summary::-webkit-details-marker{display:none}
.bring .bring-sources>.panel>summary::after{content:"";flex:none;width:8px;height:8px;border-inline-end:2px solid currentColor;border-bottom:2px solid currentColor;transform:rotate(45deg);margin-right:5px}
.bring .bring-sources>.panel[open]>summary::after{transform:rotate(225deg)}
.bring .bring-sources .stack{gap:12px;margin:0 0 1rem}
.bring .bring-sources .bring-manage{padding:0;border:0}
.bring .bring-sources :is(label,p,small),.bring .bring-intro p,.bring .button,.bring .bring-filter label{font-size:14px;line-height:1.4}
.bring .bring-sources p,.bring .bring-intro p,.bring .bring-sources label{margin:0}
.bring .bring-sources .check{min-height:44px}
.bring .bring-sources .check input{flex:none}
.bring .bring-intro strong{font-weight:600;color:var(--ink)}
.bring .bring-sources input,.bring .bring-sources select,.bring .bring-filter>*{min-width:0;max-width:100%}
.bring .bring-filter{display:grid;align-items:end;gap:.6rem;grid-template-columns:2fr 1fr;margin:.9rem 0 .3rem}
.bring :is(.bring-filter,.bring-sources) :is(input:not([type=checkbox]),select){width:100%;font-size:1rem}
.bring .bring-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(202px,100%),1fr));align-items:start;gap:1rem;margin:1rem 0}
.bring .bring-card{min-width:0;border:1px solid var(--line);border-radius:.85rem;overflow:hidden;background:var(--white,#fff);transition:box-shadow .18s ease,border-color .18s ease}
.bring .bring-card:has(input:checked){border-color:var(--leaf);box-shadow:0 0 0 2px var(--leaf)}
.bring .bring-photo{display:block;cursor:pointer;position:relative;background:var(--cream);aspect-ratio:5/4;overflow:hidden}
.bring .bring-photo>img{width:100%;height:100%;object-fit:cover;transition:transform .25s ease}
.bring .bring-photo .missing{height:100%;display:grid;place-content:center;color:var(--muted);font-size:.85rem}
.bring .bring-card .bring-title{display:block;padding:.75rem .8rem .3rem;font-size:1rem;line-height:1.3}
.bring .bring-card small{display:block;color:var(--muted);padding:0 .8rem .65rem}
.bring .bring-option span small{font-size:13px;margin-top:3px;padding:0}
.bring .bring-card label.bring-option,.bring .bring-option{display:flex;flex-direction:row;align-items:center;gap:.5rem;font-size:.85rem;font-weight:500;min-height:46px;line-height:1.3;border-top:1px solid var(--line);margin:0;padding:.55rem .8rem;cursor:pointer;scroll-margin:100px 0}
.bring .bring-option:has(input:checked){background:var(--cream)}
.bring .bring-option strong{margin-left:auto;font-variant-numeric:tabular-nums}
.bring .bring-option img{width:32px;height:32px;border-radius:4px}
.bring input[type=checkbox]{appearance:auto;min-width:24px;width:24px;height:24px;border-radius:4px;accent-color:var(--leaf);margin:0;cursor:pointer}
.bring .bring-photo>input{position:absolute;left:10px;top:10px;z-index:1;width:24px;height:24px}
.bring .bring-rail{position:sticky;bottom:0;z-index:4;border:1px solid var(--line);border-radius:1rem 1rem 0 0;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:.6rem;padding:1rem 1.25rem calc(.9rem + env(safe-area-inset-bottom));background:#fffef9;box-shadow:0 -8px 24px #172d230c}
.bring .bring-rail small{display:block;margin-top:.2rem}
.bring .bring-rail .button{width:auto;min-height:44px}
.bring .bring-rail [role=alert]{color:#912d22}
.bring>.bring-grid:has(>.bring-card:only-child){grid-template-columns:minmax(0,400px)}
.bring>.bring-grid>.bring-card:only-child .bring-photo{max-height:150px;width:100%}
.bring .bring-toggle{display:flex;flex-direction:row;align-items:center;gap:.65rem;background:#eff5ec;border:1px solid #b4cdbd;color:var(--leaf);padding:.7rem .9rem;font-weight:650;border-radius:10px;cursor:pointer}
.bring .bring-toggle input[type=checkbox]{appearance:auto;accent-color:#153c2a;width:24px;min-width:24px;height:24px;margin:0}
.bring .bring-action{border:none;background:none;font:inherit;font-weight:600;color:var(--leaf);padding:.6rem 0;text-decoration:underline;text-underline-offset:.24rem}
.bring .bring-manage{border-top:1px solid var(--line);padding:1rem 0}
.bring .bring-manage summary{cursor:pointer;font-weight:650;padding:.5rem 0}
.bring .bring-collection{position:relative;background:#fff;border:1px solid #d1ded3;border-radius:13px;margin:10px 0;color:#17392b}
.bring .bring-collection:has([data-collection-check]:checked){border-color:#3c7456}
.bring .bring-collection:has([data-collection-check]:checked)>details>summary{background:#edf5e9}
.bring .bring-collection .bring-bulk{position:absolute;left:5px;top:8px;display:grid;place-items:center;width:48px;height:48px;margin:0;padding:0;cursor:pointer;z-index:1}
.bring .bring-collection details{padding:0;margin:0;border:0}
.bring .bring-collection summary{display:flex;gap:10px;align-items:center;justify-content:space-between;cursor:pointer;min-height:64px;padding:9px 17px 9px 58px;list-style:none;border-radius:12px}
.bring .bring-collection summary::-webkit-details-marker{display:none}
.bring .bring-collection summary::after{content:"";width:10px;height:10px;border:solid #17412d;border-width:0 2px 2px 0;transform:rotate(45deg);margin:-5px 3px 0;flex-shrink:0}
.bring .bring-collection details[open]>summary::after{transform:rotate(225deg);margin-top:5px}
.bring .bring-collection summary strong{display:block;font-size:1.02rem;line-height:1.22}
.bring .bring-collection summary small{color:#526759;font-size:.85rem;line-height:1.3;display:block;margin-top:2px}
.bring .bring-collection .bring-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));border-top:1px solid #dde7db;margin:0;padding:clamp(.5rem,1.6vw,1.3rem);background:#f8f7ef;border-radius:0 0 12px 12px}
.bring .bring-collection .bring-photo{margin:0}
.bring .bring-collection .bring-photo [data-group]{display:block;box-shadow:0 0 0 4px white;background:white}
.bring .bring-collection .bring-photo:has(input:focus-visible){outline:3px solid #3c7456;outline-offset:-3px}
.bring .bring-collection .bring-card{background:white}
.bring .bring-collection .bring-title{padding:12px 12px 5px;font-size:1rem}
.bring .bring-collection .bring-price{padding:0 12px 10px;color:#526759}
.bring .bring-variants>summary{padding:8px 12px;min-height:44px;border-top:1px solid #e1e8de;font-size:.9rem;font-weight:600;color:#1d4c36}
.bring .bring-variants>summary::after{font-size:1.2rem}
.bring .bring-collection [data-chosen]:not(:empty){font-weight:650;color:#1a5937}
.bring #bring-undo:disabled{opacity:.5;cursor:default}
.bring #bring-undo{min-height:44px}
@media(min-width:760px){
 .bring .bring-collection .bring-card{display:grid;grid-template-columns:minmax(110px,34%) minmax(0,1fr);grid-template-rows:auto 1fr auto}
 .bring .bring-collection .bring-photo{grid-area:1/1/4/2;width:100%;height:100%;min-height:146px;aspect-ratio:auto}
 .bring .bring-collection .bring-photo img{position:absolute;inset:0}
 .bring .bring-collection .bring-title{font-size:1.1rem;padding:16px 16px 6px}
 .bring .bring-collection .bring-price{padding-inline:16px}
}
@media(max-width:420px){
 .bring .bring-collection .bring-grid{gap:7px;padding:7px}
 .bring .bring-collection .bring-title,.bring .bring-collection .bring-price,.bring .bring-collection .bring-variants>summary{padding-inline:8px;font-size:.87rem}
 .bring .bring-collection .bring-option span{flex:1;min-width:50px}
}
@media(hover:hover){.bring .bring-photo:hover>img{transform:scale(1.035)}}
@media(max-width:800px){
 .bring .bring-rail{bottom:calc(68px + env(safe-area-inset-bottom));padding-bottom:.6rem}
 .mm-console .mh-main .bring .bring-rail{bottom:0}
 .bring .bring-grid .bring-option,.bring .bring-photo{scroll-margin-bottom:180px}
}
@media(max-width:680px){
 .bring .bring-sources,.bring .bring-intro{grid-template-columns:minmax(0,1fr)}
 .bring .bring-intro img{display:none}
 .mm-main:has(.bring){padding-top:6px}
 .bring .bring-filter select{padding-inline:.4rem}
 .bring .bring-tools{gap:0 .85rem}
 .bring .bring-tools button{min-height:44px}
 .bring .bring-tools #bring-matches{color:var(--muted)}
 .bring .bring-filter{grid-template-columns:minmax(0,1.6fr) minmax(0,1fr)}
 .bring .bring-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:.65rem}
 .bring .bring-card label.bring-option,.bring .bring-option{font-size:.81rem;flex-wrap:wrap;padding:.55rem;gap:.35rem}
 .bring .bring-option img{display:none}
 .bring .bring-rail{padding:.65rem .55rem .55rem;gap:.35rem}
 .bring .bring-rail .bring-line{gap:.7rem}
 .bring .bring-rail .button{padding:.7rem .85rem}
 .bring .bring-rail,.bring .bring-line{font-size:.87rem}
}
@media(prefers-reduced-motion:reduce){.bring *{transition:none!important}}
 .mm-console .mh-main:has(#bring-picker)>.mh-back{display:none}
 .bring .bring-picker-head{display:flex;align-items:center;justify-content:space-between;gap:12px;margin:0 0 8px}
 .bring .bring-picker-head h1{font:700 clamp(26px,3.4vw,36px)/1.15 Georgia,serif;letter-spacing:-.025em;color:#16392d;margin:0}
 .bring .mm-search-control{display:grid;place-content:center;background:#fff;border:1px solid #cdd8cc;color:#153c2a;width:44px;height:44px;border-radius:50%;cursor:pointer}
 .bring .bring-filter label {font-size:16px}
 .bring .bring-filter {margin-bottom:6px}
 .bring .bring-tools:has(.bring-toggle[hidden]):has(#bring-matches[hidden]){display:none}
 .bring .bring-collection summary .option-tally,.bring .bring-rail #bring-status:empty{display:none}
 .bring .bring-rail {padding:.5rem .8rem}
 .bring .bring-rail .bring-line {gap:14px}
 .bring .bring-rail .bring-action,.bring .bring-rail #bring-undo {padding:0;min-height:44px}
 .bring .bring-rail #bring-count{font-size:15px}
 .bring .bring-manage summary{display:flex;justify-content:space-between;align-items:center;min-height:44px;list-style:none;cursor:pointer}
 .bring .bring-manage summary::-webkit-details-marker{display:none}
 .bring .bring-manage summary::after,.bring .bring-config summary::after{content:"";width:10px;height:10px;flex:none;border:solid currentColor;border-width:0 2px 2px 0;transform:translateY(-2px) rotate(45deg);margin-right:4px}
 .bring .bring-manage[open]>summary::after,.bring .bring-config[open]>summary::after{transform:translateY(2px) rotate(225deg)}
 .bring .bring-manage.bring-secondary {padding:.4rem 0;border:0}
 .bring .bring-manage.bring-secondary>summary{gap:10px;font-size:15px;color:#36594a}
 .bring .bring-secondary .bring-action {margin:0 16px 10px 0}
 .bring .bring-config {margin:18px 0 10px}
 .bring .bring-config summary{font-size:15px;color:#36594a;display:flex;align-items:center;justify-content:space-between;cursor:pointer;min-height:44px;list-style:none}
 .bring .bring-config summary::-webkit-details-marker{display:none}
 .bring #bring-picker [hidden]{display:none!important}
 .mh-main:has(.bring:is([data-intake],[data-review]))>.mh-back{display:none}
 .bring[data-intake]{max-width:970px;padding-bottom:1rem}
 .bring[data-review]{max-width:880px}
 .bring[data-review] .button{min-height:44px;font-size:15px}
 .bring[data-review] .bring-review-meta{margin:8px 0;color:var(--muted);font-size:14px}
 .bring[data-review] .bring-review-count{display:flex;flex-wrap:wrap;gap:4px 12px;margin:0;font-size:15px}
 .bring[data-review]>.bring-grid{grid-template-columns:repeat(auto-fit,minmax(min(100%,300px),1fr));gap:10px;margin:12px 0}
 .bring[data-review]>.bring-grid>.bring-card{display:grid;grid-template-columns:76px minmax(0,1fr);align-items:center}
 .bring[data-review]>.bring-grid>.bring-card .bring-photo{grid-row:1/3;aspect-ratio:1;width:60px;margin:8px;border-radius:8px;cursor:auto}
 .bring[data-review]>.bring-grid .bring-photo .missing{font-size:12px;text-align:center}
 .bring[data-review] .bring-title{padding:10px 10px 0 2px}
 .bring[data-review] .bring-card>small{padding:0 10px 8px 2px}
 .bring[data-review] .bring-option{grid-column:1/-1;cursor:auto}
 .bring .bring-heading{display:flex;align-items:center;justify-content:space-between;gap:8px}
 .bring .bring-heading h1{flex:1;font-size:clamp(22px,4vw,32px);line-height:1.12;margin:0}
 .bring .bring-note{font-size:14px;margin:6px 0 0}
 .bring[data-intake] .button{min-height:44px;display:inline-flex;align-items:center;justify-content:center;padding:9px 13px;border-radius:11px;gap:8px}
 .bring .bring-heading .button{flex:none}
 .bring .bring-single{display:flex;align-items:center;background:#fffdf7;border-radius:14px;border:1px solid var(--line);padding:16px 40% 16px 16px;position:relative;isolation:isolate;overflow:hidden;align-self:stretch}
 .bring .bring-single img{position:absolute;z-index:-1;right:0;top:0;height:100%;width:65%;object-fit:cover;mask-image:linear-gradient(to right,transparent 0%,black 44%)}
 .bring .bring-single h2{font-size:clamp(20px,3vw,26px);margin:0 0 12px;line-height:1.15}
 .bring .bring-single a{white-space:nowrap}
 .bring .bring-sources>.panel>summary::after{content:"";width:10px;height:10px;flex:none;border:solid currentColor;border-width:0 2px 2px 0;transform:translateY(-2px) rotate(45deg);margin-right:4px}
 .bring .bring-sources>.panel[open]>summary::after{transform:translateY(2px) rotate(225deg)}
 .bring .bring-sources .check{display:flex;align-items:center;gap:10px}
 .bring .bring-sources .check input{width:20px;height:20px;margin:0}
 .bring .bring-sources form+.button{margin-top:8px}
 .bring .bring-sources>.bring-csv>summary{font-size:14px;font-weight:500;min-height:46px}
 .bring .bring-sources>.bring-csv{grid-column:1/-1}
 .bring .bring-connections{display:flex;gap:8px;flex-wrap:wrap;align-items:center}
 .bring[data-intake] .bring-connections a{flex:1 1 auto}
 .bring .bring-sources .panel{min-width:0}
 .bring[data-website-product]{max-width:760px;padding-bottom:1rem}
 .bring[data-website-product] .bring-picker-head h1{font-size:clamp(24px,4vw,34px)}
 .bring[data-website-product] .bring-source-caption{margin:0 0 12px;font-size:14px}
 .bring [data-direct-product] .bring-grid{grid-template-columns:minmax(0,1fr);margin:0 0 10px}
 .bring .bring-direct-card{display:grid;grid-template-columns:minmax(0,36%) minmax(0,1fr)}
 .bring .bring-direct-card .bring-photo{height:100%;min-height:160px;aspect-ratio:auto;cursor:default}
 .bring .bring-direct-body .bring-title{font-size:19px;padding:14px 14px 12px}
 .bring .bring-direct-body .bring-option{font-size:14px;min-height:48px;flex-wrap:nowrap}
 .bring .bring-direct-body .bring-option span{flex:1;min-width:0}
 .bring .bring-direct-body .bring-option img{display:block;flex:none;object-fit:cover}
 .bring .bring-direct-body .bring-option strong{white-space:nowrap}
 @media(max-width:720px){
    .bring .bring-sources{grid-template-columns:1fr;margin:10px 0}
    .bring .bring-single{padding:16px 0 16px 14px}
    .bring .bring-single img{width:56%}
    .bring .bring-single h2{font-size:19px;margin-bottom:9px}
    .bring[data-intake] .button{font-size:14px;padding-inline:11px}
    .bring[data-intake] .bring-connections{display:grid;grid-template-columns:repeat(2,minmax(0,1fr))}
    .bring .bring-sources>.bring-csv:not([open]){background:none;border:none}
    .bring .bring-direct-card{grid-template-columns:minmax(0,1fr)}
    .bring .bring-direct-card .bring-photo{height:clamp(130px,39vw,190px);min-height:0}
 }
.bring .bring-collection summary[aria-haspopup=dialog]::after{transform:rotate(-45deg);margin-top:0}
.mm-option-modal .mv-product{display:flex;align-items:center;padding:10px 16px;gap:12px;font-size:15px;overflow-wrap:anywhere;background:#f7f5ee;border-top:1px solid #dce5d8}
.mm-option-modal .mv-search{min-height:44px;width:calc(100% - 32px);margin:0 16px 12px;padding:8px 12px;border:1px solid #bac7b9;border-radius:10px;font:inherit;font-size:16px;flex-shrink:0}
.mm-option-modal .mv-empty{padding:14px 18px}
.mm-option-modal [hidden]{display:none!important}
</style>
@endpush
@section('content')
@php
    $linked = $draft && in_array($draft['type'], ['everbranch','shopify'],true);
    $base = route('marketplace.public.bring', $maker->id);
    $isShopify = ($draft['type'] ?? null) === 'shopify';
    $privateShopify = $isShopify && $maker->status === 'pending';
    $checked = $isShopify ? collect($draft['items'])->pluck('checked_at')->filter()->min() : null;
    $sharedStores = $stores->where('status', 'connected');
    $groups = collect($draft['items'] ?? [])->groupBy('product');
    $directProduct = !$review && ($draft['type'] ?? null) === 'website' && $groups->count() === 1 && count($draft['items']) <= 12;
    $requestedStore = $stores->firstWhere('id', request()->integer('store'));
    $switchStore = $draft && !$review && $requestedStore && ($draft['install_id'] ?? null) !== $requestedStore->id;
@endphp
<div class="bring" @if($review) data-review @elseif(!$draft) data-intake @endif @if($directProduct && !$review) data-website-product @endif>
    @include('marketplace.applications.resume', ['maker' => $maker])
    @if($staleShopify)
        <p class="notice" role="status">Shopify stock needs a fresh check. Reconnect or choose a current catalog below.</p>
    @endif
    @if($switchStore)
        <p class="notice">Current preview · {{ $draft['label'] }}. <a class="text-link" href="#bring-sources">Switch to {{ $requestedStore->payload['domain'] }}</a></p>
    @endif
    @if(!$draft && !$staleShopify && $requestedStore?->status === 'preview')
        <div class="bring-heading"><h1>Choose products</h1></div>
        @if($requestedStore->payload['catalog_pending'] ?? false)
            <p role="status">Checking your Shopify products and stock…</p>
            <script>
                if (!new URL(location.href).searchParams.has('checked')) {
                    setTimeout(() => {
                        const url = new URL(location.href);
                        url.searchParams.set('checked', '1');
                        location.replace(url);
                    }, 2500);
                }
            </script>
        @else
            <p>No current products yet. In Shopify, publish products to Markets &amp; Makers, then check again.</p>
            <a class="button secondary" href="https://admin.shopify.com/store/{{ Str::before($requestedStore->payload['domain'], '.') }}/products" target="_blank" rel="noopener">Open Shopify products</a>
        @endif
        <a class="button" href="{{ $base }}?store={{ $requestedStore->id }}">Check again</a>
        <a class="button secondary" href="{{ route('marketplace.public.maker.dashboard', $maker->id) }}">Finish later</a>
    @elseif(!$draft)
        <div class="bring-heading">
            @if(!empty($maker->private_details['bring_logo']))
                <img src="{{ $maker->private_details['bring_logo'] }}" width="36" height="36" alt="" style="border-radius:8px;object-fit:contain" referrerpolicy="no-referrer">
            @endif
            <h1>Bring your shop</h1>
            <a class="button secondary" href="/maker/{{ $maker->id }}/launch">Shop setup</a>
        </div>
        @if($maker->status === 'pending')<p class="bring-note">Your drafts stay private during review.</p>@endif
    @else
        @php
            $checks = app(\App\Services\Marketplace\ImportChecks::class)->inspect($draft['items']);
            if ($review) {
                $checks = array_intersect_key($checks, collect($draft['items'])->whereInStrict('key',$selected)->keyBy('product')->all());
            }
        @endphp
        @if($review)
            <div class="bring-heading">
                <h1>Review your picks</h1>
                <a class="button secondary" href="{{ $base }}">Edit picks</a>
            </div>
            <p class="bring-review-meta">{{ $draft['label'] }} · Private preview</p>
            @include('marketplace.partials.import-checks')
            <p class="bring-review-count">
                <span>{{ count($selected) }} of {{ count($draft['items']) }} options chosen</span>
                @if(!$linked)
                    @php
                        $chosenRows = collect($draft['items'])->whereInStrict('key', $selected);
                        $productCount = $chosenRows->unique('product')->count();
                        $photoCount = $chosenRows->flatMap(fn ($item) => [$item['photo'] ?? null, ...($draft['galleries'][$item['product']] ?? [])])->filter()->unique()->count();
                    @endphp
                    <span>{{ $productCount }} {{ \Illuminate\Support\Str::plural('product', $productCount) }}</span>
                    <span>{{ $photoCount }} {{ \Illuminate\Support\Str::plural('photo', $photoCount) }}</span>
                @endif
                @if($changes && !$privateShopify)<strong>{{ $changes['added'] }} to add · {{ $changes['hidden'] }} to hide</strong>@endif
            </p>
        @else
            <div class="bring-picker-head">
                <h1>{{ $directProduct ? 'Choose product options' : 'Collections' }}</h1>
                @unless($directProduct)
                <button class="mm-search-control" type="button" hidden aria-label="Search" aria-expanded="false" title="Search" data-search-toggle>
                <svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="10" cy="10" r="7"/><path d="m15.5 15.5 5 5"/></svg>
                </button>
                @endunless
            </div>
            @if($isShopify)
                <p class="bring-note" style="overflow-wrap:anywhere">{{ $draft['label'] }} · {{ $privateShopify ? 'Private preview' : 'Shopify' }}
                    @if($checked)<br>Stock checked {{ \Illuminate\Support\Carbon::parse($checked)->diffForHumans(['options' => \Carbon\CarbonInterface::JUST_NOW]) }}@endif
                </p>
            @endif
            @if($directProduct)<p class="bring-source-caption">{{ $draft['label'] }} · Private preview</p>@endif
            @if(!empty($draft['partial']))<p class="bring-note">We found part of this catalog. Try a smaller collection for more products.</p>@endif
            @if(!empty($draft['skipped']))<p>{{ $draft['skipped'] }} rows skipped. Check prices, USD currency, visibility and duplicate options.</p>@endif
            @include('marketplace.partials.import-checks')
            <form id="bring-picker" @if($isShopify || (!$directProduct && !empty($draft['galleries']))) data-store-picker @endif action="{{ $base }}/save" method="post" @if($directProduct) data-direct-product @endif>
                @csrf
                <input type="hidden" name="revision" value="{{ $revision }}">
                @if($initialStore)<input type="hidden" name="initial_store" value="{{ $initialStore }}">@endif
                @if($directProduct)
                <div data-source>
                @else
                <div data-filters hidden>
                    <div class="bring-filter" hidden>
                        <label><span class="sr-only">Find a product or collection</span><input type="search" id="bring-search" autocomplete="off" placeholder="Product, collection or size"></label>
                        <label><span class="sr-only">Show</span><select id="bring-show"><option value="">All</option><option value="yes">Chosen</option><option value="no">Left out</option></select></label>
                    </div>
                    <div class="bring-line bring-tools">
                        <label class="bring-toggle" hidden><input id="bring-all" type="checkbox"> <span data-all-label>Select all shown on this page</span></label>
                        <span role="status" id="bring-matches" hidden></span>
                    </div>
                    <div id="bring-collections">
                        @foreach($pickerCollections as $key=>$collection)
                            <section class="bring-collection" data-collection="{{ $key }}">
                                <label class="bring-bulk">
                                    <input type="checkbox" data-collection-check aria-label="All products and options in {{ $collection['title'] }}">
                                </label>
                                <details>
                                    <summary>
                                        @include('marketplace.partials.collection-thumbnail')
                                        <span><strong>{{ $collection['title'] }}</strong>
                                            <small><span data-products>{{ $collection['products'] }} {{ Str::plural('product',$collection['products']) }}</span><span class="option-tally"> · {{ $collection['options'] }} {{ Str::plural('option',$collection['options']) }}</span><span data-chosen></span></small>
                                        </span>
                                    </summary>
                                    <div class="bring-grid"></div>
                                </details>
                            </section>
                        @endforeach
                    </div>
                </div>
            <details data-source>
                <summary>Choose individual options</summary>
                @endif
        @endif
        <div class="bring-grid">
            @foreach($groups as $options)
                @php
                    $item = $options->first();
                    $listed = $review ? $options->whereInStrict('key', $selected) : $options;
                    $photo = $draft['galleries'][$item['product']][0] ?? $listed->pluck('photo')->filter()->first();
                @endphp
                @continue($listed->isEmpty())
                <article @class(['bring-card','bring-direct-card'=>$directProduct]) data-categories="{{ json_encode(array_keys($pickerGroups[$item['product']])) }}">
                    @if(!$review && !$directProduct)<label class="bring-photo"><input type="checkbox" data-group hidden aria-label="All options of {{ $item['title'] }}">@else<div class="bring-photo">@endif
                        @if($photo)<img loading="lazy" decoding="async" src="{{ \App\Services\Marketplace\SquarespaceWebsiteCatalog::thumbnail($photo) }}" referrerpolicy="no-referrer" alt="{{ $item['title'] }}">@else<span class="missing">Photo needed</span>@endif
                    @if(!$review && !$directProduct)</label>@else</div>@endif
                    @if($directProduct)<div class="bring-direct-body">@endif
                    <strong class="bring-title">{{ $item['title'] }}</strong>
                    @if(!$review && !$directProduct)
                        <small class="bring-price">
                            @if(is_null($item['price']))Quote
                            @else
                                @if($options->pluck('price')->unique()->count()>1)From @endif
                                {{ '$'.number_format($options->min('price')/100, 2) }}
                            @endif
                        </small>
                        <details class="bring-variants">
                            <summary><span data-option-count>{{ $listed->count() }} {{ Str::plural('option',$listed->count()) }}</span></summary>
                    @elseif($review)
                        <small>{{ $item['category'] }}</small>
                    @endif
                    @foreach($listed as $choice)
                        <label class="bring-option">
                            @if(!$review)<input type="checkbox" name="selected[]" value="{{ $choice['key'] }}" @checked(in_array($choice['key'], $selected, true))>@endif
                            @if($choice['photo'] && $choice['photo'] !== $photo)<img loading="lazy" referrerpolicy="no-referrer" src="{{ \App\Services\Marketplace\SquarespaceWebsiteCatalog::thumbnail($choice['photo'], true) }}" alt="">@endif
                            <span>@if(!empty($choice['options']) && $choice['option'] !== 'Default Title')@foreach($choice['options'] as $pair){{ $pair['name'] }} {{ $pair['value'] }}@unless($loop->last) · @endunless @endforeach @else{{ filled($choice['option']) && $choice['option'] !== 'Default Title' ? $choice['option'] : ($review || $directProduct ? 'Standard' : 'Choose') }}@endif@if($isShopify)<small style="display:block">{{ !($choice['available'] ?? false) ? 'Sold out' : (isset($choice['quantity']) ? $choice['quantity'].' online' : 'Count unavailable') }}</small>@elseif(($choice['available'] ?? true) === false) · Sold out @elseif(($choice['reference']['quantity'] ?? null) === 0) · 0 in stock @endif @if($review && !empty($choice['weight_oz']))<small>Ship weight {{ $choice['weight_oz'] }} oz</small>@endif</span>
                            <strong>{{ is_null($choice['price']) ? 'Quote' : '$'.number_format($choice['price']/100, 2) }}</strong>
                        </label>
                    @endforeach
                    @if($directProduct)</div>@elseif(!$review)</details>@endif
                </article>
            @endforeach
        </div>
        @if(!$review)
            @if($directProduct)</div>@else</details>@endif
            @if($linked && !$privateShopify)
                <details class="bring-config" data-auto @if($future) open @endif><summary>Future products{{ $future ? ' · Automatic sharing on' : '' }}</summary>
                <label class="form-choice"><input type="checkbox" name="future" value="1" @checked($future)><span>Share new products from {{ $draft['label'] }} automatically</span></label>
                <p class="fine-print">This applies to the whole source, including new variants. Options left out today stay private. Leave this off to review new items yourself.</p>
                </details>
            @endif
            <div class="bring-rail">
                <div><strong id="bring-count" aria-live="polite">{{ count($selected) }} chosen</strong><small id="bring-status"></small></div>
                <div class="bring-line">
                    <button type="button" class="bring-action" id="bring-undo" disabled>Undo</button>
                    <button class="button" name="next" value="review">{{ $privateShopify ? 'Save privately' : 'Review picks' }}</button>
                </div>
            </div>
            </form>
            <details class="bring-manage bring-secondary" @if($errors->any() || $switchStore) open @endif>
                <summary>Catalog settings</summary>
                <p>{{ $draft['label'] }} · Private preview</p>
                @if($draft['type'] === 'website' && ($draft['scope'] ?? 'page') === 'page')
                    <p>Only products we could read on this page are shown. For the full shop, use a product CSV or a connected store.</p>
                @endif
                <button form="bring-picker" class="bring-action" name="next" value="later">Finish later</button>
                <a class="text-link" href="/maker/{{ $maker->id }}/launch">Shop setup</a>
            <details class="bring-manage" data-discard @if($initialStore) hidden @endif>
                <summary>Discard this preview</summary>
                <form method="post" action="{{ $base }}/discard" class="stack">@csrf
                    <input type="hidden" name="revision" value="{{ $revision }}">
                    <label class="form-choice"><input type="checkbox" name="discard" value="1" required><span>Clear only the saved preview choices</span></label>
                    <button class="button secondary">Discard preview</button>
                </form>
            </details>
        @else
            <section class="panel">
                @if($linked)
                    @if(!$changes && $draft['type'] === 'everbranch' && $shared)<p>This replaces your shared Everbranch selection.</p>@endif
                    @unless($privateShopify)<p>Your source shop controls prices and availability. {{ $future ? 'New options will be shared automatically. Options left out today stay private.' : 'New options stay private until you select them.' }}</p>@endunless
                    @if($draft['type'] === 'everbranch')<p>Customers open the original product page, which may include other options.</p>@endif
                @else
                    <h2>Save as private drafts</h2>
                    <p>We’ll make one editable listing per option. Existing listings stay unchanged. This is a one-time copy. You’ll set stock and delivery before approval.</p>
                @endif
                @if($linked && $errors->has('source'))
                    <form method="post" action="{{ $base }}/preview" class="stack">@csrf
                        <input type="hidden" name="revision" value="{{ $revision }}">
                        <input type="hidden" name="replace" value="1">
                        <input type="hidden" name="source" value="{{ $draft['type'] }}">
                        @if($draft['type'] === 'shopify')
                            <input type="hidden" name="store" value="{{ $draft['install_id'] }}">
                        @else
                            <input type="hidden" name="collection" value="{{ $draft['collection_id'] }}">
                        @endif
                        <button class="button">Refresh catalog</button>
                    </form>
                @elseif(!$linked || $maker->status === 'approved')
                    <form method="post" action="{{ $base }}/confirm" class="stack">@csrf
                        <input type="hidden" name="revision" value="{{ $revision }}">
                        <label class="form-choice"><input type="checkbox" name="confirm" value="1" required><span>{{ $linked ? 'I’m ready to show this selection on my maker page.' : 'These are my products and I have permission to use the photos and descriptions.' }}</span></label>
                        <button class="button">{{ $linked ? 'Share selection' : 'Create private drafts' }}</button>
                    </form>
                @else
                    <p class="notice">Your choices are saved. Share them after approval.</p>
                @endif
                <a class="button secondary compact" href="/maker/{{ $maker->id }}">{{ $privateShopify ? 'Back to my shop' : 'Finish later' }}</a>
            </section>
        @endif
    @endif
    @if(!$review && ($draft || $staleShopify || $requestedStore?->status !== 'preview'))
        @if($draft)<details id="bring-sources" class="bring-manage" @if($errors->any() || $switchStore) open @endif><summary>Choose a different source</summary>@endif
        @include('marketplace.partials.bring-sources')
        @if($draft)</details>@endif
    @endif
    @if(!$review && ($shared || $sharedStores->isNotEmpty()))
        <details class="bring-manage"><summary>Stop sharing connected products</summary>
            <p>Removes shared products from your maker page. Your source shop, previous orders and independent listings stay as they are.</p>
            @foreach([...($shared ? ['everbranch' => 'Everbranch'] : []), ...$sharedStores->mapWithKeys(fn ($connection) => ['shop-'.$connection->id => $connection->payload['domain']])] as $key => $label)
                <form method="post" action="{{ $base }}/withdraw" class="stack">@csrf
                    <input type="hidden" name="source" value="{{ $key === 'everbranch' ? 'everbranch' : 'shopify' }}">
                    @if($key !== 'everbranch')<input type="hidden" name="store" value="{{ substr($key,5) }}">@endif
                    <label class="form-choice"><input type="checkbox" name="withdraw" value="1" required><span>Remove all shared products from {{ $label }}</span></label>
                    <button class="button secondary">Stop sharing</button>
                </form>
            @endforeach
        </details>
    @endif
    @if($draft && !$review)</details>@endif
</div>
@endsection
@if($draft && !$review)
    @push('scripts')
        @include('marketplace.partials.bring-picker')
    @endpush
@endif
