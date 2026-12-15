<section class="home-shelf" aria-labelledby="home-{{ $key }}">
    <div class="home-choice-heading">
        <h2 id="home-{{ $key }}">{{ $label }}</h2>
        <a href="{{ $url }}" aria-label="View all {{ $key }}">View all</a>
        @foreach(['Previous', 'Next'] as $direction)
            <button type="button" aria-label="{{ $direction }} {{ $key }}" data-shelf-step="{{ $loop->first ? -1 : 1 }}" hidden>
                <svg width="20" height="20" aria-hidden="true" viewBox="0 0 24 24" stroke="currentColor" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 5 7 7-7 7"/></svg>
            </button>
        @endforeach
    </div>
    <div class="home-track home-{{ $key }}{{ $key === 'products' ? ' market-product-grid' : '' }}">{{ $slot }}</div>
</section>
