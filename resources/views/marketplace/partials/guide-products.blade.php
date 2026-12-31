@php
    $groups = collect($preview['items'])->groupBy('product');
    $checks = app(\App\Services\Marketplace\ImportChecks::class)->inspect($preview['items']);
    $checked = array_fill_keys(array_filter((array) ($fields['selected'] ?? []), 'is_string'), true);
@endphp
<div data-product-picker>
    <div class="guide-product-tools">
        <h2>Choose products <span data-match-count>{{ $groups->count() }}</span></h2>
        @if($groups->count() > 1)
            <input type="search" data-filter-products placeholder="Search products" aria-label="Search products or options" autocomplete="off">
            <button type="button" data-select-visible>Select all</button>
        @endif
    </div>
    <small>Only selected options become private drafts.</small>
    @if(!empty($preview['skipped']))<small>{{ $preview['skipped'] }} rows skipped. Check visibility, prices and duplicates.</small>@endif
    @include('marketplace.partials.import-checks')
    <div class="guide-product-grid">
        @foreach($groups as $options)
            @php
                $first = $options->first();
                $count = $options->count();
                $photo = $preview['galleries'][$first['product']][0] ?? $options->firstWhere('photo', '!=', null)['photo'] ?? null;
                $low = $options->min('price');
                $high = $options->max('price');
            @endphp
            <article class="guide-product">
                <button type="button" data-select-group aria-pressed="false" aria-label="Select {{ $first['title'] }}">
                    <span class="guide-product-image">
                        @if($photo)<img src="{{ \App\Services\Marketplace\SquarespaceWebsiteCatalog::thumbnail($photo) }}" width="360" height="300" loading="lazy" referrerpolicy="no-referrer" alt="">@endif
                        @include('marketplace.partials.maker-glyph', ['glyph' => 'bag'])
                        <span class="guide-product-check" aria-hidden="true"></span>
                    </span>
                    <strong>{{ $first['title'] }}</strong>
                    <span class="guide-product-price">${{ number_format($low/100,2) }}@if($high > $low) – ${{ number_format($high/100,2) }}@endif</span>
                </button>
                <details class="guide-product-options">
                    <summary><span data-option-label>{{ $count }} {{ Str::plural('option', $count) }}</span>@include('marketplace.partials.maker-glyph', ['glyph'=>'next'])</summary>
                    <div class="guide-option-rows">
                        @if($count > 1)<button type="button" data-select-options>Select all options</button>@endif
                        @foreach($options as $item)
                            <label>
                                <input type="checkbox" name="selected[]" value="{{ $item['key'] }}" @checked(isset($checked[$item['key']]))>
                                @if($item['photo'])<img src="{{ \App\Services\Marketplace\SquarespaceWebsiteCatalog::thumbnail($item['photo'], true) }}" alt="" width="40" height="40" loading="lazy" referrerpolicy="no-referrer">@endif
                                <span>{{ filled($item['option']) ? $item['option'] : $item['title'] }}@if(($item['reference']['quantity'] ?? null) === 0) · 0 in stock @endif</span>
                                <b>${{ number_format($item['price']/100,2) }}</b>
                            </label>
                        @endforeach
                    </div>
                </details>
                <dialog aria-labelledby="guide-product-{{ $loop->index }}">
                    <h2 id="guide-product-{{ $loop->index }}">{{ $first['title'] }}</h2>
                    <button type="button" data-done-options class="guide-primary">Done</button>
                </dialog>
            </article>
        @endforeach
    </div>
    <p data-no-products hidden>No matches. Try another name or option.</p>
    @if($groups->count() > 6)
        <div class="guide-grid-end" hidden>
            <span data-end-count></span>
            <button type="button" class="guide-primary" data-guide-go="review">Review my page</button>
        </div>
    @endif
</div>
