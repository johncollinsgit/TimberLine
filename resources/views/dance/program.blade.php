@extends('dance.layout')

@section('title', $collection['title'])
@section('content')
<main class="collection-page"><div class="container">
    <p class="breadcrumbs"><a href="/#programs">Programs</a><span aria-hidden="true">/</span>{{ $collection['title'] }}</p>
    <section class="collection-head"><div><p class="eyebrow">{{ $collection['label'] }}</p><h1>{{ $collection['title'] }}</h1><p>{{ $collection['description'] }}</p>
        @if($slug === 'camps')<p class="camp-deadline">Tina reviews each family’s camp request. Check your parent portal for her decision.</p>@endif
    </div><img class="{{ $collection['image'] }}" src="/dance/images/{{ $collection['image'] }}.webp" alt="{{ $collection['alt'] }}"></section>
    @if($slug === 'camps')
        <aside class="camp-note"><h2>Summer 2027 planning</h2><p>Tina is considering June 7–11, June 14–18, and July 12–17. Check the age group below for confirmed dates or join the interest list.</p></aside>
    @endif
    <section class="class-choices"><h2>{{ $slug === 'camps' ? 'Choose a camp group' : 'Class options' }}</h2>
    @if($slug === 'co-op')
        <article class="choice"><div><p class="eyebrow">Mt Airy Baptist Church</p><h3>CHEE homeschool group</h3><p>Mondays, 11:00 a.m.–noon. Register and pay directly through the CHEE homeschool group.</p></div></article>
    @endif
    @foreach($choices as $program)
        @php($camp = $camps->get($program['id']))
        @php($closed = $camp && $camp['startDate'] && ! $camp['open'])
        <article @class(['choice', 'camp-choice' => $slug === 'camps'])>
        @if($slug === 'camps')
            <img class="listing-photo" src="/dance/images/{{ $program['photo'] }}.webp" alt="" loading="lazy" width="144" height="144">
        @endif
        <div><p class="eyebrow">{{ $program['ages'] }}</p><h3>{{ $slug === 'camps' ? Str::before($program['title'], ' · ') : $program['title'] }}</h3><p>{{ $program['description'] }}</p>
            @if($camp && $camp['startDate'])
                <p class="choice-time">
                    @if($camp['startDate'] === '2026-12-07' && str_starts_with($program['id'], 'camp-christmas-'))
                        December 7–11, 2026
                    @else
                        Starts {{ \Illuminate\Support\Carbon::parse($camp['startDate'])->format('F j, Y') }}
                    @endif
                    @if($camp['deadline'])
                        · {{ $closed ? 'Requests closed' : 'Request by' }} {{ \Illuminate\Support\Carbon::parse($camp['deadline'])->format('F j, Y') }}
                    @elseif($closed)
                        · Requests closed
                    @else
                        · Accepting requests for Tina to review
                    @endif
                </p>
            @else
                <p class="choice-time">{{ $camp ? 'Dates to be announced' : $program['schedule'] }}@if($program['priceLabel']) · {{ $program['priceLabel'] }}@endif</p>
                @if($program['id'] === 'tuesday-family')
                    <ul class="slot-list">@foreach(\App\Services\Dance\DanceCatalog::sessions() as $slot)<li>{{ $slot['label'] }} · {{ $slot['ages'] }}</li>@endforeach</ul>
                @endif
            @endif
        </div>
        @if(isset($program['registrationUrl']))
            <a class="button wine" href="{{ $program['registrationUrl'] }}">Register with Watershed</a>
        @elseif(! $closed)
            <a class="button wine" href="/family?program={{ $program['id'] }}">{{ $camp && $camp['startDate'] ? 'Request a place' : ($program['kind'] === 'registration' ? 'Family sign-up' : 'Join interest list') }}</a>
        @endif
        </article>
    @endforeach
    </section>
</div></main>
@endsection
