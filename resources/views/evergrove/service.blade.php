@extends('evergrove.layout', [
    'title' => $card['name'] ?? ($section === 'pricing' ? 'Plans & pricing' : 'Planning tools'),
    'description' => $card['intro'] ?? null,
])

@section('content')
<div class="wrap detail">
    <a class="back" href="/#services">All services and products</a>
    @if($section === 'pricing')
        <h1>Plans &amp; pricing</h1>
        <div class="actions spaced">
            <a class="cta" href="/tools/project-estimate">Estimate a job</a>
            <a class="plain" href="/book">Discuss a project</a>
        </div>
        @include('evergrove.partials.management')
        @foreach(['media', 'onsite', 'model'] as $key)
            @include('evergrove.partials.rates', ['key' => $key])
        @endforeach
        <section class="panel">
            <h2>Custom software</h2>
            <p>Estimate a portal, an app or a workflow based on the screens and systems you need.</p>
            <div class="actions"><a class="plain" href="/tools/project-estimate?service=software">Estimate a software project</a></div>
        </section>
        @include('evergrove.partials.simple')
        @include('evergrove.partials.enterprise')
        @include('evergrove.partials.rates', ['key' => 'repair'])
    @elseif($section === 'tools')
        <h1>Planning tools</h1>
        <div class="panel rates three">
            @foreach(config('evergrove.tools') as $key => $tool)
                <article class="rate">
                    <h2 class="step-title">{{ $tool['title'] }}</h2>
                    <p class="desc">{{ $tool['summary'] }}</p>
                    <a class="plain" href="/tools/{{ $tool['slug'] }}">Open {{ $key === 'project_estimate' ? 'estimator' : 'calculator' }}</a>
                </article>
            @endforeach
        </div>
    @else
        <section class="intro">
            <div>
                <span class="eyebrow">{{ $section === 'enterprise' ? 'Everbranch Enterprise · Campuses & large businesses' : $card['name'] }}</span>
                <h1>{{ $card['title'] }}</h1>
                <p><span class="wide-copy">{{ $card['intro'] }}</span><span class="phone-copy">{{ $card['phone']['intro'] }}</span></p>
                <div class="actions">
                    @if($section === 'everbranch')
                        <a class="cta" href="{{ $card['extra']['url'] }}" target="_blank" rel="noopener">{{ $card['extra']['label'] }}</a>
                        <button class="plain" data-contact="everbranch">Ask John</button>
                    @elseif($section === 'media')
                        <a class="cta" href="#showcase">Watch demos</a>
                        <a class="plain" href="#cost-media">View media pricing</a>
                    @else
                        <button class="cta" data-contact="{{ $section }}">{{ config('evergrove_site.contacts.'.$section.'.ask') }}</button>
                        @if($section === 'enterprise')
                            <a class="plain" href="#assessment">How the assessment works</a>
                        @elseif(isset($card['extra']))
                            <a class="plain" href="{{ $card['extra']['url'] }}">{{ $card['extra']['label'] }}</a>
                        @endif
                    @endif
                </div>
            </div>
            <img src="{{ $card['pic'] }}" alt="">
        </section>
        @if($section === 'media')
            @include('evergrove.partials.films')
            @foreach(['media', 'onsite', 'model'] as $key)
                @include('evergrove.partials.rates', ['key' => $key])
            @endforeach
        @elseif($section === 'repair')
            @include('evergrove.partials.rates', ['key' => 'repair'])
        @endif
        @if(isset($card['steps']))
            <section class="panel steps">
                @foreach($card['steps'] as $step)
                    <div>
                        <h2 class="step-title">{{ $step['heading'] }}</h2>
                        <p><span class="wide-copy">{{ $step['copy'] }}</span><span class="phone-copy">{{ $step['brief'] ?? $step['copy'] }}</span></p>
                    </div>
                @endforeach
            </section>
        @endif
        @if($section === 'website')
            @include('evergrove.partials.management')
        @elseif($section === 'everbranch')
            @include('evergrove.partials.gallery', ['galleryId' => 'demos'])
            @include('evergrove.partials.simple')
            <div class="actions spaced"><a class="plain" href="/services/enterprise">Working across departments? See Enterprise</a></div>
        @elseif($section === 'enterprise')
            @include('evergrove.partials.assessment')
            @include('evergrove.partials.enterprise')
        @elseif($section === 'software')
            <div class="actions spaced"><a class="plain" href="/#work">Browse our projects</a></div>
            <section class="panel">
                <h2>What would this project cost?</h2>
                <p>Start with a build estimate or check the value of automating one task.</p>
                <div class="actions">
                    <a class="cta" href="/tools/project-estimate?service=software">Project estimator</a>
                    <a class="plain" href="/tools/ai-roi">AI return on investment</a>
                    <a class="plain" href="/tools/automation-savings">Automation savings</a>
                </div>
            </section>
        @endif
    @endif
</div>
@endsection
