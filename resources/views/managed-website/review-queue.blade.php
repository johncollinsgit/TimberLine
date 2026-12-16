<x-layouts::app.sidebar title="Product reviews">
    <flux:main>
        @php($scope = ['tenant' => $site->tenant->slug])
        <main class="mx-auto max-w-3xl space-y-5 pb-12">
            <header class="space-y-2">
                <a class="inline-flex min-h-11 items-center text-sm font-semibold underline" href="{{ route('managed-website.index', $scope) }}#store-launch">Back to Website</a>
                <h1 class="text-3xl font-bold">Product reviews</h1>
                <p class="text-sm text-zinc-600">Reviews stay private until you publish them. Check for personal details before sharing. Only the rating, text, date and verified purchase label appear publicly.</p>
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
                    <form class="flex flex-wrap gap-3" method="post" action="{{ route('managed-website.store-reviews.moderate', $scope + ['review' => $entry->id]) }}">
                        @csrf
                        <input type="hidden" name="expected" value="{{ $entry->status }}">
                        @if($entry->status !== 'published' && $entry->product?->status === 'active')
                            <button class="eb-admin-button min-h-11 w-full justify-center sm:w-auto" name="decision" value="published">Publish review</button>
                        @endif
                        @if($entry->status !== 'hidden')
                            <button class="min-h-11 w-full rounded-xl border border-zinc-400 px-4 font-semibold sm:w-auto" name="decision" value="hidden">Hide review</button>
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
