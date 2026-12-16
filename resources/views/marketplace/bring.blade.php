@extends('marketplace.management-layout', ['consoleRole'=>'maker', 'consoleContext'=>$maker->name, 'consoleBase'=>'/maker/'.$maker->id, 'consoleTitle'=>'Bring your shop'])
@section('title', 'Bring your shop · '.$maker->name)
@push('head')
<style>
.bring{max-width:1080px;margin:auto;overflow-wrap:anywhere;padding-bottom:2rem}
.bring [hidden]{display:none!important}
.bring .bring-line{display:flex;flex-wrap:wrap;align-items:center;gap:.75rem 1.25rem}
.bring .bring-links{justify-content:space-between;gap:0 .75rem}
.bring .bring-links .text-link{font-size:14px;min-height:44px;display:inline-flex;align-items:center}
.bring .bring-steps{display:flex;gap:1.25rem;list-style:none;margin:.5rem 0 1rem;padding:0;border-bottom:1px solid var(--line);font-size:.92rem}
.bring .bring-steps li{padding-bottom:.8rem}
.bring [aria-current=step]{font-weight:700;border-bottom:3px solid var(--leaf)}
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
.bring .bring-filter{display:grid;gap:.6rem;grid-template-columns:2fr 1fr 1fr;margin:.9rem 0 .3rem}
.bring :is(.bring-filter,.bring-sources) :is(input:not([type=checkbox]),select){width:100%;font-size:1rem}
.bring .bring-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(202px,100%),1fr));align-items:start;gap:1rem;margin:1rem 0}
.bring .bring-card{min-width:0;border:1px solid var(--line);border-radius:.85rem;overflow:hidden;background:var(--white,#fff);transition:box-shadow .18s ease,border-color .18s ease}
.bring .bring-card:has(input:checked){border-color:var(--leaf);box-shadow:0 0 0 2px var(--leaf)}
.bring .bring-photo{display:block;cursor:pointer;position:relative;background:var(--cream);aspect-ratio:5/4;overflow:hidden}
.bring .bring-photo>img{width:100%;height:100%;object-fit:cover;transition:transform .25s ease}
.bring .bring-photo .missing{height:100%;display:grid;place-content:center;color:var(--muted);font-size:.85rem}
.bring .bring-card .bring-title{display:block;padding:.75rem .8rem .3rem;font-size:1rem;line-height:1.3}
.bring .bring-card small{display:block;color:var(--muted);padding:0 .8rem .65rem}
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
.bring .bring-toggle{display:flex;flex-direction:row;align-items:center;gap:.65rem;background:#eff5ec;border:1px solid #b4cdbd;color:var(--leaf);padding:.7rem .9rem;font-weight:650;border-radius:10px;cursor:pointer}
.bring .bring-toggle input[type=checkbox]{appearance:auto;accent-color:#153c2a;width:24px;min-width:24px;height:24px;margin:0}
.bring .bring-action{border:none;background:none;font:inherit;font-weight:600;color:var(--leaf);padding:.6rem 0;text-decoration:underline;text-underline-offset:.24rem}
.bring .bring-manage{border-top:1px solid var(--line);padding:1rem 0}
.bring .bring-manage summary{cursor:pointer;font-weight:650;padding:.5rem 0}
@media(hover:hover){.bring .bring-photo:hover>img{transform:scale(1.035)}}
@media(max-width:680px){
 .bring .bring-sources,.bring .bring-intro{grid-template-columns:minmax(0,1fr)}
 .bring .bring-intro img{display:none}
 .mm-main:has(.bring){padding-top:6px}
 .bring .bring-links .text-link{font-size:13px}
 .bring .bring-steps{margin:.25rem 0 .8rem}
 .bring .bring-steps li{padding-bottom:.5rem}
 .bring .bring-filter select{padding-inline:.4rem}
 .bring .bring-tools{gap:0 .85rem}
 .bring .bring-tools button{min-height:44px}
 .bring .bring-tools #bring-matches{color:var(--muted)}
 .bring .bring-filter{grid-template-columns:repeat(2,minmax(0,1fr))}
 .bring .bring-filter label:first-child{grid-column:1/-1}
 .bring .bring-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:.65rem}
 .bring .bring-card label.bring-option,.bring .bring-option{font-size:.81rem;flex-wrap:wrap;padding:.55rem;gap:.35rem}
 .bring .bring-option img{display:none}
 .bring .bring-rail{padding:.65rem .55rem calc(.55rem + env(safe-area-inset-bottom));gap:.35rem}
 .bring .bring-rail .bring-line{gap:.7rem}
 .bring .bring-rail .button{padding:.7rem .85rem}
 .bring .bring-rail,.bring .bring-line{font-size:.87rem}
}
@media(prefers-reduced-motion:reduce){.bring *{transition:none!important}}
</style>
@endpush
@section('content')
@php
    $linked = $draft && in_array($draft['type'], ['everbranch','shopify'],true);
    $base = route('marketplace.public.bring', $maker->id);
    $groups = collect($draft['items'] ?? [])->groupBy('product');
    $categories = $groups->map(fn ($group) => ($group->first()['collections'] ?? []) ?: [$group->first()['category']])->flatten()->unique()->sort();
@endphp
<div class="bring">
    <div class="bring-line bring-links">
        @if(!empty($maker->private_details['bring_logo']))<img src="{{ $maker->private_details['bring_logo'] }}" width="48" height="48" alt="" style="border-radius:8px;object-fit:contain" referrerpolicy="no-referrer">@endif
        <a class="text-link" href="/maker/{{ $maker->id }}/launch">Shop setup</a>
        @if(!$draft || $review)
            <a class="text-link" href="{{ route('marketplace.public.maker.market-plan', $maker->id) }}">Choose market dates</a>
        @endif
    </div>
    <ol class="bring-steps" aria-label="Bring your shop">
        <li @if(!$draft) aria-current="step" @endif>1. Source</li>
        <li @if($draft && !$review) aria-current="step" @endif>2. Choose</li>
        <li @if($review) aria-current="step" @endif>3. Review</li>
    </ol>
    @if(!$draft)
        <div class="bring-intro">
            <div>
                <h1>Where are your products?</h1>
                <p>Preview your shop privately. Pick just the products and options you want.
                    @if($maker->status === 'pending')<strong>You can save drafts while we review your page.</strong>@endif
                </p>
            </div>
            <img src="/images/marketplace/pottery-workbench.webp" alt="">
        </div>
    @else
        <span class="eyebrow">{{ $draft['label'] }} · Private preview</span>
        @if($review)
            <h1>Review your picks</h1>
            <p>{{ count($selected) }} of {{ count($draft['items']) }} options chosen. {{ count($draft['items']) - count($selected) }} left out.</p>
            <a class="text-link" href="{{ $base }}">Change my selection</a>
        @else
            <h1>Choose your products</h1>
            <p>{{ $groups->count() }} products · {{ count($draft['items']) }} options. Check a photo to select its visible options, or check individual options below. Unchecked options stay private.</p>
            @if($draft['type'] === 'website')
                <p>Only products we could read on this page are shown. For the full shop, use a product CSV or a connected store.</p>
            @endif
            @if(!empty($draft['skipped']))<p>{{ $draft['skipped'] }} rows skipped. Check prices, USD currency, visibility and duplicate options.</p>@endif
            <form id="bring-picker" action="{{ $base }}/save" method="post">
                @csrf
                <input type="hidden" name="revision" value="{{ $revision }}">
                <div data-filters hidden>
                    <div class="bring-filter">
                        <label>Find a product<input type="search" id="bring-search" autocomplete="off" placeholder="Name, size or color"></label>
                        <label>Collection<select id="bring-collection"><option value="">All collections</option>@foreach($categories as $category)<option>{{ $category }}</option>@endforeach</select></label>
                        <label>Show<select id="bring-show"><option value="">Everything</option><option value="yes">Chosen</option><option value="no">Left out</option></select></label>
                    </div>
                    <div class="bring-line bring-tools">
                        <label class="bring-toggle"><input id="bring-all" type="checkbox"> Select all shown on this page</label>
                        <button type="button" class="bring-action" id="bring-undo" disabled>Undo</button>
                        <span role="status" id="bring-matches"></span>
                    </div>
                </div>
        @endif
        <div class="bring-grid">
            @foreach($groups as $options)
                @php
                    $item = $options->first();
                    $listed = $review ? $options->whereInStrict('key', $selected) : $options;
                    $photo = $listed->pluck('photo')->filter()->first();
                @endphp
                @continue($listed->isEmpty())
                <article class="bring-card" data-categories="{{ json_encode(($item['collections'] ?? []) ?: [$item['category']]) }}">
                    @if(!$review)<label class="bring-photo"><input type="checkbox" data-group hidden aria-label="All options of {{ $item['title'] }}">@else<div class="bring-photo">@endif
                        @if($photo)<img loading="lazy" decoding="async" src="{{ $photo }}" referrerpolicy="no-referrer" alt="{{ $item['title'] }}">@else<span class="missing">Photo needed</span>@endif
                    @if(!$review)</label>@else</div>@endif
                    <strong class="bring-title">{{ $item['title'] }}</strong>
                    <small>{{ $item['category'] }}</small>
                    @foreach($listed as $choice)
                        <label class="bring-option">
                            @if(!$review)<input type="checkbox" name="selected[]" value="{{ $choice['key'] }}" @checked(in_array($choice['key'], $selected, true))>@endif
                            @if($choice['photo'] && $choice['photo'] !== $photo)<img loading="lazy" referrerpolicy="no-referrer" src="{{ $choice['photo'] }}" alt="">@endif
                            <span>@if(!empty($choice['options']) && $choice['option'] !== 'Default Title')@foreach($choice['options'] as $pair){{ $pair['name'] }} {{ $pair['value'] }}@unless($loop->last) · @endunless @endforeach @else{{ filled($choice['option']) && $choice['option'] !== 'Default Title' ? $choice['option'] : ($review ? 'Standard' : 'Choose') }}@endif@if(($choice['available'] ?? true) === false) · Sold out @elseif(($choice['reference']['quantity'] ?? null) === 0) · 0 in stock @endif @if(!empty($choice['weight_oz'])) · {{ $choice['weight_oz'] }} oz @endif</span>
                            <strong>{{ is_null($choice['price']) ? 'Quote' : '$'.number_format($choice['price']/100, 2) }}</strong>
                        </label>
                    @endforeach
                </article>
            @endforeach
        </div>
        @if(!$review)
            @if($linked)
                <label class="check"><input type="checkbox" name="future" value="1" @checked($future)>Also share future additions to {{ $draft['label'] }} automatically.</label>
                <p class="fine-print">This applies to the whole source, including new variants. Options left out today stay private. Leave this off to review new items yourself.</p>
            @endif
            <div class="bring-rail">
                <div><strong id="bring-count" aria-live="polite">{{ count($selected) }} chosen</strong><small id="bring-status">Saved privately</small></div>
                <div class="bring-line">
                    <button class="bring-action" name="next" value="later">Finish later</button>
                    <button class="button" name="next" value="review">Review picks</button>
                </div>
            </div>
            </form>
            <details class="bring-manage">
                <summary>Discard this preview</summary>
                <form method="post" action="{{ $base }}/discard" class="stack">@csrf
                    <input type="hidden" name="revision" value="{{ $revision }}">
                    <label class="check"><input type="checkbox" name="discard" value="1" required>Clear my saved choices. My current listings stay as they are.</label>
                    <button class="button secondary">Discard preview</button>
                </form>
            </details>
        @else
            <section class="panel">
                @if($linked)
                    <h2>Share from {{ $draft['label'] }}</h2>
                    <p>This replaces your current {{ $draft['type'] === 'everbranch' ? 'Everbranch selection' : 'selection from this Shopify store' }}. Your shop controls price and availability. {{ $future ? 'Future additions to this source will appear automatically, except options you left out today.' : 'New products and variants stay private until you pick them.' }}</p>
                    @if($draft['type'] === 'everbranch')<p>Customers open the original product page, which may include other options.</p>@endif
                @else
                    <h2>Save as private drafts</h2>
                    <p>We’ll make one editable listing per option. Existing listings stay unchanged. This is a one-time copy. You’ll set stock and delivery before approval.</p>
                @endif
                @if(!$linked || $maker->status === 'approved')
                    <form method="post" action="{{ $base }}/confirm" class="stack">@csrf
                        <input type="hidden" name="revision" value="{{ $revision }}">
                        <label class="check"><input type="checkbox" name="confirm" value="1" required>{{ $linked ? 'I’m ready to show this selection on my maker page.' : 'These are my products and I have permission to use the photos and descriptions.' }}</label>
                        <button class="button">{{ $linked ? 'Share selection' : 'Create private drafts' }}</button>
                    </form>
                @else
                    <p class="notice">Your choices are saved. Come back after maker approval to share this selection.</p>
                @endif
                <a class="text-link" href="/maker/{{ $maker->id }}">Finish later</a>
            </section>
        @endif
    @endif
    @unless($review)
        @if($draft)<details class="bring-manage" @if($errors->any()) open @endif><summary>Choose a different source</summary>@endif
        @include('marketplace.partials.bring-sources')
        @if($draft)</details>@endif
    @endunless
    @if(!$draft)
        <div class="bring-line bring-links">
            <a class="text-link" href="/maker/{{ $maker->id }}/delivery">Set up delivery</a>
            <a class="text-link" href="/maker/{{ $maker->id }}?tab=products#new-product">Add a product by hand</a>
            <a class="text-link" href="{{ route('marketplace.public.maker.profile.edit', $maker->id) }}">Edit your maker page</a>
        </div>
    @endif
    @if($shared || $stores->isNotEmpty())
        <details class="bring-manage"><summary>Stop sharing connected products</summary>
            <p>Removes shared products from your maker page. Your source shop, previous orders and independent listings stay as they are.</p>
            @foreach([...($shared ? ['everbranch' => 'Everbranch'] : []), ...$stores->mapWithKeys(fn ($connection) => ['shop-'.$connection->id => $connection->payload['domain']])] as $key => $label)
                <form method="post" action="{{ $base }}/withdraw" class="stack">@csrf
                    <input type="hidden" name="source" value="{{ $key === 'everbranch' ? 'everbranch' : 'shopify' }}">
                    @if($key !== 'everbranch')<input type="hidden" name="store" value="{{ substr($key,5) }}">@endif
                    <label class="check"><input type="checkbox" name="withdraw" value="1" required>Remove all shared products from {{ $label }}</label>
                    <button class="button secondary">Stop sharing</button>
                </form>
            @endforeach
        </details>
    @endif
</div>
@endsection
@if($draft && !$review)
    @push('scripts')
        @include('marketplace.partials.bring-picker')
    @endpush
@endif
