<x-app-layout title="Workspaces">
    <div class="space-y-6">
        @if (session('status'))
            <section class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">
                {{ session('status') }}
            </section>
        @endif

        @if ($errors->any())
            <section class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900">
                <p class="font-semibold">We could not save one or more changes.</p>
                <ul class="mt-2 list-disc space-y-1 pl-5 text-xs">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </section>
        @endif

        <section class="ws-directory">
            <div class="ws-directory-heading">
                <div>
                    <span class="ws-directory-kicker">Everbranch Admin</span>
                    <h1>Workspaces</h1>
                    <p>{{ number_format($directoryCounts['all']) }} {{ Str::plural('workspace', $directoryCounts['all']) }} · {{ number_format($directoryCounts['needs_attention']) }} {{ $directoryCounts['needs_attention'] === 1 ? 'needs' : 'need' }} your attention</p>
                </div>
                <a href="{{ route('landlord.tenants.create') }}" class="ws-directory-add" aria-label="Add workspace">
                    <flux:icon.plus class="size-5" aria-hidden="true" />
                    <span>Add workspace</span>
                </a>
            </div>
            <div class="ws-directory-tools">
                <nav class="ws-directory-tabs" aria-label="Workspace filters">
                    @foreach (['all' => 'All', 'needs_attention' => 'Needs attention', 'pinned' => 'Pinned'] as $filter => $label)
                        <a data-directory-tab href="{{ route('landlord.tenants.index', array_filter(['q' => $search, 'onboarding_filter' => $filter === 'all' ? '' : $filter], fn ($value) => $value !== '')) }}"
                            @if($activeOnboardingFilter === $filter) aria-current="page" @endif>
                            {{ $label }} <span>{{ number_format($directoryCounts[$filter]) }}</span>
                        </a>
                    @endforeach
                    <label class="ws-directory-filter" title="More status filters">
                        <span class="sr-only">Filter by status</span>
                        <flux:icon.adjustments-horizontal class="size-5" />
                        <select name="onboarding_filter" form="workspace-filter" onchange="this.form.requestSubmit()">
                            @foreach ($onboardingFilterOptions as $value => $label)
                                <option value="{{ $value }}" @selected($activeOnboardingFilter === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                </nav>
                <div class="ws-directory-controls">
                    <form id="workspace-filter" data-directory-filter method="GET" action="{{ route('landlord.tenants.index') }}">
                        <label class="ws-directory-search">
                            <flux:icon.magnifying-glass class="size-5" aria-hidden="true" />
                            <span class="sr-only">Search by name or workspace slug</span>
                            <input type="search" name="q" value="{{ $search }}" maxlength="120" enterkeyhint="search"
                                placeholder="Search workspaces" autocomplete="off" aria-controls="directory-results">
                            <kbd aria-hidden="true">/</kbd>
                        </label>
                        <noscript><button type="submit">Apply</button></noscript>
                    </form>
                    <fieldset class="ws-directory-view">
                        <legend class="sr-only">Directory layout</legend>
                        <label><input type="radio" name="directory-layout" value="grid" checked><span><flux:icon.squares-2x2 class="size-5" /><span class="sr-only">Grid</span></span></label>
                        <label><input type="radio" name="directory-layout" value="list"><span><flux:icon.list-bullet class="size-5" /><span class="sr-only">List</span></span></label>
                    </fieldset>
                </div>
            </div>
            <div class="ws-directory-applied">
                @if(!array_key_exists($activeOnboardingFilter, $directoryCounts))
                    <span>{{ $onboardingFilterOptions[$activeOnboardingFilter] }}</span>
                @endif
                <a data-clear-filters href="{{ route('landlord.tenants.index') }}" @if($search === '' && $activeOnboardingFilter === 'all') hidden @endif>Clear filters</a>
            </div>
            <div id="directory-results" data-directory-results>
                @include('landlord.tenants.partials.directory-results')
            </div>
            <footer class="ws-directory-footer">
                <p>Health covers workspace access and reported connection issues. Check Website inside each workspace for publishing and checkout status.</p>
                <a href="{{ route('landlord.tenants.easypost') }}">Review EasyPost connections</a>
            </footer>
        </section>

        <details id="create-workspace" @if($errors->hasAny(['name', 'slug', 'primary_contact_email', 'tenant_type', 'role', 'status'])) open @endif class="rounded-3xl border border-zinc-200 bg-white p-6 shadow-sm">
            <summary class="cursor-pointer text-base font-semibold text-zinc-900">Manual workspace setup</summary>
            <p class="mt-1 text-sm text-zinc-600">
                Use Add workspace for guided setup. This form creates a workspace directly.
            </p>

            <form method="POST" action="{{ route('landlord.tenants.store') }}" class="mt-4 space-y-3">
                @csrf
                <label class="block text-sm text-zinc-700">
                    Name
                    <input type="text" name="name" value="{{ old('name') }}" required class="mt-1 w-full rounded-xl border border-zinc-300 px-3 py-2 text-sm text-zinc-900">
                </label>
                <label class="block text-sm text-zinc-700">
                    Primary contact email
                    <input type="email" name="primary_contact_email" value="{{ old('primary_contact_email') }}" class="mt-1 w-full rounded-xl border border-zinc-300 px-3 py-2 text-sm text-zinc-900">
                </label>
                <div class="grid gap-3 sm:grid-cols-3">
                    <label class="block text-sm text-zinc-700">
                        Tenant type
                        <select name="tenant_type" class="mt-1 w-full rounded-xl border border-zinc-300 px-3 py-2 text-sm text-zinc-900">
                            @foreach ($tenantTypeOptions as $value => $label)
                                <option value="{{ $value }}" @selected(old('tenant_type', $defaultTenantType) === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="block text-sm text-zinc-700">
                        Role
                        <select name="role" class="mt-1 w-full rounded-xl border border-zinc-300 px-3 py-2 text-sm text-zinc-900">
                            @foreach ($tenantRoleOptions as $value => $label)
                                <option value="{{ $value }}" @selected(old('role', $defaultTenantRole) === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="block text-sm text-zinc-700">
                        Status
                        <select name="status" class="mt-1 w-full rounded-xl border border-zinc-300 px-3 py-2 text-sm text-zinc-900">
                            @foreach ($tenantStatusOptions as $value => $label)
                                <option value="{{ $value }}" @selected(old('status', $defaultTenantStatus) === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>

                <details class="rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2">
                    <summary class="cursor-pointer text-xs font-semibold uppercase tracking-[0.16em] text-zinc-500">Advanced settings</summary>
                    <label class="mt-3 block text-sm text-zinc-700">
                        Slug (optional)
                        <input type="text" name="slug" value="{{ old('slug') }}" class="mt-1 w-full rounded-xl border border-zinc-300 px-3 py-2 text-sm text-zinc-900" placeholder="example-tenant">
                    </label>
                </details>

                <div class="flex justify-end">
                    <button type="submit" class="rounded-xl bg-zinc-900 px-4 py-2 text-xs font-semibold text-white hover:bg-zinc-800">Create tenant</button>
                </div>
            </form>
        </details>

    </div>
</x-app-layout>
