@push('head')
<style>
.mm-studio .mm-kit{margin:1rem 0 2rem;color:#203e32}
.mm-kit h2,.mm-kit h3{margin:0;line-height:1.2}
.mm-kit h2{font:normal clamp(23px,3vw,30px)/1.2 Georgia,serif}
.mm-kit .mm-kit-list{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:clamp(14px,2vw,25px);margin-top:16px}
.mm-kit .mm-kit-item{min-width:0;display:flex;flex-direction:column;gap:12px;scroll-margin-top:110px}
.mm-kit video{display:block;background:#18372a;width:100%;height:auto;aspect-ratio:9/16;object-fit:contain;border-radius:18px;max-height:60svh}
.mm-kit .mm-kit-item h3{font-family:inherit;font-size:16px;font-weight:600;line-height:1.35}
.mm-kit .mm-kit-actions{display:flex;flex-wrap:wrap;gap:8px;align-items:stretch;margin-top:auto}
.mm-kit .mm-kit-actions form{display:flex;margin:0;flex:1 1 108px}
.mm-kit .mm-kit-actions :is(a,button){flex:1 1 auto;display:inline-flex;justify-content:center;align-items:center;gap:6px;min-height:44px;padding:8px 12px;background:#204a37;border:1px solid transparent;color:white;border-radius:24px;text-decoration:none;font:inherit;font-size:14px;font-weight:600;cursor:pointer}
.mm-kit .mm-kit-actions button,.mm-kit .mm-kit-art a{background:#fffdf8;color:#204a37;border:1px solid #c6d3c7}
.mm-kit .mm-kit-actions :is(a,button):hover{background:#e6ede2;color:#133825}
.mm-kit .mm-kit-art{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);align-items:center;gap:18px;margin:24px 0 6px;padding-top:20px;border-top:1px solid #d8ddcf;scroll-margin-top:110px}
.mm-kit-art img{display:block;width:100%;border-radius:14px;aspect-ratio:3/1;object-fit:cover}
.mm-kit .mm-kit-art .mm-kit-actions{margin-top:12px}
@media(max-width:800px){
.mm-kit .mm-kit-list,.mm-kit .mm-kit-art{grid-template-columns:minmax(0,1fr)}
.mm-kit .mm-kit-item{display:grid;grid-template-columns:minmax(104px,43%) minmax(0,1fr);align-content:center;column-gap:16px;row-gap:10px;grid-template-rows:auto auto}
.mm-kit video{grid-row:1/3;max-height:none}
.mm-kit .mm-kit-item h3{align-self:end}
.mm-kit .mm-kit-item .mm-kit-actions{margin:0;align-self:start;flex-direction:column}
.mm-kit .mm-kit-item form{flex-basis:auto}
}
@media(max-width:370px){.mm-kit .mm-kit-item{display:flex}.mm-kit video{max-height:59svh}.mm-kit .mm-kit-item .mm-kit-actions{flex-direction:row;align-self:stretch}}
</style>
@endpush
@php($kitUrl = fn ($name, $download = false) => route('marketplace.public.maker.videos.file', [$maker->id, $name] + ($download ? ['download' => 1] : [])))
<section class="mm-kit" aria-labelledby="kit-title">
    <h2 id="kit-title">A gift for {{ $maker->name }}</h2>
    <div class="mm-kit-list">
        @foreach($kit->clips as $slot => $clip)
            <article id="clip-{{ $slot }}" class="mm-kit-item">
                <video controls playsinline preload="none" poster="{{ $kitUrl("clip-$slot.jpg") }}" aria-label="{{ $clip['title'] }}" src="{{ $kitUrl("clip-$slot.mp4") }}">
                    <track kind="captions" label="English" srclang="en" src="{{ $kitUrl("clip-$slot.vtt") }}">
                </video>
                <h3>{{ $clip['title'] }}</h3>
                <div class="mm-kit-actions">
                    <a href="{{ $kitUrl("clip-$slot.mp4", true) }}" download aria-label="Download {{ $clip['title'] }}">
                        <svg width="17" height="17" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12m-5-5 5 5 5-5M4 15v5h16v-5"/></svg>
                        Download
                    </a>
                    <form method="post" action="{{ route('marketplace.public.maker.videos.keep', [$maker->id, $slot]) }}">
                        @csrf
                        <input type="hidden" name="version" value="{{ $clip['sha256'] }}">
                        <button type="submit" aria-label="Edit a private draft of {{ $clip['title'] }}">Edit draft</button>
                    </form>
                </div>
            </article>
        @endforeach
    </div>
    <div class="mm-kit-art" id="shop-images">
        <img loading="lazy" src="{{ $kitUrl('banner.png') }}" alt="{{ $maker->name }} shop banner">
        <div>
            <h2>Shop artwork</h2>
            <div class="mm-kit-actions">
                <a href="{{ $kitUrl('banner.png', true) }}" download>Save banner</a>
                <a href="{{ $kitUrl('logo.jpg', true) }}" download>Save logo</a>
                <a href="{{ $kitUrl('phone.jpg') }}">Phone preview</a>
                <a href="{{ $kitUrl('desktop.jpg') }}">Desktop preview</a>
                @if($kit->introduction)
                    <a href="{{ route('marketplace.public.maker.update',['id'=>$maker->id,'welcome'=>1]) }}">Review intro post</a>
                @endif
            </div>
        </div>
    </div>
</section>
