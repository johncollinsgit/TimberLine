@php
    $homeUrl = rtrim($publicUrl ?? $platformUrl ?? '', '/');
    $workspace = ['tenant' => $tenant->slug];
    $pageLimit = $privateTrial ? data_get($trial, 'limits.website_pages') : null;
@endphp
<section id="website-pages" class="eb-admin-panel" aria-labelledby="website-pages-heading">
    <div class="eb-admin-panel-heading"><h2 id="website-pages-heading">Pages</h2><span>{{ $pages->count() }}{{ $pageLimit ? ' of '.$pageLimit : '' }}</span></div>
    <div class="eb-admin-rows">
        @foreach($pages as $websitePage)
            @php
                $path = \App\Services\ManagedWebsite\WebsitePageAddresses::slug($site, $websitePage);
                $removed = \App\Services\ManagedWebsite\WebsitePageAddresses::hidden($site, $websitePage);
                $params = ['page' => $websitePage] + $workspace;
                $editPage = route($isEditorEnabled ? 'managed-website.editor' : 'managed-website.editor.preview.site', $params);
            @endphp
            <div id="address-{{ $websitePage->id }}" class="border-b border-zinc-100 pb-3 last:border-0">
                <div class="eb-admin-row">
                    <a class="eb-admin-row-main min-w-0" @unless($removed) href="{{ $editPage }}" @endunless><span class="eb-admin-row-icon"><flux:icon.document-text class="size-4" /></span>
                        <span class="min-w-0"><strong>{{ $websitePage->title }}</strong>
                            <small class="break-all">{{ $homeUrl }}/{{ ltrim($path, '/') }}</small>
                            @if($removed)<small>{{ $websitePage->published_version_id ? 'Will go offline on publish' : 'Removed from draft' }}</small>
                            @elseif($websitePage->published_version_id && $path !== $websitePage->slug)<small>Currently live at /{{ $websitePage->slug }}</small>@endif
                        </span>
                    </a>
                    <div class="eb-admin-row-actions">
                        <span data-website-version-history data-history-url="{{ route('managed-website.history.index', $params) }}" data-label="History for {{ $websitePage->title }}"></span>
                        @if(!$removed)<a href="{{ $editPage }}">{{ $isEditorEnabled ? 'Edit' : 'Preview' }}</a>@endif
                        @if(!$removed && $isEditorEnabled)
                            <a href="{{ route('managed-website.editor.preview.site', $params) }}">Preview</a>
                            @if($websitePage->published_version_id && $path !== $websitePage->slug)
                                <form method="POST" action="{{ route('managed-website.pages.address', $params) }}">
                                    @csrf @method('PUT')
                                    <input type="hidden" name="site_version" value="{{ $site->draft_site_version_id }}">
                                    <input type="hidden" name="slug" value="{{ $websitePage->slug }}">
                                    <button type="submit">Use live address</button>
                                </form>
                            @endif
                        @endif
                        @if($isEditorEnabled && $websitePage->slug !== '/')
                            <form method="POST" action="{{ route($removed ? 'managed-website.pages.restore' : 'managed-website.pages.destroy', $params) }}">
                                @csrf
                                @unless($removed) @method('DELETE') @endunless
                                <input type="hidden" name="site_version" value="{{ $site->draft_site_version_id }}">
                                <button type="submit">{{ $removed ? 'Restore' : 'Remove from draft' }}</button>
                            </form>
                        @endif
                    </div>
                </div>
                @if(!$removed && $isEditorEnabled && $websitePage->slug !== '/')
                    <details class="px-4 text-sm" x-data="{ slug: @js($path) }">
                        <summary class="cursor-pointer font-semibold text-emerald-800">Edit page address</summary>
                        <form method="POST" class="mt-2 flex flex-wrap items-end gap-2" action="{{ route('managed-website.pages.address', $params) }}">
                            @csrf @method('PUT')
                            <input type="hidden" name="site_version" value="{{ $site->draft_site_version_id }}">
                            <label>Page address<input class="ml-2 rounded-lg border border-zinc-300 p-2" required name="slug" maxlength="160" pattern="[a-z0-9]+(-[a-z0-9]+)*" value="{{ $path }}" x-model="slug"></label>
                            <button class="eb-admin-button" type="submit">Save address</button>
                        </form>
                        <p class="mt-2 break-all text-zinc-600">{{ $homeUrl }}/<span x-text="slug">{{ $path }}</span></p>
                        <p class="mt-1 text-zinc-600">Published links redirect to the new address when you publish.</p>
                    </details>
                @endif
            </div>
        @endforeach
    </div>
    @if($isEditorEnabled && $pageLimit && $pages->count() >= $pageLimit)
        <p class="p-4 text-sm">Your trial includes {{ $pageLimit }} pages. Edit an existing page or activate your plan for more.</p>
    @elseif($isEditorEnabled)
        <details class="eb-admin-inline-create" x-data="{ slug: '', manual: false }">
            <summary>Add page</summary>
            <form method="POST" action="{{ route('managed-website.pages.store', $workspace) }}">
                @csrf
                <input required name="title" aria-label="Page title" placeholder="Page title" maxlength="190"
                    @input="if(!manual) slug=$event.target.value.toLowerCase().normalize('NFKD').replace(/[\u0300-\u036f]/g,'').replace(/[^a-z0-9]+/g,'-').slice(0,160).replace(/^-|-$/g,'')">
                <input required name="slug" aria-label="Page address" maxlength="160" pattern="[a-z0-9]+(-[a-z0-9]+)*" placeholder="page-address" x-model="slug" @input="manual=true">
                <select name="page_type" aria-label="Page layout"><option value="landing">Landing page</option><option value="services">Services</option><option value="about">About</option><option value="contact">Contact</option><option value="faq">FAQ</option></select>
                <button class="eb-admin-button eb-admin-button--primary" type="submit">Add page</button>
            </form>
            <p class="mt-2 break-all text-sm text-zinc-600">{{ $homeUrl }}/<span x-text="slug"></span></p>
        </details>
    @endif
    <details class="border-t border-zinc-200 p-4 text-sm" x-data="{ term: '' }">
        <summary class="cursor-pointer font-semibold">URL redirects ({{ count($addressLinks ?? []) }})</summary>
        @if(empty($addressLinks))
            <p class="mt-3">When a published address changes, its old link will appear here.</p>
        @else
            <input class="my-3 w-full rounded-lg border p-2" type="search" aria-label="Search redirects" placeholder="Search old or current addresses" x-model="term">
            @foreach($addressLinks as $redirect)
                <div class="flex flex-wrap items-center justify-between gap-2 border-t py-2" x-show="$el.textContent.toLowerCase().includes(term.trim().toLowerCase())">
                    <span class="break-all">{{ $redirect['from'] }} <strong>redirects to</strong> {{ $redirect['to'] }}</span>
                    <a href="{{ $redirect['edit'] }}" class="font-semibold underline">{{ $redirect['state'] }} · Edit destination</a>
                </div>
            @endforeach
        @endif
    </details>
</section>
