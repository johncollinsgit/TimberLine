@extends('marketplace.layout')
@section('title', 'How Markets & Makers began')
@section('public-share')
    @include('marketplace.partials.share-preview', ['share' => [
        'title' => 'How Markets & Makers began',
        'description' => 'We’re John and Sarah Collins. In 2015, we started Modern Forestry, pouring soy candles here in Upstate South Carolina.',
        'images' => ['/images/marketplace/our-story/John-and-Sarah-Modern-Forestry-retouched.webp'],
        'imageAlt' => 'John and Sarah Collins smiling together in front of a wooded hillside.',
        'url' => route('marketplace.public.our-story'),
    ]])
@endsection
@section('content')
<article class="mm-origin" aria-labelledby="origin-title">
    <header>
        <div>
            <div class="origin-place">Greenville <span aria-hidden="true">/</span> South Carolina</div>
            <h1 id="origin-title">How Markets &amp; Makers began</h1>
            <p>We’re John and Sarah Collins. In 2015, we started Modern Forestry, pouring soy candles here in Upstate South Carolina. We wanted to join our friends in the maker community and see what we could build together.</p>
        </div>
        <figure>
            <img src="/images/marketplace/our-story/John-and-Sarah-Modern-Forestry-retouched.webp" width="1445" height="1088"
                 alt="John and Sarah Collins smiling together in front of a wooded hillside." fetchpriority="high" decoding="async">
            <figcaption>John and Sarah Collins, founders of Modern Forestry. From our 2017 archive, retouched.</figcaption>
        </figure>
    </header>

    <section class="origin-reverse">
        <div>
            <h2>Before the doors opened</h2>
            <p>In 2017, we opened our Powdersville studio for Forestry Friday, an evening of live music, food and candle making. A few makers wanted to pour a candle, too, but they needed someone to watch their booths. That April, we invited them to pour their own candles half an hour before guests arrived.</p>
        </div>
        <figure>
            <img src="/images/marketplace/our-story/Forestry-Friday-sign.jpg" width="4029" height="2575"
                 alt="A Modern Forestry candle beside a hand-lettered Forestry Friday sign on a wooden table." loading="lazy" decoding="async">
            <figcaption>Our Forestry Friday sign and a soy candle, from our 2018 archive.</figcaption>
        </figure>
    </section>

    <div class="origin-question">
        <p>That summer in Greenville, we got to thinking about the end of market season. Say you bought a candle in July and burned the last of it in December. How would you find the person who made it?</p>
    </div>

    <section class="origin-emblem">
        <div>
            <h2>An online market for the Upstate</h2>
            <p>On August 9, 2017, we invited Upstate makers to apply for an online market we called Markets &amp; Makers. A week later, makers were adding products. One of our first puzzles was how to offer fine and coarse salt on the same page.</p>
            <p>It took us a few tries to bring that market online. We built the first version with WordPress and WooCommerce and tried Shopify in 2018.</p>
        </div>
        <figure>
            <img src="/images/marketplace/our-story/Markets-and-Makers-2017-emblem.png" width="1114" height="1170"
                 alt="A teal barn and rooster with the original Markets and Makers lettering." loading="lazy" decoding="async">
            <figcaption>The barn and rooster emblem from our August 2017 signup email.</figcaption>
        </figure>
    </section>

    <section class="origin-reverse origin-closing">
        <div>
            <h2>From booth to booth</h2>
            <p>In April 2020, we planned a virtual Forestry Friday at Modern Forestry. Each maker would introduce the next one on Instagram so you could follow along, a little like walking from booth to booth.</p>
            <p>We’re building Markets &amp; Makers for the Upstate. When you turn over that empty candle jar in December, we want you to be able to find the maker you met in July.</p>
            <a class="origin-makers" href="{{ route('marketplace.public.makers') }}">Meet the makers</a>
        </div>
        <figure>
            <img src="/images/marketplace/our-story/John-and-Sarah-Modern-Forestry.jpg" width="1180" height="1158"
                 alt="John and Sarah outdoors, with Sarah wearing a Modern Forestry shirt." loading="lazy" decoding="async">
            <figcaption>The two of us, from our 2019 Modern Forestry archive.</figcaption>
        </figure>
    </section>
</article>
@endsection
