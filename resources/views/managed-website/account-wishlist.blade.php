<section id="wishlist" style="margin-top:32px;scroll-margin-top:72px">
    <h2 style="font:500 28px Georgia,serif;margin:0 0 12px">Wishlist</h2>
    @if(session('wishlist_status'))<p role="status">{{ session('wishlist_status') }}</p>@endif
    @forelse($savedProducts as $saved)
        <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;padding:8px 0;border-top:1px solid #d9ded6">
            <a style="padding:12px 0;overflow-wrap:anywhere;text-decoration:underline" href="{{ route('managed-website.store.products.show', ['handle' => $saved->handle]) }}">{{ $saved->title }}</a>
            <form method="POST" action="{{ route('managed-website.store.wishlist.remove', ['product' => $saved->id]) }}">
                @csrf @method('DELETE')
                <input type="hidden" name="from" value="account">
                <button type="submit" aria-label="Remove {{ $saved->title }} from wishlist" style="background:none;color:inherit;border:1px solid currentColor;border-radius:8px;min-height:44px;padding:8px 16px;font:inherit;cursor:pointer">Remove</button>
            </form>
        </div>
    @empty
        <a style="display:inline-block;padding:12px 0;text-decoration:underline" href="{{ route('managed-website.store.index') }}">Find something to save</a>
    @endforelse
    @if($savedProducts->hasPages())
        <nav aria-label="Wishlist pages" style="display:flex;gap:20px">
            @if($savedProducts->previousPageUrl())<a style="padding:12px 0" href="{{ $savedProducts->previousPageUrl() }}">Previous items</a>@endif
            @if($savedProducts->nextPageUrl())<a style="padding:12px 0" href="{{ $savedProducts->nextPageUrl() }}">More items</a>@endif
        </nav>
    @endif
</section>
