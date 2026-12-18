@php
    $redirectErrors = $errors->hasAny(['redirects', 'csv', 'from', 'to', 'rows']);
    $canEditLinks = $isEditorEnabled && $site->draft_site_version_id;
    $saveRedirect = route('managed-website.redirects.save', ['tenant_id' => $tenant->id]);
@endphp
<details id="redirects" class="scroll-mt-20 border-t border-zinc-200 p-4 text-sm" @if(request()->hasAny(['redirect_search','redirect_page']) || $redirectErrors) open @endif>
    <summary class="cursor-pointer py-2 font-semibold">URL redirects ({{ $addressLinks->total() }})</summary>
    @if ($redirectErrors)
        <p tabindex="-1" autofocus role="alert" class="my-2 text-red-800">{{ $errors->first() }}</p>
    @endif
    @if($addressLinks->total() > 0 || request()->filled('redirect_search'))
    <form method="GET" action="{{ route('managed-website.index') }}#redirects" class="my-2 flex flex-wrap gap-2">
        <input type="hidden" name="tenant_id" value="{{ $tenant->id }}">
        <input class="min-h-11 min-w-0 flex-1 rounded-lg border p-2 text-base" name="redirect_search" type="search" maxlength="160" value="{{ request()->string('redirect_search') }}" aria-label="Search redirects" placeholder="Search links">
        <button class="min-h-11 px-2 font-semibold text-emerald-900">Search</button>
    </form>
    @endif
    @if ($canEditLinks)
        <div class="mb-2 flex flex-wrap gap-x-5" x-data="{ panel: '' }">
            <button type="button" class="min-h-11 font-semibold text-emerald-900" @click="panel = panel === 'add' ? '' : 'add'" :aria-expanded="panel === 'add'">Add redirect</button>
            <button type="button" class="min-h-11 font-semibold text-emerald-900" @click="panel = panel === 'csv' ? '' : 'csv'" :aria-expanded="panel === 'csv'">Import CSV</button>
            <form method="POST" action="{{ $saveRedirect }}" class="grid w-full gap-3 pb-3 sm:grid-cols-2" x-cloak x-show="panel === 'add'">
                @csrf
                <input type="hidden" name="site_version" value="{{ $site->draft_site_version_id }}">
                <label>Old path<input name="from" required maxlength="255" placeholder="/pages/our-story" class="mt-1 block min-h-11 w-full rounded-lg border p-2 text-base"></label>
                <label>Send to<input name="to" required maxlength="255" placeholder="/about" class="mt-1 block min-h-11 w-full rounded-lg border p-2 text-base"></label>
                <button name="action" value="add" class="eb-admin-button">Add to draft</button>
            </form>
            <form method="POST" action="{{ $saveRedirect }}" enctype="multipart/form-data" class="grid w-full gap-3 pb-3" x-cloak x-show="panel === 'csv'">
                @csrf
                <input type="hidden" name="site_version" value="{{ $site->draft_site_version_id }}">
                <label>CSV with From and To columns · Up to 200 links
                    <input class="mt-2 block min-h-11 w-full" type="file" accept=".csv,text/csv" name="csv" required>
                </label>
                <button name="action" value="preview" class="eb-admin-button">Review redirects</button>
            </form>
        </div>
    @endif
    @forelse ($addressLinks as $link)
        <div class="flex flex-wrap items-center justify-between gap-x-4 border-t py-2">
            <span class="break-all">{{ $link['from'] }} <strong>redirects to</strong> {{ $link['to'] }}</span>
            @if ($link['state'] === 'Custom')
                @if($canEditLinks)
                    <details class="w-full">
                        <summary class="cursor-pointer py-3 font-semibold text-emerald-900">Edit redirect</summary>
                        <form method="POST" action="{{ $saveRedirect }}" class="flex flex-wrap items-end gap-2">
                            @csrf
                            <input type="hidden" name="site_version" value="{{ $site->draft_site_version_id }}">
                            <input type="hidden" name="from" value="{{ $link['from'] }}">
                            <label class="min-w-0 flex-1">Send to<input class="mt-1 min-h-11 w-full rounded-lg border p-2 text-base" name="to" maxlength="255" required value="{{ $link['to'] }}"></label>
                            <button name="action" value="edit" class="eb-admin-button">Save</button>
                            <button name="action" value="remove" formnovalidate class="min-h-11 px-2 text-red-800" onclick="return confirm('Remove this redirect from the draft?')">Remove</button>
                        </form>
                    </details>
                @endif
            @else
                <a href="{{ $link['edit'] }}" class="inline-flex min-h-11 items-center font-semibold underline" @if(str_starts_with($link['edit'], '#address-')) onclick="const panel = document.querySelector(this.hash + ' details'); if (panel) panel.open = true" @endif>{{ $link['state'] }} · Edit destination</a>
            @endif
        </div>
    @empty
        @if(request()->filled('redirect_search'))<p class="py-2 text-zinc-600">No matching redirects.</p>@endif
    @endforelse
    @if ($addressLinks->hasPages())
        <nav aria-label="Redirect pages" class="flex items-center justify-between gap-2 pt-2">
            @if($addressLinks->previousPageUrl())<a class="py-3 font-semibold underline" href="{{ $addressLinks->previousPageUrl() }}">Previous</a>@endif
            <span>Page {{ $addressLinks->currentPage() }} of {{ $addressLinks->lastPage() }}</span>
            @if($addressLinks->nextPageUrl())<a class="py-3 font-semibold underline" href="{{ $addressLinks->nextPageUrl() }}">Next</a>@endif
        </nav>
    @endif
</details>
