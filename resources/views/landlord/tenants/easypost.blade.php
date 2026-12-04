<x-app-layout>
    <x-slot name="header"><h1 class="text-xl font-semibold text-zinc-900">EasyPost connections</h1></x-slot>

    <section aria-labelledby="easypost-directory-title" class="space-y-5 rounded-3xl border border-zinc-200 bg-white p-4 text-zinc-900 shadow-sm sm:p-6">
        <header>
            <a href="{{ route('landlord.tenants.index') }}" class="text-sm font-semibold text-emerald-800 underline underline-offset-4">Tenant directory</a>
            <h2 id="easypost-directory-title" class="mt-3 text-2xl font-semibold">Workspace carrier accounts</h2>
            <p class="mt-2 max-w-2xl text-sm text-zinc-600">Each workspace can connect its own EasyPost account. The last accepted rate shows which account mode returned an approved rate. Native website shipping has a separate rollout.</p>
            <p class="mt-2 text-sm font-medium">Evergrove platform estimates · {{ $platformRates ? 'Connected for workspaces without a saved EasyPost account' : 'Awaiting platform rate credential' }}</p>
        </header>
        <form method="get" action="{{ route('landlord.tenants.easypost') }}" role="search" class="flex flex-wrap items-end gap-2">
            <label class="grow text-sm font-medium sm:grow-0">Find a workspace
                <input type="search" name="q" maxlength="120" value="{{ $search }}" placeholder="Name or slug" class="mt-1 block w-full rounded-lg border border-zinc-300 px-3 py-2 sm:w-64">
            </label>
            <button class="rounded-lg bg-zinc-900 px-4 py-2 text-sm font-semibold text-white" type="submit">Search</button>
            @if($search !== '')
                <a href="{{ route('landlord.tenants.easypost') }}" class="px-2 py-2 text-sm font-semibold text-emerald-800 underline">Clear</a>
            @endif
        </form>

        <div class="space-y-2">
            <div aria-hidden="true" class="hidden gap-3 px-4 text-xs font-semibold text-zinc-500 lg:grid lg:grid-cols-[1.35fr_1.2fr_1fr_1fr_auto]">
                <span>Workspace</span><span>Carrier account</span><span>Last accepted rate</span><span>Native shipping</span><span class="invisible">Workspace setup</span>
            </div>
            @forelse($tenants as $row)
                <article class="rounded-xl border border-zinc-200 px-4 py-3">
                    <div class="grid min-w-0 gap-2 text-sm lg:grid-cols-[1.35fr_1.2fr_1fr_1fr_auto] lg:items-center lg:gap-3">
                        <h3 class="min-w-0 break-words">
                            <a href="{{ route('landlord.tenants.show', ['tenant' => $row['id'], 'tab' => 'applications']) }}" class="font-semibold text-emerald-900 underline underline-offset-2">{{ $row['name'] }}</a>
                            <span class="block text-xs text-zinc-500">{{ $row['slug'] }}</span>
                        </h3>
                        <p><span class="font-medium lg:sr-only">Carrier account </span>{{ $row['account'] }}@if($row['mode']) · {{ $row['mode'] }}@endif
                            @if($row['ownership_review'])<span class="block text-xs font-semibold text-amber-800">Account ownership review required for new rates</span>@endif
                        </p>
                        <p><span class="font-medium lg:sr-only">Last accepted rate </span>{{ $row['last_rate'] ?? 'No rate recorded' }}</p>
                        <p><span class="font-medium lg:sr-only">Native shipping </span>{{ $row['rollout'] }}</p>
                        <div class="lg:min-w-28">
                            @if($row['setup_url'])
                                <a href="{{ $row['setup_url'] }}" class="inline-flex py-1 text-sm font-semibold text-emerald-800 underline underline-offset-4">Workspace setup<span class="sr-only"> for {{ $row['name'] }}</span></a>
                            @endif
                        </div>
                    </div>
                </article>
            @empty
                <p class="rounded-xl border border-dashed border-zinc-300 p-5 text-sm text-zinc-600">No workspaces match this search.</p>
            @endforelse
        </div>
        {{ $tenants->links('pagination::tailwind') }}
    </section>
</x-app-layout>
