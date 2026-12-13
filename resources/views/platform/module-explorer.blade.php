@php
    $catalog = is_array($catalog ?? null) ? $catalog : [];
    $modules = is_array($modules ?? null) ? $modules : [];
    $selectedModule = is_array($selectedModule ?? null) ? $selectedModule : null;
    $filters = is_array($filters ?? null) ? $filters : [];
    $categories = collect($modules)->pluck('category_label', 'category')->filter()->sort()->all();
    $integrations = collect($modules)->flatMap(fn (array $module): array => (array) ($module['required_integrations'] ?? []))->filter()->unique()->sort()->values();
    $setupEfforts = collect($modules)->pluck('setup_effort_label', 'setup_effort')->filter()->sort()->all();
    $industries = collect($modules)->flatMap(fn (array $module): array => (array) ($module['industry_relevance'] ?? []))->filter()->unique()->sort()->values();
    $queryKeys = ['q', 'category', 'integration', 'setup', 'industry', 'sort'];
    // These are search terms, not new features. Only catalog-approved rows receive them.
    $searchTerms = [
        'managed_website' => 'website|web site|site|web design|online store|online shop|web store|store|shop|storefront|ecommerce|e commerce|sell online|sell products|products|product|product catalog|catalog|catalogue|checkout|cart|shopping cart|inventory|inventory management|stock|stock levels|orders|online orders|shipping',
        'field_service' => 'jobs|crews|repairs|dispatch|service calls|work orders',
        'class_scheduling' => 'classes|workshops|registration|roster|camps|class registration',
        'everbranch_billing' => 'invoices|invoice|payments|billing',
        'customers' => 'client|clients|contacts|crm',
    ];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    @include('partials.head', [
        'title' => $selectedModule ? $selectedModule['display_name'] : 'Branch Explorer',
        'description' => 'Find a tool for your business, see what it does and review how to get started.',
    ])
