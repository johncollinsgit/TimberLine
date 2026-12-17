<x-layouts::app :title="'Shopify stores'">
    <main class="mx-auto w-full max-w-3xl space-y-4 p-4 sm:p-6">
        <header class="flex flex-wrap items-center justify-between gap-2">
            <h1 class="text-2xl font-semibold">Shopify stores</h1>
            <span class="text-sm font-semibold">{{ $shops->count() }} of {{ $allowance }} stores connected</span>
        </header>
        @if (session('channel_status'))
            <p role="status" class="rounded-xl bg-emerald-50 p-3 text-sm text-emerald-950">{{ session('channel_status') }}</p>
        @endif
        @if ($errors->any())
            <p role="alert" class="rounded-xl bg-rose-50 p-3 text-sm text-rose-900">{{ $errors->first() }}</p>
        @endif

        @if ($installed->isNotEmpty())
            <section class="rounded-xl border border-stone-200 bg-white p-4">
                <h2 class="font-semibold">Shopify app installations</h2>
                @foreach ($installed as $domain)
                    <div class="mt-2 flex flex-wrap items-center justify-between gap-2">
                        <span class="break-all text-sm">{{ $domain }}</span>
                        @if ($configured && ! $connections->contains(fn ($row) => data_get($row->metadata, 'shop_domain') === $domain))
                            <form method="post" action="{{ route('shopify-channels.connect') }}">
                                @csrf
                                <input type="hidden" name="shop_domain" value="{{ $domain }}">
                                <button class="fb-btn fb-btn-secondary min-h-11">Connect this store</button>
                            </form>
                        @endif
                    </div>
                @endforeach
                <p class="mt-2 text-sm text-stone-600">Manage installed apps in Shopify. Adding a connection for the same store uses no extra space.</p>
            </section>
        @endif

        @if ($configured)
            @if ($shops->count() < $allowance)
                <form method="post" action="{{ route('shopify-channels.connect') }}" class="flex flex-col gap-2 rounded-xl border border-stone-200 bg-white p-4 sm:flex-row sm:items-end">
                    @csrf
                    <label class="min-w-0 flex-1 text-sm font-medium">Shopify store address
                        <input name="shop_domain" required maxlength="90" autocapitalize="none" autocomplete="off" spellcheck="false"
                               value="{{ old('shop_domain') }}" placeholder="store-name.myshopify.com"
                               class="mt-1 block min-h-12 w-full rounded-lg border border-stone-300 px-3 text-base">
                    </label>
                    <button class="fb-btn fb-btn-primary min-h-12">Connect store</button>
                </form>
            @else
                <p class="text-sm text-stone-600">Store limit reached. Disconnect a store to free space or request an allowance review.</p>
            @endif
        @else
            <p role="status" class="text-sm">An administrator must finish Shopify authorization setup before new stores can connect.</p>
        @endif

        @if ($connections->isNotEmpty())
            <h2 class="font-semibold">Store connections</h2>
        @endif
        @foreach ($connections as $connection)
            @php($domain = data_get($connection->metadata, 'shop_domain'))
            <article class="min-w-0 space-y-3 rounded-xl border border-stone-200 bg-white p-4">
                <header class="flex flex-wrap items-start justify-between gap-2">
                    <div class="min-w-0">
                        <h3 class="break-words font-semibold">{{ $connection->external_account_label ?: 'Shopify store' }}</h3>
                        <p class="break-all text-sm text-stone-600">{{ $domain }}</p>
                    </div>
                    <span class="text-sm font-semibold">{{ $connection->isConnected() ? 'Connected' : 'Needs review' }}</span>
                </header>
                <div class="flex flex-wrap gap-2">
                    <form method="post" action="{{ route('shopify-channels.test', $connection) }}">
                        @csrf
                        <button class="fb-btn fb-btn-secondary min-h-11">Test connection</button>
                    </form>
                    @if ($configured && $domain)
                        <form method="post" action="{{ route('shopify-channels.connect') }}">
                            @csrf
                            <input type="hidden" name="shop_domain" value="{{ $domain }}">
                            <button class="fb-btn fb-btn-secondary min-h-11">Reconnect</button>
                        </form>
                    @endif
                </div>
                <details>
                    <summary class="flex min-h-11 cursor-pointer items-center text-sm font-semibold text-rose-800">Disconnect store</summary>
                    <p class="mb-2 text-sm">This removes the local connection and pauses workflows that use it. Shopify app installations stay in place.</p>
                    <form method="post" action="{{ route('shopify-channels.disconnect', $connection) }}">
                        @csrf
                        @method('DELETE')
                        <button class="min-h-11 rounded-lg border border-rose-300 px-4 font-semibold text-rose-900">Confirm disconnect</button>
                    </form>
                </details>
            </article>
        @endforeach
    </main>
</x-layouts::app>
