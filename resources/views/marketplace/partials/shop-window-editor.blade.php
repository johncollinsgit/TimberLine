@php
    $frame = app(\App\Services\Marketplace\ShopWindow::class)->preview($maker);
    $gallery = app(\App\Services\Marketplace\MakerProfile::class);
@endphp
@if($frame['src'])
<section class="window-controls" aria-label="Shop banner">
    <div class="frame-mode" hidden>
        <button type="button" aria-pressed="false" data-width="390">Phone</button>
        <button type="button" aria-pressed="false" data-width="1160">Desktop</button>
    </div>
    <div class="frame-stage">
        @include('marketplace.partials.shop-window', ['editor'=>true])
    </div>
    <form action="{{ route('marketplace.public.maker.profile.save', $maker->id) }}" method="post" data-frame-form>
        @csrf
        @if(count($gallery->photos($maker)) > 1)
            <fieldset class="window-photos"><legend>Cover photo</legend>
                @foreach($gallery->photos($maker) as $photo=>$caption)
                    <label>
                        <input type="radio" name="banner[photo]" value="{{ $photo }}" @checked($photo===$gallery->coverPhotoId($maker))>
                        <img src="{{ route('marketplace.public.maker.photos.preview', [$maker->id,$photo]) }}" alt="{{ $caption }}">
                    </label>
                @endforeach
            </fieldset>
        @endif
        <label>Headline<input type="text" maxlength="76" name="banner[line]" value="{{ $frame['line'] }}"></label>
        <div class="window-pair">
            <label>Left to right<input type="range" min="0" max="100" name="banner[focus]" value="{{ $frame['focus'] }}"></label>
            <label>Up and down<input type="range" min="0" max="100" name="banner[height]" value="{{ $frame['height'] }}"></label>
        </div>
        <fieldset><legend>Shop name on desktop</legend>
            @foreach(['left'=>'Left','right'=>'Right'] as $side=>$label)
                <label><input type="radio" name="banner[side]" value="{{ $side }}" @checked($frame['side']===$side)> {{ $label }}</label>
            @endforeach
        </fieldset>
        <div class="window-save"><a href="#gallery">Add a photo</a><button class="button">Save banner</button></div>
    </form>
</section>
@push('head')
<style>
.window-controls{border:1px solid #deddd1;border-radius:16px;margin-block:18px;background:#fffdf8}
.window-controls .frame-mode:not([hidden]){display:flex;justify-content:center;gap:4px;padding:5px}
.window-controls .frame-mode button{border:0;background:none;border-radius:30px;min-height:44px;color:#184533;padding:8px 18px;font-size:15px;cursor:pointer}
.window-controls .frame-mode button[aria-pressed=true]{background:#e6eddf}
.frame-stage{overflow:hidden;background:#efeee6;display:block}
.frame-stage .shop-window{transform-origin:top left;margin-inline:auto;border-radius:0;height:max-content}
.window-controls fieldset.window-photos{overflow:auto;justify-content:start;min-width:0}
.window-controls fieldset.window-photos label {flex:none;overflow:hidden;position:relative}
.window-controls .window-photos img{width:94px;height:60px;object-fit:cover}
.window-controls .window-photos input{position:absolute;top:4px;left:4px}
.window-controls form{display:grid;gap:15px;padding:18px}
.window-controls .window-pair,.window-controls fieldset,.window-controls .window-save{display:flex;gap:14px;align-items:center;justify-content:space-between;margin:0;padding:0;border:0}
.window-controls .window-pair label,.window-controls fieldset label{flex:1;min-width:0}
.window-controls input[type=range]{accent-color:#23533a;width:100%;padding:0;min-height:44px;cursor:pointer}
.window-controls fieldset label{display:flex!important;flex-direction:row!important;align-items:center;justify-content:center;gap:8px;min-height:44px;background:#f4f2ea;border:1px solid #deddd1;border-radius:12px;cursor:pointer}
.window-controls fieldset label:has(:checked){background:#e9f1e5;border-color:#30573d}
.window-controls fieldset input{width:18px;min-height:0;height:18px;margin:0;accent-color:#215333}
.window-controls legend{font-weight:600;margin-bottom:8px}
.window-controls .window-save a{display:inline-flex;align-items:center;min-height:44px}
</style>
@endpush
@push('scripts')
<script type="module">
    const form = document.querySelector('[data-frame-form]');
    const frame = form.closest('.window-controls').querySelector('[data-frame-preview]');
    const stage = frame.parentElement;
    const group = form.closest('.window-controls').querySelector('.frame-mode');
    let width = window.innerWidth >= 900 ? 1160 : 390;
    function fit() {
        const scale = Math.min(1, stage.clientWidth / width);
        frame.style.width = width + 'px';
        frame.style.maxWidth = 'none';
        frame.style.transform = 'scale(' + scale + ')';
        stage.style.height = Math.ceil(frame.offsetHeight * scale) + 'px';
        for (const button of group.children) button.setAttribute('aria-pressed', String(Number(button.dataset.width) === width));
    }
    for (const button of group.children) button.onclick = () => { width = Number(button.dataset.width); fit(); };
    group.hidden = false;
    let resize;
    const observer = new ResizeObserver(() => {
        cancelAnimationFrame(resize);
        resize = requestAnimationFrame(fit);
    });
    observer.observe(stage);
    observer.observe(frame);
    function showCrop() {
        const values = new FormData(form);
        for (const key of ['focus','height']) frame.style.setProperty('--'+key, values.get('banner['+key+']')+'%');
        const photo = form.querySelector('[name="banner[photo]"]:checked + img');
        if (photo) frame.querySelector('img').src = photo.src;
        frame.dataset.side = values.get('banner[side]');
        frame.querySelector('[data-banner-line]').textContent = values.get('banner[line]');
        fit();
    }
    form.addEventListener('input', showCrop);
    showCrop();
</script>
@endpush
@endif
