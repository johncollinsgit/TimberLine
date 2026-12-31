@extends('marketplace.management-layout', ['consoleRole'=>'maker','consoleContext'=>$maker->name,'consoleBase'=>'/maker/'.$maker->id,'consoleTab'=>'profile','consoleTitle'=>'Shop launch'])
@section('title','Shop launch')
@push('head')
<link rel="stylesheet" href="/images/marketplace/maker-start.css?v=1">
@endpush
@section('content')
@php
    $link = fn ($name) => route('marketplace.public.maker.'.$name, $maker->id);
    $approved = $maker->status === 'approved';
@endphp
<main class="maker-start">
    <div class="start-heading"><h1>Shop launch</h1><a href="{{ $link('dashboard') }}">Dashboard</a></div>
    <div class="start-cols">
        <section class="start-card">
            @include('marketplace.partials.shop-window', ['editor'=>true, 'shopAction'=>$link('shop-preview'), 'shopLabel'=>$approved?'View public shop':'Preview shop'])
            <div class="start-links">
                <a href="{{ $link('profile.edit') }}">Edit banner</a>
                <a href="{{ $link('dashboard') }}?tab=products">Manage products</a>
            </div>
        </section>
        <section class="start-card start-inset start-catalog">
            <h2>Product options</h2>
            <div class="start-counts">
                @foreach(['saved'=>'Saved', 'published'=>'Public', 'stocked'=>'Public with stock'] as $key=>$label)
                    <div><b>{{ $report[$key] }}</b>{{ $label }}</div>
                @endforeach
            </div>
        </section>
        <section class="start-card start-inset start-next">
            <h2>{{ $report['tasks'] ? 'Next steps' : 'Shop setup' }}</h2>
            @foreach($report['tasks'] as [$step,$url])
                @if($url)
                    <a class="start-task {{ $report['next'][0] === $step ? 'button' : '' }}" href="{{ $url }}">{{ $step }}</a>
                @else
                    <div class="start-task">{{ $step }} <small>{{ $step === 'Stripe verification' ? 'In progress' : 'Markets & Makers' }}</small></div>
                @endif
            @endforeach
            @if(!$report['tasks'])<a class="start-task" href="{{ $link('setup') }}">Review selling options</a>@endif
            @if($reminder || ($report['next'] && \App\Services\Marketplace\MakerSetupReminder::available()))
                <form method="post" action="{{ $link('guide.remind') }}">@csrf
                    <button class="start-reminder" name="remind" value="{{ $reminder ? 0 : 1 }}">{{ $reminder ? 'Cancel email reminder' : 'Email me a reminder tomorrow' }}</button>
                </form>
            @endif
        </section>
    </div>
    <section class="start-card start-inset">
        <div class="start-heading">
            <h2>Introduce your shop</h2>
            @if($approved)<a href="{{ $link('update') }}?welcome=1">Edit post</a>@endif
        </div>
        <p class="start-intro">{{ \App\Services\Marketplace\MakerStudioKit::forOwner(request(),$maker)?->introduction ?? app(\App\Services\Marketplace\ShopWindow::class)->introduction($maker) }}</p>
        @php($editorial = array_intersect_key($features, config('marketplace-makers.'.$maker->slug.'.clips', [])))
        @if($editorial)
            <div class="start-clips">
                @foreach($editorial as $slug=>$clip)
                    <a href="{{ route('marketplace.public.maker.feature', [$maker->slug,$slug]) }}"><img alt="" src="{{ \App\Services\Marketplace\MakerFeatures::artwork($maker, $slug.'.jpg') }}">{{ $clip['title'] }}</a>
                @endforeach
            </div>
        @elseif($photos->isNotEmpty())
            <h3>Clip drafts</h3>
            <div class="start-clips">
                @foreach(['Meet the shop','Up close','From the collection'] as $slot=>$label)
                    <button type="button" data-clip="{{ $slot }}" aria-haspopup="dialog"><img src="{{ $photos[$slot % $photos->count()]['src'] }}" alt="" referrerpolicy="no-referrer">{{ $label }}</button>
                @endforeach
            </div>
            <dialog aria-label="Private Clip preview" class="start-movie">
                <div><a data-product target="_blank" rel="noopener noreferrer">View product</a><button type="button" data-stop>Close</button></div>
                <canvas width="720" height="1280" role="img" aria-label="Shop clip preview"></canvas>
                <div><button type="button" data-play>Replay</button><button class="button" data-export type="button" hidden>Save video</button></div>
                <p role="status"></p>
            </dialog>
            @push('scripts')
            <script type="module">
                import {attach} from '/images/marketplace/maker-start.js?v=1';
                attach(@js($maker->name), @js($photos), @js($frame['town']));
            </script>
            @endpush
        @endif
    </section>
</main>
@endsection
