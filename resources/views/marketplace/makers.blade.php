@extends('marketplace.layout')
@section('title', 'Meet the makers')
@push('head')
    <link rel="stylesheet" href="/images/marketplace/basket/makers-directory.css?v=shop-covers">
@endpush
@section('content')
<div class="page-shell craft-directory ms-makers">
    <h1>Meet the makers</h1>
    <form method="get" class="ms-find" role="search" action="{{ route('marketplace.public.makers') }}">
        @if($view !== 'all')<input type="hidden" name="view" value="{{ $view }}">@endif
        <input type="search" name="q" value="{{ $term }}" aria-label="Maker or city" placeholder="Maker or city" maxlength="100">
        <button class="button">Search</button>
    </form>
    <div class="directory-filters">
        <nav aria-label="Maker filters">
            @foreach(['all' => 'All makers', 'new' => 'New shops'] + ($hasTown ? ['local' => 'My town'] : []) as $key => $label)
                <a class="button secondary" href="{{ route('marketplace.public.makers', ['view' => $key === 'all' ? null : $key, 'q' => $term === '' ? null : $term]) }}"
                    @if($view === $key) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
        @if($term !== '' && $makers->isNotEmpty())
            <a class="button secondary" href="{{ route('marketplace.public.makers', $view === 'all' ? [] : ['view' => $view]) }}">Clear search</a>
        @endif
    </div>
    <section aria-labelledby="directory-results">
        <h2 id="directory-results" class="sr-only">Maker results</h2>
        @if($makers->isEmpty())
            <div class="directory-no-match">
                <p>{{ $term !== '' ? 'No makers found.' : ($view === 'local' ? 'No makers in your town yet.' : ($view === 'new' ? 'No new shops yet.' : 'No makers listed yet.')) }}</p>
                @if($view !== 'all' || $term !== '')
                    <a class="button secondary" href="{{ route('marketplace.public.makers') }}">Browse all makers</a>
                @endif
            </div>
        @else
            <div class="directory-cards">
                @foreach($makers as $maker)
                    @include('marketplace.partials.directory-maker', ['eager' => $loop->first])
                @endforeach
            </div>
            {{ $makers->links('marketplace.partials.pagination') }}
        @endif
    </section>
    @if($suggested->isNotEmpty())
        <section class="directory-suggestions" aria-labelledby="directory-suggestions">
            <h2 id="directory-suggestions">New shops to try</h2>
            <div class="directory-cards">
                @foreach($suggested as $maker)
                    @include('marketplace.partials.directory-maker', ['eager' => false])
                @endforeach
            </div>
        </section>
    @endif
</div>
@endsection
