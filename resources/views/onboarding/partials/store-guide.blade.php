@php
    $site = \App\Models\TenantSite::query()->forTenant($tenant)->first();
    $featured = $site ? \App\Models\WebsiteProduct::query()->forTenant($tenant)->where('tenant_site_id', $site->id)
        ->whereIn('status', ['active', 'draft'])->latest('id')->first() : null;
    $photo = data_get($featured?->media, '0');
    $ownedPhoto = is_string($photo) && str_starts_with($photo, '/website-catalog-media/');
    $home = $site?->pages()->where('tenant_id', $tenant->id)->where('page_type', 'home')->first();
    // Initial provisioning and design application both create revisions.
    $events = $site?->publishEvents()->where('tenant_id', $tenant->id);
    $baseline = $events ? (clone $events)->whereIn('event_type', ['site.created', 'site.theme_applied'])->max('id') : null;
    $personalized = $events && $events->where('id', '>', $baseline ?? 0)->where('event_type', 'page.draft_saved')->exists();
    $progress = app(\App\Services\ManagedWebsite\StoreReadiness::class)->forTenant($tenant);
    $location = ['tenant' => $tenant->slug];
    $website = route('managed-website.index', $location);
    $guideSteps = [
        [$featured ? 'Manage products' : 'Add your first product', (bool) $featured, route($featured ? 'managed-website.products.index' : 'managed-website.products.create', $location)],
        ['Personalize your website', $personalized, $home ? route('managed-website.editor', [...$location, 'page' => $home->id]) : $website],
        ['Set up delivery or pickup', $progress['delivery'], $private || !$site ? null : route('managed-website.commerce.shipping', $location)],
        ['Connect payments', $progress['payments'], $private ? null : route('tenant-payments.index', $location)],
        ['Review and launch', $progress['accepting'], $site ? $website.'#store-launch' : null],
    ];
    $next = collect($guideSteps)->first(fn($step) => !$step[1] && $step[2]);
@endphp
<section class="eb-store-guide" aria-label="Your store">
    <div class="eb-store-preview">
        <img src="{{ $ownedPhoto ? $photo : asset('brand/watercolor-home/sunlit-meadow.webp') }}" alt="">
        <div>
            <small>{{ $progress['state'] }}</small>
            <h2>{{ $featured?->title ?? 'Your storefront' }}</h2>
        </div>
        @if($site)
            <a class="fb-btn fb-btn-secondary" href="{{ route('managed-website.preview.shop', $location) }}">Preview store</a>
        @endif
    </div>
    <ol>
        @foreach($guideSteps as [$title, $done, $href])
            <li>
                @if($href)
                    <a href="{{ $href }}" @class(['eb-store-next' => $next && $next[2] === $href])>
                        <span>{{ $title }}</span>@if($done)<small>Done</small>@endif
                    </a>
                @else
                    <div><span>{{ $title }}</span><small>{{ $loop->last ? 'After setup' : 'After activation' }}</small></div>
                @endif
            </li>
        @endforeach
    </ol>
</section>
