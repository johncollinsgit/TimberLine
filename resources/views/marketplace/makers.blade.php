@extends('marketplace.layout')
@section('title', 'Meet the makers')
@section('content')
<div class="page-shell makers-section craft-directory">
    <div class="heading-row">
        <h1>Meet the makers</h1>
        <a class="text-link" href="{{ route('marketplace.public.sell') }}">Open your shop →</a>
    </div>
    <h2 class="sr-only">Maker profiles</h2>
    <div class="maker-grid">
        @forelse($makers as $maker)
            <a class="maker-story" href="{{ route('marketplace.public.maker', $maker->slug) }}">
                @include('marketplace.partials.craft-avatar')
                <div>
                    <h3>{{ $maker->name }}</h3>
                    @if($maker->city)<small>{{ $maker->city }}</small>@endif
                    <p>{{ Str::limit($maker->story, 120) }}</p>
                </div>
            </a>
        @empty
            <p>Maker applications are open.</p>
        @endforelse
    </div>
    {{ $makers->links() }}
</div>
@endsection
