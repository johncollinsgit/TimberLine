<x-layouts::app.sidebar title="Product reviews">
    <flux:main>
        @php($scope = ['tenant' => $site->tenant->slug])
        <main class="eb-inbox mx-auto max-w-3xl space-y-4 pb-8">
            @include('managed-website.catalog.nav')
            <header class="space-y-2">
                <h1 class="text-2xl font-bold">Product reviews</h1>
                <p class="text-sm text-zinc-600">Check for personal details before publishing. Reviews stay private until you publish them.</p>
            </header>
            <nav class="flex flex-wrap gap-2" aria-label="Review status">
                @foreach(['pending' => 'Pending', 'published' => 'Published', 'hidden' => 'Hidden'] as $key => $label)
                    <a class="inline-flex min-h-11 items-center rounded-xl border px-3 text-sm font-semibold {{ $status === $key ? 'border-emerald-900 bg-emerald-50 text-emerald-950' : 'border-zinc-200' }}" href="{{ route('managed-website.store-reviews.index', $scope + ['status' => $key]) }}" @if($key === $status) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </nav>
            @if(session('status'))<p role="status">{{ session('status') }}</p>@endif
            @if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
            @forelse($reviews as $entry)
                <article class="eb-admin-panel space-y-3 rounded-2xl p-5">
                    <h2 class="break-words text-lg font-semibold">{{ $entry->product?->title ?? 'Unavailable product' }}</h2>
                    <p class="text-sm">{{ $entry->rating }} out of 5 · {{ $entry->created_at->format('M j, Y') }}</p>
                    <p class="whitespace-pre-line break-words">{{ $entry->body }}</p>
                    <form class="grid gap-2 sm:flex" style="grid-template-columns:repeat(auto-fit,minmax(min(100%,128px),1fr))" method="post" action="{{ route('managed-website.store-reviews.moderate', $scope + ['review' => $entry->id]) }}">
                        @csrf
                        <input type="hidden" name="expected" value="{{ $entry->status }}">
                        @if($entry->status !== 'published' && $entry->product?->status === 'active')
                            <button class="min-h-11 w-full rounded-xl bg-emerald-900 px-3 text-sm font-semibold text-white sm:w-auto" name="decision" value="published">Publish review</button>
                        @endif
                        @if($entry->status !== 'hidden')
                            <button class="min-h-11 w-full rounded-xl border border-zinc-400 px-3 text-sm font-semibold sm:w-auto" name="decision" value="hidden">Hide review</button>
                        @endif
                    </form>
                </article>
            @empty
                <div class="eb-admin-panel rounded-2xl p-5">No {{ $status }} reviews. Customers can submit one review per product after a paid order is fulfilled.</div>
            @endforelse
            {{ $reviews->links() }}
        </main>
    </flux:main>
</x-layouts::app.sidebar>
