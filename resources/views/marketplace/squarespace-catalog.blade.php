@extends('marketplace.management-layout', ['consoleRole'=>'maker', 'consoleContext'=>$maker->name, 'consoleBase'=>'/maker/'.$maker->id, 'consoleTitle'=>'Squarespace', 'consoleTab'=>'products'])
@section('title', 'Squarespace products · '.$maker->name)
@push('head')
    @vite('resources/js/marketplace-squarespace.js')
@endpush
@section('content')
@php
    $groups = collect($rows)->groupBy('product_id');
    $available = collect($rows)->whereNull('listing_id');
    $newCount = $available->count();
    $base = 'marketplace.public.maker.squarespace.';
@endphp
<div class="sq-catalog" data-sq-catalog>
    <header class="sq-title">
        <div>
            <p>Squarespace · {{ $store->name }}</p>
            <h1>Choose products</h1>
        </div>
        <a href="{{ route('marketplace.public.maker.dashboard', ['id'=>$maker->id, 'tab'=>'products']) }}" class="sq-light">My products</a>
    </header>
    @if($catalogError)
        <div class="sq-fallback" role="alert">
            <p>{{ $catalogError }}</p>
            <a class="sq-primary" href="{{ route($base.'catalog', $maker->id) }}">Try again</a>
            <form method="post" action="{{ route($base.'connect', $maker->id) }}">
                @csrf
                <button class="sq-light">Reconnect Squarespace</button>
            </form>
        </div>
    @elseif(!$groups->count())
        <div class="sq-fallback">
            <h2>No products to import</h2>
            <p>Make a physical product visible in Squarespace, set a USD price and turn on stock tracking.</p>
            <a class="sq-primary" href="{{ route($base.'catalog', $maker->id) }}">Check again</a>
        </div>
    @else
        @if($newCount)
            <p class="sq-help">Imports stay private. Stock updates in both shops.</p>
            <div class="sq-tools">
                <label class="sq-search">
                    <svg width="20" height="20" viewBox="0 0 24 24" stroke="currentColor" fill="none" stroke-width="2.2" aria-hidden="true"><circle cx="10" cy="10" r="7"/><path d="M15 15l6 6"/></svg>
                    <input type="search" placeholder="Find a product or SKU" aria-label="Find a product or SKU" data-sq-find autocomplete="off">
                </label>
                <form method="post" action="{{ route($base.'import', $maker->id) }}" data-sq-all>
                    @csrf
                    <input type="hidden" name="mode" value="all">
                    <input type="hidden" name="revision" value="{{ $store->revision }}">
                    <button class="sq-primary" type="submit">Import all</button>
                </form>
                <button class="sq-primary" type="submit" form="sq-picked" data-sq-count hidden>Import selected</button>
            </div>
            <p data-sq-none hidden>No matching products. Try a different name or SKU.</p>
        @else
            <p class="sq-help">All eligible products are already in your shop.</p>
        @endif
        @if($skipped)
            <p class="sq-note">{{ $skipped }} {{ Str::plural('option', $skipped) }} skipped. Only visible physical products with tracked stock and a USD price can be imported.</p>
        @endif
        <form method="post" action="{{ route($base.'import', $maker->id) }}" id="sq-picked">
            @csrf
            <input type="hidden" name="mode" value="selected">
            <div class="sq-grid">
                @foreach($groups as $options)
                    @php
                        $first = $options->first();
                        $choices = $options->whereNull('listing_id');
                        $total = $choices->count();
                        $prices = ($total ? $choices : $options)->pluck('price_cents');
                        $name = $first['title'];
                        $id = 'sq-item-'.$loop->index;
                        $image = $options->pluck('image')->filter()->first();
                    @endphp
                    <article class="sq-card" data-sq-card>
                        <div class="sq-photo">
                            @if($image)
                                <img src="{{ $image }}" alt="" width="300" height="230" loading="lazy" decoding="async" referrerpolicy="no-referrer">
                            @else
                                <svg width="46" height="46" viewBox="0 0 24 24" stroke="currentColor" fill="none" stroke-width="1.6" stroke-linejoin="round" aria-hidden="true"><path d="M3 7l9-5 9 5v10l-9 5-9-5ZM3 7l9 5 9-5M12 12v10M7.5 4.5l9 5"/></svg>
                            @endif
                        </div>
                        <div class="sq-caption">
                            <h2>{{ $name }}</h2>
                            <p>{{ $prices->min() !== $prices->max() ? 'From ' : '' }}{{ '$'.number_format($prices->min()/100, 2) }}</p>
                            @if($options->count() === 1)
                                <small>{{ filled($first['variant_label']) ? $first['variant_label'].' · ' : '' }}{{ $first['quantity'] }} in stock</small>
                            @else
                                <small>{{ $options->count() }} options{{ $options->count() > $total && $total ? ' · '.($options->count()-$total).' imported' : '' }}</small>
                            @endif
                        </div>
                        @if(!$total)
                            <span class="sq-added">Imported</span>
                        @elseif($options->count() === 1)
                            <label class="sq-pick">
                                <input type="checkbox" name="variants[]" value="{{ $first['variant_id'] }}" aria-label="Select {{ $name }}" data-sku="{{ $first['sku'] }}">
                                <span data-sq-toggle>Select</span>
                            </label>
                        @else
                            <button type="button" class="sq-light" data-sq-open aria-haspopup="dialog" aria-label="Choose options for {{ $name }}">Choose options</button>
                            <dialog aria-labelledby="{{ $id }}" class="sq-sheet">
                                <header><h2 id="{{ $id }}">{{ $name }}</h2><button type="button" aria-label="Close options" data-sq-close><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M5 5l14 14M5 19L19 5"/></svg></button></header>
                                <button type="button" class="sq-light" data-sq-select>Select all options</button>
                                <div class="sq-scroll">
                                    @foreach($choices as $row)
                                        <label class="sq-option">
                                            <input type="checkbox" name="variants[]" value="{{ $row['variant_id'] }}" data-sku="{{ $row['sku'] }}">
                                            @if($row['image'])<img width="44" height="44" alt="" loading="lazy" referrerpolicy="no-referrer" src="{{ $row['image'] }}">@endif
                                            <span>{{ $row['variant_label'] ?? $row['sku'] ?? 'Standard' }}<small>{{ $row['quantity'] }} in stock</small></span>
                                            <strong>{{ '$'.number_format($row['price_cents']/100, 2) }}</strong>
                                        </label>
                                    @endforeach
                                </div>
                                <button class="sq-primary" type="button" data-sq-close>Done</button>
                            </dialog>
                        @endif
                    </article>
                @endforeach
            </div>
            <input type="hidden" name="revision" value="{{ $store->revision }}">
            @if($newCount)<noscript><button class="sq-primary" type="submit">Import selected</button></noscript>@endif
        </form>
    @endif
    <details class="sq-manage">
        <summary>Manage connection</summary>
        <p>Disconnecting stops stock updates and pauses purchases for linked products. Your drafts stay here.</p>
        <form method="post" action="{{ route($base.'disconnect', $maker->id) }}">
            @csrf
            <input type="hidden" name="revision" value="{{ $store->revision }}">
            <button class="sq-light" type="submit">Disconnect Squarespace</button>
        </form>
    </details>
</div>
@endsection