</head>
<body class="fb-public-body eb-explorer-body eb-studio-support-body">
    <a class="eb-skip-link" href="#explorer-content">Skip to content</a>

    <header class="eb-explorer-nav">
        <a href="{{ url('/') }}" class="eb-explorer-brand" aria-label="Everbranch home">
            <img src="{{ asset('brand/watercolor-home/everbranch-lockup.svg') }}" alt="Everbranch" />
        </a>
        <nav aria-label="Branch explorer navigation">
            <a href="{{ route('platform.modules.explore') }}" aria-current="page">Branches</a>
            <a href="{{ route('platform.contact', ['intent' => 'walkthrough']) }}">Guided walkthrough</a>
            <a href="{{ route('platform.plans') }}">Plans</a>
            <a href="{{ route('login') }}">Sign in</a>
        </nav>
    </header>

    <main class="eb-explorer-shell" id="explorer-content" data-module-explorer>
        @if($selectedModule)
            <article class="eb-module-detail">
                @php $buyerSetup = is_array($selectedModule['buyer_setup'] ?? null) ? $selectedModule['buyer_setup'] : []; @endphp
                <div class="eb-module-detail-head">
                    <a href="{{ route('platform.modules.explore', request()->only($queryKeys)) }}" class="eb-module-detail-back">All branches</a>
                    <span class="eb-module-status">{{ $selectedModule['lifecycle_label'] }}</span>
                </div>
                <h1>{{ $selectedModule['display_name'] }}</h1>
                <p class="eb-module-detail-lead">{{ $buyerSetup['outcome'] ?? $selectedModule['long_description'] ?? $selectedModule['description'] }}</p>
                @if($selectedModule['key'] === 'managed_website')
                    <p class="eb-explorer-shop">Selling online? Ask which product, inventory and checkout options are available for your business.</p>
                @endif
                <div class="eb-module-detail-actions">
                    <a class="fb-btn fb-btn-primary" href="{{ route('platform.start') }}">
                        Get Started with Everbranch
                    </a>
                    <a class="fb-btn fb-btn-secondary" href="{{ route('platform.contact', ['intent' => 'walkthrough', 'module' => $selectedModule['key']]) }}">See it in a guided walkthrough</a>
                    <a class="eb-module-contact" href="{{ route('platform.contact', ['module' => $selectedModule['key']]) }}">Contact us</a>
                </div>

                <dl class="eb-module-facts">
                    <div><dt>Best for</dt><dd>{{ $buyerSetup['best_for'] ?? 'Small teams that want clearer, connected daily work.' }}</dd></div>
                    <div><dt>Setup</dt><dd>{{ $selectedModule['setup_effort_label'] }}</dd></div>
                    <div><dt>Integrations</dt><dd>{{ $selectedModule['required_integrations_label'] }}</dd></div>
                    <div><dt>Mobile</dt><dd>{{ $selectedModule['mobile_relevance_label'] }}</dd></div>
                    <div><dt>Access</dt><dd>{{ $selectedModule['entitlement_requirement_label'] }}</dd></div>
                    <div><dt>Included</dt><dd>{{ data_get($selectedModule, 'purchase.price_display', $selectedModule['pricing_impact_label']) }}</dd></div>
                    <div><dt>Dependencies</dt><dd>{{ $selectedModule['is_standalone'] ? 'Standalone' : implode(', ', (array) $selectedModule['dependencies']) }}</dd></div>
                </dl>

                <section class="eb-module-detail-section">
                    <h2>What you can do</h2>
                    <ul>
                        @foreach((array) ($selectedModule['primary_actions'] ?? []) as $action)
                            <li>{{ $action }}</li>
                        @endforeach
                    </ul>
                </section>

                <section class="eb-module-detail-section">
                    <h2>Data it uses</h2>
                    <div class="eb-module-tags">
                        @foreach((array) ($selectedModule['data_used'] ?? []) as $data)
                            <span>{{ $data }}</span>
                        @endforeach
                    </div>
                </section>

                <section class="eb-module-detail-section">
                    <h2>What happens after you add it</h2>
                    <p>{{ $buyerSetup['next_step'] ?? 'Ask us about setup for your business.' }}</p>
                </section>
            </article>
        @else
            <section class="eb-explorer-hero" aria-labelledby="explorer-title">
                <div>
                    <h1 id="explorer-title">Branch Explorer</h1>
                    <p>Each Branch is a tool for one job. Choose one to see what it does and how to set it up.</p>
                </div>
                <a class="fb-btn fb-btn-primary" href="{{ route('platform.start') }}">Get Started with Everbranch</a>
            </section>

            <section class="eb-explorer-controls" aria-label="Filter branches">
                <label class="eb-explorer-search">
                    <span>Search branches</span>
                    <input type="search" value="{{ $filters['query'] ?? '' }}" placeholder="Try online store or invoices"
                        aria-controls="module-catalog" autocomplete="off" data-explorer-search />
                </label>
                <details class="eb-explorer-refine">
                    <summary>Filters &amp; sort <span data-filter-count></span></summary>
                    <div class="eb-explorer-fields">
                        <label>
                            <span>Business area</span>
                            <select data-explorer-filter="category">
                                <option value="">All areas</option>
                                @foreach($categories as $key => $label)
                                    <option value="{{ $key }}" @selected(($filters['category'] ?? '') === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label>
                            <span>Integration</span>
                            <select data-explorer-filter="integration">
                                <option value="">Any integration</option>
                                @foreach($integrations as $integration)
                                    <option value="{{ strtolower($integration) }}" @selected(strtolower((string) ($filters['integration'] ?? '')) === strtolower($integration))>{{ $integration }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label>
                            <span>Setup effort</span>
                            <select data-explorer-filter="setup">
                                <option value="">Any effort</option>
                                @foreach($setupEfforts as $key => $label)
                                    <option value="{{ $key }}" @selected(($filters['setup'] ?? '') === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label>
                            <span>Industry fit</span>
                            <select data-explorer-filter="industry">
                                <option value="">Any industry</option>
                                @foreach($industries as $industry)
                                    <option value="{{ strtolower($industry) }}" @selected(strtolower((string) ($filters['industry'] ?? '')) === strtolower($industry))>{{ $industry }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label>
                            <span>Sort</span>
                            <select data-explorer-sort>
                                <option value="recommended" @selected(($filters['sort'] ?? 'recommended') === 'recommended')>Recommended</option>
                                <option value="name" @selected(($filters['sort'] ?? '') === 'name')>Name</option>
                                <option value="effort" @selected(($filters['sort'] ?? '') === 'effort')>Setup effort</option>
                            </select>
                        </label>
                    </div>
                </details>
            </section>

            <section id="module-catalog" class="eb-explorer-catalog" aria-labelledby="catalog-heading">
                <div class="eb-explorer-section-head">
                    <h2 id="catalog-heading" aria-live="polite" aria-atomic="true" data-explorer-count>{{ count($modules) }} branches</h2>
                    <button type="button" class="eb-explorer-clear" data-explorer-clear>Clear filters</button>
                </div>

                <div class="eb-module-list" data-explorer-list>
                    @foreach($modules as $position => $module)
                        @php
                            $buyerSetup = is_array($module['buyer_setup'] ?? null) ? $module['buyer_setup'] : [];
                            $searchText = strtolower(implode(' ', array_filter([
                                $module['display_name'] ?? '',
                                $module['description'] ?? '',
                                $buyerSetup['outcome'] ?? '',
                                $buyerSetup['best_for'] ?? '',
                                implode(' ', (array) ($module['data_used'] ?? [])),
                                implode(' ', (array) ($module['industry_relevance'] ?? [])),
                                implode(' ', (array) ($module['required_integrations'] ?? [])),
                            ])));
                        @endphp
                        <article
                            class="eb-module-row"
                            data-terms="{{ $searchTerms[$module['key']] ?? '' }}"
                            data-module-row
                            data-name="{{ strtolower((string) ($module['display_name'] ?? '')) }}"
                            data-search="{{ $searchText }}"
                            data-category="{{ $module['category'] ?? '' }}"
                            data-integration="{{ strtolower(implode('|', (array) ($module['required_integrations'] ?? []))) }}"
                            data-setup="{{ $module['setup_effort'] ?? '' }}"
                            data-industry="{{ strtolower(implode('|', (array) ($module['industry_relevance'] ?? []))) }}"
                            data-position="{{ $position }}"
                        >
                            <a href="{{ route('platform.modules.show', ['module' => $module['key'], ...request()->only($queryKeys)]) }}">
                                <div class="eb-module-row-main">
                                    <div class="eb-module-monogram" aria-hidden="true">{{ strtoupper(substr((string) ($module['display_name'] ?? 'E'), 0, 1)) }}</div>
                                    <div>
                                        <div class="eb-module-row-title">
                                            <h3>{{ $module['display_name'] }}</h3>
                                            <span>{{ $module['category_label'] }}</span>
                                        </div>
                                        <p>{{ $buyerSetup['outcome'] ?? $module['short_description'] ?? $module['description'] }}</p>
                                        <div class="eb-module-row-meta">
                                            <span>{{ $module['setup_effort_label'] }}</span>
                                            <span>{{ $module['required_integrations_label'] }}</span>
                                        </div>
                                    </div>
                                </div>
                                <span class="eb-module-details-link">Details</span>
                            </a>
                        </article>
                    @endforeach
                </div>

                <div class="eb-explorer-empty" data-explorer-empty hidden>
                    <div aria-hidden="true">⌕</div>
                    <h3>No branches match those filters.</h3>
                    <p>Try a broader business area or clear the filters to see the full catalog.</p>
                    <button type="button" class="fb-btn fb-btn-secondary" data-explorer-clear>Show all branches</button>
                </div>
            </section>
        @endif

        <section class="eb-explorer-offer" aria-label="Pricing and setup">
            <h2>Pricing and setup</h2>
            <p data-public-offer>{{ config('product_surfaces.public_offer.summary') }}</p>
            <p>{{ config('product_surfaces.public_offer.premium_note') }}</p>
            <a href="{{ route('platform.plans') }}">See pricing</a>
            <a href="{{ route('platform.contact', ['intent' => 'walkthrough']) }}">Request a guided walkthrough</a>
        </section>
    </main>

    <script>
        (() => {
            const root = document.querySelector('[data-module-explorer]');
            if (!root?.querySelector('[data-explorer-list]')) return;

            const search = root.querySelector('[data-explorer-search]');
            const filters = Array.from(root.querySelectorAll('[data-explorer-filter]'));
            const sort = root.querySelector('[data-explorer-sort]');
            const list = root.querySelector('[data-explorer-list]');
            const rows = Array.from(root.querySelectorAll('[data-module-row]'));
            const count = root.querySelector('[data-explorer-count]');
            const empty = root.querySelector('[data-explorer-empty]');

            const normalize = value => String(value || '').trim().toLowerCase();
            const words = value => normalize(value).replace(/[-_\s]+/g, ' ');
            const apply = () => {
                const query = words(search.value);
                const related = query ? rows.filter(row => row.dataset.terms.split('|').includes(query)) : [];
                const values = Object.fromEntries(filters.map(control => [control.dataset.explorerFilter, normalize(control.value)]));
                const mode = sort.value;
                const params = new URLSearchParams();
                if (query) params.set('q', search.value.trim());
                const active = Object.entries(values).filter(([, value]) => value);
                active.forEach(([key, value]) => params.set(key, value));
                if (mode !== 'recommended') params.set('sort', mode);
                const numFilters = active.length + Number(mode !== 'recommended');
                root.querySelector('[data-filter-count]').textContent = numFilters ? '('+numFilters+')' : '';
                let visible = 0;

                rows.forEach(row => {
                    // When there is an exact alias, skip incidental matches such as “shop” in “workshop”.
                    const text = words(row.dataset.search);
                    const inText = related.length
                        ? (' ' + text.replace(/[^a-z0-9]+/g, ' ') + ' ').includes(' ' + query + ' ')
                        : text.includes(query);
                    const matches = (!query || related.includes(row) || inText)
                        && (!values.category || row.dataset.category === values.category)
                        && (!values.integration || normalize(row.dataset.integration).split('|').includes(values.integration))
                        && (!values.setup || row.dataset.setup === values.setup)
                        && (!values.industry || normalize(row.dataset.industry).split('|').includes(values.industry));
                    row.hidden = !matches;
                    row.querySelector('a').search = params.toString();
                    if (matches) visible += 1;
                });

                const sorted = [...rows].sort((left, right) => {
                    if (mode === 'name') return left.dataset.name.localeCompare(right.dataset.name);
                    if (mode === 'effort') return left.dataset.setup.localeCompare(right.dataset.setup) || left.dataset.name.localeCompare(right.dataset.name);
                    return Number(related.includes(right)) - Number(related.includes(left))
                        || Number(left.dataset.position) - Number(right.dataset.position);
                });
                sorted.forEach(row => list?.appendChild(row));

                count.textContent = visible === 1 ? '1 branch' : visible+' branches';
                if (empty) empty.hidden = visible !== 0;

                const url = new URL(window.location.href);
                url.search = params.toString();
                if (url.href !== window.location.href) window.history.replaceState(window.history.state, '', url);
            };

            let timer;
            search?.addEventListener('input', () => {
                clearTimeout(timer);
                timer = window.setTimeout(apply, 120);
            });
            filters.forEach(control => control.addEventListener('change', apply));
            sort?.addEventListener('change', apply);
            root.querySelectorAll('[data-explorer-clear]').forEach(button => button.addEventListener('click', () => {
                if (search) search.value = '';
                filters.forEach(control => control.value = '');
                if (sort) sort.value = 'recommended';
                apply();
                search?.focus();
            }));
            apply();
        })();
    </script>
</body>
</html>
