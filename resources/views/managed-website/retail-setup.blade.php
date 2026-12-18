@php
    $editorPage = $pages->firstWhere('slug', '/') ?? $pages->first();
    $stepStatus = static fn (bool $done, bool $started = false): string => $done ? '✓' : ($started ? '◐' : '○');
@endphp
<section id="retail-setup" aria-labelledby="retail-setup-heading" class="space-y-4">
    <div class="eb-section-heading"><h2 id="retail-setup-heading">Your shop</h2></div>
    <div class="grid gap-3 sm:grid-cols-2 {{ $privateTrial ? 'xl:grid-cols-4' : 'lg:grid-cols-3' }}">
        <article class="overflow-hidden rounded-[20px] border border-zinc-200 bg-white">

            <div class="space-y-3 p-5"><h3 class="font-semibold"><span aria-label="{{ $retailGuide['photos_ready'] ? 'Done' : ($retailGuide['product_count'] ? 'In progress' : 'Not started') }}">{{ $stepStatus($retailGuide['photos_ready'], $retailGuide['product_count'] > 0) }}</span> Products &amp; photos</h3>
                <p class="text-sm text-zinc-600">{{ $retailGuide['draft_products'] }} drafts · {{ $retailGuide['active_products'] }} active{{ $retailGuide['missing_photos'] > 0 ? ' · '.$retailGuide['missing_photos'].' need a photo' : '' }}. </p>
                @if($retailGuide['can_manage_catalog'])<a class="eb-admin-button w-full justify-center sm:w-auto" href="{{ route('managed-website.products.create', ['tenant' => $tenant->slug]) }}">{{ $retailGuide['product_count'] ? 'Add product' : 'Add your first product' }}</a>@endif
                @if($retailGuide['unpaid_trial'])<a class="inline-flex min-h-11 items-center text-sm font-semibold underline" href="{{ route('self-service.purchase', ['tenant' => $tenant->slug]) }}#activate-plan">Activate plan</a><p class="text-sm text-zinc-600">{{ $retailGuide['can_manage_catalog'] ? 'Activate to publish.' : 'Your drafts are saved. Activate to edit or publish.' }}</p>@elseif(! $retailGuide['can_manage_catalog'])<p class="text-sm text-zinc-600">Catalog editing is paused. Your saved work stays available.</p>@endif
                @if($retailGuide['can_manage_catalog'] && $retailGuide['product_count'])<a class="text-sm font-semibold underline" href="{{ route('managed-website.products.index', ['tenant' => $tenant->slug]) }}">Manage products</a>@endif
            </div>
        </article>
        <article class="overflow-hidden rounded-[20px] border border-zinc-200 bg-white">

            <div class="space-y-3 p-5"><h3 class="font-semibold"><span aria-label="{{ $retailGuide['collections_ready'] ? 'Done' : ($retailGuide['collections'] ? 'In progress' : 'Not started') }}">{{ $stepStatus($retailGuide['collections_ready'], $retailGuide['collections'] > 0) }}</span> Collections</h3>
                <p class="text-sm text-zinc-600">{{ $retailGuide['draft_collections'] }} drafts · {{ $retailGuide['collections'] }} active{{ $retailGuide['missing_collection_photos'] ? ' · '.$retailGuide['missing_collection_photos'].' need a cover' : '' }}{{ $retailGuide['unlinked_collections'] ? ' · '.$retailGuide['unlinked_collections'].' need active products' : '' }}.</p>
                @if($retailGuide['can_manage_catalog'])<a class="eb-admin-button w-full justify-center sm:w-auto" href="{{ route('managed-website.collections.index', ['tenant' => $tenant->slug]) }}">Manage collections</a>@else<p class="text-sm text-zinc-600">{{ $retailGuide['unpaid_trial'] ? 'Your saved collections stay private.' : 'Collection editing is paused.' }}</p>@endif
            </div>
        </article>
        <article class="eb-admin-panel space-y-3 rounded-[20px] p-5"><h3 class="font-semibold"><span aria-label="{{ $retailGuide['has_shop_link'] ? 'Done' : ($retailGuide['active_products'] ? 'In progress' : 'Not started') }}">{{ $stepStatus($retailGuide['has_shop_link'], $retailGuide['active_products'] > 0) }}</span> Menu</h3><p class="text-sm text-zinc-600">{{ $privateTrial ? 'Preview your shop now. Add Shop to your menu when you activate a product.' : 'Add Shop to your draft menu after activating a product. Publish when ready.' }}</p>
            @if($editorPage && $isEditorEnabled)<a class="eb-admin-button w-full justify-center sm:w-auto" href="{{ route('managed-website.editor', ['page' => $editorPage, 'tenant' => $tenant->slug, 'menu' => 1]) }}">Edit menu</a>@endif
        </article>
        <article class="eb-admin-panel space-y-3 rounded-[20px] p-5"><h3 class="font-semibold">Preview</h3><p class="text-sm text-zinc-600">Check products, photos, and options privately. No orders or payments.</p><a class="eb-admin-button w-full justify-center sm:w-auto" href="{{ route('managed-website.preview.shop', ['tenant' => $tenant->slug]) }}">Preview shop</a></article>
        @unless($privateTrial)
        <article class="eb-admin-panel space-y-3 rounded-[20px] p-5"><h3 class="font-semibold"><span aria-label="{{ $retailGuide['payments_ready'] ? 'Done' : 'In progress' }}">{{ $stepStatus($retailGuide['payments_ready'], true) }}</span> Payments</h3><p class="text-sm text-zinc-600">{{ $retailGuide['payments_ready'] ? 'Your business payment account is verified.' : 'Connect your business account. Online payment stays off until setup is verified.' }}</p>
            @if(!$privateTrial && $retailGuide['can_setup_payments'])<a class="eb-admin-button w-full justify-center sm:w-auto" href="{{ route('tenant-payments.index', ['tenant' => $tenant->slug]) }}">Set up payments</a>@else<p class="text-sm text-zinc-600">Payment setup is not available for this workspace yet.</p>@endif
        </article>
        <article class="eb-admin-panel space-y-3 rounded-[20px] p-5">
            <h3 class="font-semibold">Storefront</h3>
            <p class="text-sm text-zinc-600">{{ $publishedHomeAvailable ? 'Site is live. Publish again to update saved changes.' : 'Review the draft and menu before publishing.' }} Online payment can stay off.</p>
            <a class="eb-admin-button w-full justify-center sm:w-auto" href="#website-pages">Review pages</a>
        </article>
        @endunless
    </div>
</section>
