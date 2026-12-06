<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-zinc-900">Workspaces</h1>
    </x-slot>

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

        <section class="rounded-3xl border border-zinc-200 bg-white p-6 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-2xl font-semibold text-zinc-950">Workspace directory</h2>
                <div class="flex flex-wrap gap-x-4 gap-y-2 text-sm font-semibold text-emerald-800">
                    <a href="{{ route('landlord.tenants.create') }}" class="underline underline-offset-4">Create tenant setup plan</a>
                    <a href="{{ route('landlord.tenants.easypost') }}" class="underline underline-offset-4">Review EasyPost connections</a>
                    <a href="{{ route('landlord.dashboard') }}" class="underline underline-offset-4">Back to dashboard</a>
                </div>
            </div>

            <form data-directory-filter method="GET" action="{{ route('landlord.tenants.index') }}" class="mt-4 flex flex-wrap items-center gap-3 text-sm">
                <input type="hidden" name="q" value="{{ $search }}">
                <label class="flex items-center gap-2 text-zinc-700">
                    Onboarding
                    <select name="onboarding_filter" class="rounded-lg border border-zinc-300 px-2 py-1" onchange="this.form.requestSubmit()">
                        @foreach ($onboardingFilterOptions as $value => $label)
                            <option value="{{ $value }}" @selected($activeOnboardingFilter === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <a data-clear-filters href="{{ route('landlord.tenants.index') }}" @if($search === '' && $activeOnboardingFilter === 'all') hidden @endif>Clear filters</a>
                <noscript><button type="submit">Apply</button></noscript>
            </form>
            <div data-directory-results>
                @include('landlord.tenants.partials.directory-results')
            </div>
        </section>

        <details id="create-workspace" @if($errors->hasAny(['name', 'slug', 'primary_contact_email', 'tenant_type', 'role', 'status'])) open @endif class="rounded-3xl border border-zinc-200 bg-white p-6 shadow-sm">
            <summary class="cursor-pointer text-base font-semibold text-zinc-900">Create workspace</summary>
            <p class="mt-1 text-sm text-zinc-600">
                Use the setup plan flow for Shopify, direct, CSV, manual, Square-pending, demo, sandbox, and unknown setup paths.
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
