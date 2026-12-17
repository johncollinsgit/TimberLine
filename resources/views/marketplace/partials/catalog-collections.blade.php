        <section class="mm-chooser" data-catalog-collections hidden
            data-source="{{ route('marketplace.public.selected-catalog', $maker->id) }}" data-open="{{ request('collection') }}"
            data-limit="{{ \App\Services\Marketplace\ShopifySelectedCatalog::COLLECTION_LIMIT }}">
            <div class="mc-heading">
                <h2 tabindex="-1">Collections</h2>
                <div class="mc-actions"><button class="mm-search-control" type="button" hidden aria-label="Search" aria-expanded="false" title="Search" data-search-toggle>
                <svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="10" cy="10" r="7"/><path d="m15.5 15.5 5 5"/></svg>
            </button>
                <button type="button" data-size aria-pressed="false">Expand workspace</button></div>
            </div>
            <div class="mc-tools" data-group-filters hidden>
                <input type="search" data-find-group placeholder="Find a collection" aria-label="Find a collection" autocomplete="off">
            </div>
            <div class="mc-list">
                @foreach($page['groups'] as $collection)
                    <section class="mc-group" data-group-id="{{ $collection['legacyResourceId'] }}">
                        <div class="mc-row">
                            <label><input type="checkbox" data-entire aria-label="Select {{ $collection['title'] }} collection" @disabled(($collection['productsCount']['count'] ?? null) === 0)></label>
                            <button type="button" data-expand aria-expanded="false">
                                @include('marketplace.partials.collection-thumbnail')
                                <strong>{{ $collection['title'] }}</strong>
                                <small data-total>@isset($collection['productsCount']['count']){{ $collection['productsCount']['count'] }} {{ Str::plural('product', $collection['productsCount']['count']) }}@endisset</small>
                            </button>
                        </div>
                        <div data-inside hidden></div>
                        <p data-feedback role="status" hidden></p>
                    </section>
                @endforeach
                <section class="mc-group" data-group-id="catalog">
                    <div class="mc-row">
                        <button type="button" data-expand aria-expanded="false"><strong>Browse all products</strong><small data-total></small></button>
                    </div>
                    <div data-inside hidden></div><p data-feedback role="status" hidden></p>
                </section>
            </div>
            <p hidden data-zero role="status">No matching collections.</p>
            <form action="{{ route('marketplace.public.selected-catalog.select', $maker->id) }}" method="post" autocomplete="off" class="mc-bar" hidden>
                @csrf
                <input type="hidden" name="catalog_page" value="{{ $domain }}">
                <button type="button" data-undo disabled>Undo</button>
                <button type="button" data-clear disabled>Clear</button>
                <strong aria-live="polite" data-picked>0 selected</strong>
                <button type="button" class="button" data-check disabled>Review choices</button>
                <dialog class="ms-share-dialog" aria-labelledby="mc-dialog-title">
                    <h2 id="mc-dialog-title"></h2>
                    <p>New additions to these collections will stay private.</p>
                    <ul tabindex="0" aria-label="Products and variants to share"></ul>
                    <label class="ms-approve-group"><input type="checkbox" name="confirm_collection" value="1" required>I reviewed these choices.</label>
                    <div class="ms-line">
                        <button type="button" class="button secondary" data-close>Keep editing</button>
                        <button type="submit" class="button" disabled>Share checked products</button>
                    </div>
                </dialog>
            </form>
        </section>
