<div class="film-nav">
    <button data-scroll="cost-media">Custom video production</button>
    <button data-scroll="cost-onsite">On-site shorts</button>
    <button data-scroll="cost-model">3D product modeling</button>
</div>
<section class="films" id="showcase">
    <h2>See what we can make</h2>
    <p>Two original concept shorts and an interactive 3D model.</p>
    <div class="screening">
        @foreach(config('evergrove_site.films') as $film)
            <article>
                <video width="720" height="1280" aria-label="{{ $film['name'] }} concept short" preload="none" playsinline controls poster="{{ $film['poster'] }}" src="{{ $film['url'] }}"></video>
                <div class="description">
                    <span class="eyebrow">Concept short · 11 sec</span>
                    <h3>{{ $film['name'] }}</h3>
                    <p>{{ $film['caption'] }}</p>
                </div>
            </article>
        @endforeach
        <article class="showroom" id="barrel" aria-labelledby="barrel-heading">
            <div class="barrel-stage" data-raised="/brand/evergrove-site/raised.webp">
                <img src="/brand/evergrove-site/liftPhoto.webp" alt="Convertible Lift Barrel Bar with the door open">
            </div>
            <div class="description">
                <span class="eyebrow">Interactive 3D model</span>
                <h3 id="barrel-heading">Carolina Barrel Company</h3>
                <p role="status">Loading the 3D barrel…</p>
                <div class="barrel-controls">
                    <button type="button" data-door disabled>Open door</button>
                    <button type="button" data-lift disabled>Raise barrel</button>
                </div>
            </div>
        </article>
    </div>
</section>
