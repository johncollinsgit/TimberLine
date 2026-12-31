@extends('marketplace.layout')
@section('title', 'Private shop preview')
@push('head')<meta name="robots" content="noindex,nofollow">@endpush
@section('content')
<div class="maker-shop-draft" data-private-shop>
    <nav aria-label="Shop preview">
        <a href="{{ route('marketplace.public.maker.dashboard', $maker->id) }}">Dashboard</a>
        <strong>Private preview</strong>
        <a href="{{ route('marketplace.public.maker.profile.edit', $maker->id) }}">Edit profile</a>
    </nav>
    <article class="mm-profile">
        @php($frame = app(\App\Services\Marketplace\ShopWindow::class)->preview($maker))
        @if($frame['src'])
            @include('marketplace.partials.shop-window', ['shopAction'=>$listings->isNotEmpty() ? '#draft-products' : null])
        @else
            @include('marketplace.partials.shop-preview-header')
        @endif
        @if(($bio['practice'] ?? $maker->story) !== $frame['line'])
            <p class="maker-shop-bio">{{ $bio['practice'] ?? $maker->story }}</p>
        @endif
        <div id="draft-products" class="maker-shop-products">
            @forelse($listings as ['item' => $item, 'options' => $options])
                <a href="{{ route('marketplace.public.maker.product-preview', [$maker->id, $item->id, 'from'=>'shop', 'page'=>$listings->currentPage()]) }}">
                    @if($image = $item->editorImages()[0] ?? null)
                        <img src="{{ $image }}" width="300" height="300" alt="" loading="lazy" referrerpolicy="no-referrer">
                    @else
                        <span class="maker-shop-no-photo">Photo needed</span>
                    @endif
                    <strong>{{ $item->title }}</strong>
                    @if($options->min('price_cents'))
                        <span>@if($options->min('price_cents') !== $options->max('price_cents'))From @endif${{ number_format($options->min('price_cents') / 100, 2) }}</span>
                    @endif
                </a>
            @empty
                <a class="button" href="{{ route('marketplace.public.maker.dashboard', ['id'=>$maker->id, 'tab'=>'products', 'new'=>1]) }}#new-product">Add your first product</a>
            @endforelse
        </div>
        {{ $listings->links('marketplace.partials.pagination') }}
    </article>
</div>
@endsection
