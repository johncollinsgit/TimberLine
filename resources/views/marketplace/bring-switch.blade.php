@extends('marketplace.management-layout', ['consoleRole'=>'maker', 'consoleContext'=>$maker->name, 'consoleBase'=>'/maker/'.$maker->id, 'consoleTitle'=>'Choose products'])
@section('title', 'Choose products · '.$maker->name)
@push('head')
<style>
.mh-main:has(.mm-shop-switch)>.mh-back{display:none}
.mm-shop-switch{max-width:42rem;margin-inline:auto;overflow-wrap:anywhere;display:grid;gap:12px;grid-template-columns:minmax(0,1fr)}
.mm-shop-switch h1{font-size:clamp(22px,4vw,32px);line-height:1.15;margin:0}
.mm-shop-switch ul{margin:0;padding:0;list-style:none;max-height:40vh;overflow:auto;border-block:1px solid var(--line,#dedacf)}
.mm-shop-switch li{padding:10px 4px;font-size:15px}
.mm-shop-switch li+li{border-top:1px solid var(--line,#dedacf)}
.mm-shop-switch .button{width:100%;min-height:44px;white-space:normal;overflow-wrap:anywhere;text-align:center;font-size:15px}
.mm-shop-switch input[type=checkbox]{width:20px;height:20px;min-width:20px;margin:0;accent-color:var(--green,#234a37)}
.mm-shop-switch label.form-choice{display:grid;grid-template-columns:20px minmax(0,1fr);align-items:center;gap:10px;min-height:48px;padding:10px 12px;border-radius:12px;background:#f3f2ea;cursor:pointer;font-size:15px}
.mm-shop-switch label.form-choice>span{font-size:inherit}
.mm-shop-switch label.form-choice:has(:checked){background:#e5efe1}
.mm-shop-switch label.form-choice:focus-within{outline:2px solid #234a37}
</style>
@endpush
@section('content')
@php($base = route('marketplace.public.bring', $maker->id))
<section class="panel stack mm-shop-switch">
    <h1>Switch Shopify stores?</h1>
    @if($products->isNotEmpty())
        <strong>{{ $products->count() }} {{ Str::plural('product', $products->count()) }}</strong>
        <ul tabindex="0" aria-label="Products from Shopify">
            @foreach($products as $product)
                <li>{{ $product['title'] }}</li>
            @endforeach
        </ul>
        <form class="stack" method="post" action="{{ $base }}/preview">
            @csrf
            <input type="hidden" name="source" value="shopify">
            <input type="hidden" name="store" value="{{ $store->id }}">
            <input type="hidden" name="revision" value="{{ $sourceRevision }}">
            <label class="form-choice"><input type="checkbox" name="replace" value="1" required>
                <span>Replace my saved draft with this catalog</span>
            </label>
            <button class="button" type="submit">Switch to {{ $store->payload['domain'] }}</button>
        </form>
    @else
        <p role="status">No current products. Check publishing and your connection in Shopify.</p>
        <a class="button" href="{{ $base }}?store={{ $store->id }}">Check again</a>
    @endif
    <a class="button secondary" href="{{ $base }}">Keep my draft</a>
</section>
@endsection
