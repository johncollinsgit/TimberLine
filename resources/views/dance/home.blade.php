@extends('dance.layout')

@section('content')
<main class="home">
    <section class="hero" aria-labelledby="hero-title">
        <picture class="hero-art">
            <source media="(max-width: 660px)" srcset="/dance/images/hero-stage.webp">
            <img src="/dance/images/hero-wide.webp" alt="A dancer sweeps plum-colored fabric overhead on a midnight-blue stage." fetchpriority="high" width="1920" height="900">
        </picture>
        <div class="container hero-inner"><div class="hero-copy">
            <p class="eyebrow hero-kicker">Dance classes &amp; seasonal camps</p>
            <h1 id="hero-title">Dance &amp; Sign<br><em>with Tina.</em></h1>
            <p class="hero-intro">From first ballet steps to stories told in sign, find a class for your dancer with Tina Collins.</p>
            <div class="hero-actions"><a class="button blush" href="#programs">Explore programs</a><a class="hero-text-link" href="#schedule">Weekly schedule</a></div>
        </div></div>
    </section>
    <aside class="weekly-strip" aria-label="Tuesday private lessons"><div class="container weekly-inner">
        <div class="weekly-title"><strong>Tuesday family lessons</strong></div>
        <span class="weekly-stat">12:30 or 1:00 p.m.</span><span class="weekly-stat">$20 per family / week</span>
        <a class="inline-link" href="/family?program=tuesday-family">View sessions</a>
    </div></aside>
    <section class="programs container" id="programs" aria-labelledby="program-title">
        <div class="section-intro"><div><p class="eyebrow">Classes &amp; camps</p><h2 id="program-title">Find your class.</h2></div>
            <p>Choose a program to explore age groups,<br class="desktop-break"> lesson details, and family sign-up.</p>
        </div>
        <div class="program-grid">
        @foreach($collections as $slug => $collection)
            @php($photo = $collection['cardPhoto'] ?? $collection)
            <a class="program-card" href="/programs/{{ $slug }}">
                <div class="card-photo {{ $photo['image'] }}"><img loading="lazy" src="/dance/images/{{ $photo['image'] }}.webp" alt="{{ $photo['alt'] }}" width="640" height="480"></div>
                <div class="card-body"><p class="eyebrow">{{ $collection['label'] }}</p><h3>{{ $collection['title'] }}</h3><p class="card-description">{{ $collection['description'] }}</p>
                    <span class="card-link">{{ $slug === 'camps' ? 'Explore camps' : 'Explore classes' }}</span>
                </div>
            </a>
        @endforeach
        </div>
    </section>

    <section class="schedule-section" id="schedule" aria-labelledby="schedule-title"><div class="container">
        <div class="section-intro"><div><p class="eyebrow">In the studio &amp; community</p><h2 id="schedule-title">The teaching week.</h2></div></div>
        <div class="schedule-list">
        @foreach($weeklyClasses as $lesson)
            <article class="schedule-row">
                <img class="listing-photo" src="/dance/images/{{ $lesson['photo'] }}.webp" alt="" loading="lazy" width="144" height="144">
                <div class="schedule-day"><time datetime="{{ $lesson['nextStart']->toIso8601String() }}">{{ $lesson['nextStart']->format('l, M j') }}</time><span>{{ $lesson['time'] }}</span></div>
                <div class="schedule-class"><h3>{{ $lesson['title'] }}</h3><p>{{ $lesson['details'] }}</p></div>
                <div class="schedule-register">@if($lesson['note'])<p>{{ $lesson['note'] }}</p>@endif
                    @isset($lesson['href'])<a class="inline-link" href="{{ $lesson['href'] }}" aria-label="Sign up for {{ $lesson['title'] }}">{{ $lesson['linkLabel'] ?? 'Family sign-up' }}</a>@endisset
                </div>
            </article>
        @endforeach
        </div>
    </div></section>

    <section id="about" class="about"><div class="container about-inner">
        <figure class="portrait"><img src="/dance/images/tina-collins.webp" alt="Tina Collins" loading="lazy" width="640" height="934"></figure>
        <div class="about-copy"><p class="eyebrow">Meet your instructor</p><h2>Tina Collins</h2>
            <p>Tina teaches ballet, tap, and American Sign Language. Her classes bring together young dancers, families, and residents at the Barclay.</p>
            <p>Her coaching practice also includes acting, voiceover, interpretation, and dialect. If you’re choosing between groups, reach out to Tina about the right fit for your dancer.</p>
            <a class="button wine" href="https://www.dialectcoachtina.com/contact">Contact Tina</a>
        </div>
    </div></section>
</main>
@endsection
