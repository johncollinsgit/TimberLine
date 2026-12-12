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
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h1 class="text-2xl font-semibold text-zinc-950">Workspaces</h1>
                <a href="{{ route('landlord.tenants.create') }}" class="ws-directory-add">
                    <flux:icon.plus class="size-4" aria-hidden="true" />
                    Add workspace
                </a>
            </div>

            <form data-directory-filter method="GET" action="{{ route('landlord.tenants.index') }}" class="mt-4 flex flex-wrap items-end gap-3 text-sm">
                <label class="ws-directory-query">
                    Search by name
                    <span class="ws-directory-search">
                        <flux:icon.magnifying-glass class="size-5 shrink-0" aria-hidden="true" />
                        <input type="search" name="q" value="{{ $search }}" maxlength="120" enterkeyhint="search"
                            placeholder="Workspace name or slug" autocomplete="off" aria-controls="directory-results">
                    </span>
                </label>
                <label class="ws-directory-filter">
                    Status
                    <select name="onboarding_filter" class="rounded-lg border border-zinc-300 px-2 py-1" onchange="this.form.requestSubmit()">
                        @foreach ($onboardingFilterOptions as $value => $label)
                            <option value="{{ $value }}" @selected($activeOnboardingFilter === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <a data-clear-filters href="{{ route('landlord.tenants.index') }}" @if($search === '' && $activeOnboardingFilter === 'all') hidden @endif>Clear filters</a>
                <noscript><button type="submit">Apply</button></noscript>
            </form>
            <fieldset class="ws-directory-view">
                <legend class="sr-only">Directory layout</legend>
                <label><input type="radio" name="directory-layout" value="grid" checked><span>Grid</span></label>
                <label><input type="radio" name="directory-layout" value="list"><span>List</span></label>
            </fieldset>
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
