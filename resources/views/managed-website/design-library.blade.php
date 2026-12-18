@php
    $tenantQuery = ['tenant' => $tenant->slug];
    $previousPaths = \App\Services\ManagedWebsite\WebsitePageAddresses::currentPaths($site, $site->pages);
    $pageAddresses = $site->pages->mapWithKeys(fn ($item) => [
        \App\Services\ManagedWebsite\WebsitePageAddresses::slug($site, $item) => \App\Services\ManagedWebsite\WebsitePageAddresses::hidden($site, $item),
    ]);
    $availablePages = ($privateTrial ?? false) ? max(0, (int) data_get($trial, 'limits.website_pages') - $site->pages->count()) : 50;
@endphp
<section aria-labelledby="theme-library-heading" class="eb-design-library space-y-3">
    <div class="eb-section-heading"><div><h2 id="theme-library-heading">Designs</h2><p>Your live site changes only after publishing.</p></div></div>
    <div class="grid gap-4 lg:grid-cols-2">
        <article class="eb-admin-panel space-y-3 p-5">
            <p class="text-xs font-semibold uppercase tracking-widest text-emerald-800">Current draft</p>
            <h3 class="text-xl font-semibold">{{ data_get($site->draftSiteVersion?->settings, 'theme_name', 'Website') }}</h3>
            <div class="flex flex-wrap gap-2">
                @if($previewPage)<a href="{{ route('managed-website.editor', ['page' => $previewPage] + $tenantQuery) }}" class="eb-admin-button eb-admin-button--primary">Edit design</a>@endif
                <a class="eb-admin-button" href="{{ route('managed-website.themes.download', $tenantQuery) }}">Download theme ZIP</a>
            </div>
            <form method="POST" action="{{ route('managed-website.themes.duplicate', $tenantQuery) }}" class="flex flex-wrap items-center gap-2">
                @csrf
                <input class="min-w-0 flex-1 rounded-lg border p-2 text-sm" type="text" name="name" required maxlength="120" aria-label="Name your saved copy" placeholder="Name your saved copy">
                <button type="submit" class="eb-admin-button">Duplicate draft</button>
            </form>
            <details class="text-sm text-zinc-600"><summary>What’s in the ZIP?</summary>Includes page text, layouts, styles, menus and photos. Keep it private. Your catalog, orders, customers and payment settings stay here.</details>
        </article>
        <article class="eb-admin-panel space-y-3 p-5">
            <h3 class="text-lg font-semibold">Upload a theme</h3>
            <p class="text-sm text-zinc-600">Everbranch or Shopify 2.0 ZIP, up to 50 MiB unpacked.</p>
            <form method="POST" enctype="multipart/form-data" action="{{ route('managed-website.themes.import', $tenantQuery) }}" class="space-y-3">
                @csrf
                <input class="block w-full text-sm" type="file" name="theme" accept=".zip,application/zip" required aria-label="Theme ZIP">
                <button type="submit" class="eb-admin-button">Add to library</button>
            </form>
            <details class="text-sm text-zinc-600"><summary>What can I upload?</summary>Edit theme.json and images in assets. Shopify 2.0 imports include supported home and page sections, columns, FAQs, colors and font styles. Review skipped templates, apps and Liquid in the import notes. Use designs you own or license. New photos count toward storage.</details>
        </article>
    </div>
    @if(count($savedDesigns ?? []))
        <h3 class="font-semibold">Saved designs · {{ $savedDesigns->count() }} of 12</h3>
        @foreach($savedDesigns as $saved)
            @php
                $bundle = $saved->settings['theme_bundle'];
                $savedQuery = ['theme' => $saved->id] + $tenantQuery;
                $choosePages = ($bundle['source'] ?? null) === 'shopify-json';
                $remaining = $availablePages;
            @endphp
            <details class="eb-admin-panel p-5 text-sm" @if($loop->first) open @endif>
                <summary class="cursor-pointer font-semibold">{{ $bundle['name'] }} · {{ count($bundle['pages']) }} {{ count($bundle['pages']) === 1 ? 'page' : 'pages' }} · {{ $saved->created_at->format('M j, Y') }}</summary>
                @if(!empty($bundle['report']))
                    <details class="mt-3 rounded-xl bg-amber-50 px-4 text-amber-950">
                        <summary class="cursor-pointer py-3 font-semibold">Import notes ({{ count($bundle['report']) }})</summary>
                        <ul class="ml-4 max-h-72 list-disc space-y-1 overflow-auto break-words pb-3" tabindex="0">@foreach($bundle['report'] as $note)<li>{{ $note }}</li>@endforeach</ul>
                    </details>
                @endif
                <form method="POST" action="{{ route('managed-website.themes.restore', $savedQuery) }}" class="mt-3 flex flex-wrap items-center gap-3">
                    @csrf
                    <input type="hidden" name="revision" value="{{ $designRevision }}">
                    @if($choosePages)
                        <input type="hidden" name="choose_pages" value="1">
                        <fieldset class="w-full min-w-0">
                            <legend class="font-semibold">Choose pages to restore</legend>
                            <p class="text-zinc-600">Imported styles apply across your draft. Your menu stays the same.</p>
                            @if($privateTrial ?? false)<p class="text-zinc-600">Room for {{ $availablePages }} new {{ $availablePages === 1 ? 'page' : 'pages' }} in your trial.</p>@endif
                            <div class="mt-2 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                                @foreach($bundle['pages'] as $layout)
                                    @php
                                        $destination = $previousPaths[$layout['slug']] ?? $layout['slug'];
                                        $exists = $pageAddresses->has($destination);
                                        $archived = (bool) $pageAddresses->get($destination);
                                        $checked = !$archived && ($exists || $remaining > 0);
                                        if (!$exists && $checked) $remaining--;
                                    @endphp
                                    <label class="flex min-h-11 cursor-pointer items-center gap-3 rounded-lg border px-3 py-2">
                                        <input type="checkbox" name="pages[]" value="{{ $layout['slug'] }}" @checked($checked) @disabled($archived || (!$exists && !$availablePages))>
                                        <span class="min-w-0 break-words">{{ $layout['title'] }} · {{ count($layout['blocks']) }} sections
                                            <span class="block text-xs text-zinc-600">{{ $archived ? 'Restore archived page first' : ($exists ? 'Replace draft' : 'New page') }} · /{{ ltrim($destination, '/') }}</span>
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>
                    @else
                        <div class="flex w-full flex-wrap gap-2">
                            @foreach($bundle['pages'] as $layout)
                                <span class="break-all rounded-lg bg-zinc-100 px-3 py-1">{{ $layout['title'] }} · {{ count($layout['blocks']) }} sections · /{{ ltrim($previousPaths[$layout['slug']] ?? $layout['slug'], '/') }}</span>
                            @endforeach
                        </div>
                    @endif
                    <label><input type="checkbox" name="confirmed" value="1" required> Replace matching drafts and keep a backup</label>
                    <button type="submit" class="eb-admin-button eb-admin-button--primary">Restore to draft</button>
                    <a class="eb-admin-button" href="{{ route('managed-website.themes.download', $savedQuery) }}">Download ZIP</a>
                </form>
                <div class="mt-4 flex flex-wrap items-start gap-3 border-t pt-3">
                    <form method="POST" action="{{ route('managed-website.themes.rename', $savedQuery) }}" class="flex flex-wrap gap-2">
                        @csrf
                        <input class="min-w-0 rounded-lg border p-2" name="name" value="{{ $bundle['name'] }}" aria-label="Saved design name" required maxlength="120">
                        <button type="submit" class="eb-admin-button">Rename</button>
                    </form>
                    <form method="POST" action="{{ route('managed-website.themes.duplicate', $tenantQuery) }}">
                        @csrf
                        <input type="hidden" name="theme" value="{{ $saved->id }}">
                        <input type="hidden" name="name" value="{{ mb_substr('Copy of '.$bundle['name'], 0, 120) }}">
                        <button type="submit" class="eb-admin-button">Duplicate</button>
                    </form>
                    <details><summary class="cursor-pointer p-2 text-rose-800">Remove copy</summary>
                        <form method="POST" action="{{ route('managed-website.themes.remove', $savedQuery) }}">
                            @csrf @method('DELETE')
                            <label><input type="checkbox" name="confirmed" value="1" required> Permanently remove this saved copy</label>
                            <button class="eb-admin-button">Confirm removal</button>
                        </form>
                    </details>
                </div>
            </details>
        @endforeach
    @endif
    <h3 class="font-semibold">Starter designs</h3>
    <div class="eb-theme-list">
        @foreach($themes as $theme)
            <article class="eb-theme-row">
                <img src="{{ $theme['thumbnail'] }}" alt="" loading="lazy" class="h-20 w-28 rounded-xl object-cover">
                <span><strong>{{ $theme['name'] }}</strong><small>{{ $theme['description'] }}</small></span>
                <form method="POST" action="{{ route('managed-website.themes.apply', $tenantQuery) }}">
                    @csrf
                    <input type="hidden" name="theme_key" value="{{ $theme['key'] }}">
                    <input type="hidden" name="revision" value="{{ $designRevision }}">
                    <label class="flex gap-2 text-xs"><input type="checkbox" name="replace_confirmed" value="1" required> Replace draft content and keep a copy</label>
                    <button class="eb-admin-button" type="submit">Replace design</button>
                </form>
            </article>
        @endforeach
    </div>
</section>
