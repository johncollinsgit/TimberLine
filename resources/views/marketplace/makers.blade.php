@extends('marketplace.layout')
@section('title', 'Meet the makers')
@section('content')
<div class="page-shell makers-section craft-directory">
    <div class="heading-row">
        <h1>Meet the makers</h1>
        <a class="text-link" href="{{ route('marketplace.public.sell') }}">Open your shop</a>
    </div>
    <h2 class="sr-only">Maker profiles</h2>
    <div class="maker-grid profile-directory">
        @forelse($makers as $maker)
            <a class="maker-story" href="{{ route('marketplace.public.maker', $maker->slug) }}">
                @if($art = $maker->channelArt())<img class="directory-cover" src="{{ $art }}-cover.webp" alt="" loading="lazy" width="1280" height="488">
                @elseif($maker->image_url)<img class="directory-cover" src="{{ $maker->image_url }}" alt="" loading="lazy" width="600" height="320">
                @else @include('marketplace.partials.craft-avatar') @endif
                <div>
                    <h3>{{ $maker->name }}</h3>
                    @if($maker->city)<small>{{ $maker->city }}</small>@endif
                    <p>{{ Str::limit(app(\App\Services\Marketplace\MakerProfile::class)->biography($maker)['practice'] ?? $maker->story, 150) }}</p>
                </div>
            </a>
        @empty
            <p>Maker applications are open.</p>
        @endforelse
    </div>
    {{ $makers->links('marketplace.partials.pagination') }}
</div>
@endsection
