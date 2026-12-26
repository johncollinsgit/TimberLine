@if($top->isNotEmpty() && $stories->onFirstPage())
    <div class="sp-card sp-favorites">
        <a class="sp-see" href="#makers"><h2>@include('marketplace.partials.maker-glyph',['glyph'=>'star'])Top 8</h2><span>See all</span></a>
        <div class="sp-row">
            @foreach($top->take(8) as $maker)
                <a aria-label="{{ $maker->name }}" href="{{ route('marketplace.public.maker',$maker->slug) }}">
                    @include('marketplace.partials.craft-avatar')
                    <span>{{ $maker->name }}</span>
                </a>
            @endforeach
        </div>
    </div>
@endif
