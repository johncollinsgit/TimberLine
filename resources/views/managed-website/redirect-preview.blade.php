<x-layouts::app.sidebar title="Review redirects">
    <flux:main>
        <main class="mx-auto max-w-2xl space-y-4">
            <h1 class="text-2xl font-semibold">Review redirects</h1>
            <p>{{ $site->tenant->name }} · {{ count($rows) }} {{ Str::plural('link', count($rows)) }} · Goes live when published</p>
            <form method="POST" action="{{ route('managed-website.redirects.save', ['tenant_id' => $site->tenant_id]) }}">
                @csrf
                <input type="hidden" name="site_version" value="{{ $site->draft_site_version_id }}">
                <input type="hidden" name="action" value="import">
                <div class="divide-y overflow-hidden rounded-xl border bg-white">
                    @foreach ($rows as $from => $to)
                        <div class="grid gap-1 break-all p-3 text-sm sm:grid-cols-2">
                            <input type="hidden" name="rows[{{ $loop->index }}][from]" value="{{ $from }}">
                            <input type="hidden" name="rows[{{ $loop->index }}][to]" value="{{ $to }}">
                            <span>From {{ $from }}</span><strong>To {{ $to }}</strong>
                        </div>
                    @endforeach
                </div>
                <div class="mt-4 flex flex-wrap items-center gap-4">
                    <button class="eb-admin-button" type="submit">Add to draft</button>
                    <a class="inline-flex min-h-11 items-center underline" href="{{ route('managed-website.index', ['tenant_id' => $site->tenant_id, 'redirect_page' => 1]) }}#redirects">Cancel</a>
                </div>
            </form>
        </main>
    </flux:main>
</x-layouts::app.sidebar>
