<section class="day-block day-discover" aria-label="Fresh from the makers">
    <div class="day-heading"><h2>Fresh from the makers</h2><a class="day-soft" href="{{ route('marketplace.public.makers') }}">All makers</a></div>
    <div class="day-grid">
        @foreach($marketPicks as $pick)
            @php
                $entry = $pick['item'];
                if ($pick['kind'] === 'listing') {
                    $tile = ['title'=>$entry->title, 'photo'=>$entry->images[0], 'name'=>$entry->maker->name,
                        'url'=>route('marketplace.public.product',$entry->slug), 'price'=>$entry->price_cents];
                } elseif ($pick['kind'] === 'store') {
                    $option = $entry['selected'];
                    $tile = ['title'=>$option->title, 'photo'=>$option->snapshot['photo'], 'name'=>$option->maker->name,
                        'url'=>route('marketplace.public.selected-catalog.visit',$option->id), 'price'=>$option->snapshot['price_cents'], 'from'=>$entry['from']];
                } else {
                    $tile = $entry;
                }
            @endphp
            <article class="day-find">
                <a href="{{ $tile['url'] }}">
                    <img src="{{ $tile['photo'] }}" alt="" width="360" height="360" loading="lazy">
                    <strong>{{ $tile['title'] }}</strong>
                    <span>@isset($tile['price']){{ !empty($tile['from'])?'From ':'' }}&#36;{{ number_format($tile['price']/100,2) }}@else{{ $tile['caption'] }}@endisset</span>
                </a>
                <a class="day-by" href="{{ route('marketplace.public.maker',$pick['maker']) }}">{{ $tile['name'] }}</a>
            </article>
        @endforeach
    </div>
    @if($marketPicks->count()>4)
        <button class="day-soft" hidden type="button" data-all-finds>Show all {{ $marketPicks->count() }}</button>
        @push('scripts')
        <script type="module">
            const more = document.querySelector('[data-all-finds]');
            const grid = more.previousElementSibling;
            const label = more.textContent;
            function expand(open) {
                more.hidden = false;
                more.setAttribute('aria-expanded', String(open));
                more.textContent = open ? 'Show fewer' : label;
                [...grid.children].slice(4).forEach(item => item.hidden = !open);
            }
            expand(false);
            more.addEventListener('click', () => {
                const open = more.getAttribute('aria-expanded') === 'false';
                expand(open);
                if(open) grid.children[4].querySelector('a').focus({preventScroll:true});
                else grid.scrollIntoView({block:'start'});
            });
        </script>
        @endpush
    @endif
</section>
@push('head')
<style>
.day-discover .day-find{min-width:0;overflow-wrap:anywhere}
.day-discover .day-find[hidden],.day-discover button[hidden]{display:none}
.day-discover .day-grid{scroll-margin-top:95px}
.day-find a{display:block;text-decoration:none;color:#183d2c}
.day-find img{display:block;width:100%;height:auto;aspect-ratio:1;object-fit:cover;border-radius:16px;background:#ebe8de}
.day-find strong{display:block;font-size:16px;line-height:1.25;margin:10px 0 4px}
.market-day .day-discover .day-find .day-by{color:#34523e;display:flex;align-items:center;min-height:44px;font-size:14px;font-weight:550;text-decoration:underline;text-decoration-color:#b6c6ab;text-underline-offset:3px}
.day-find span{font-size:14px;line-height:1.4}
.market-day .day-discover button.day-soft{display:block;margin:14px auto 0;min-height:44px}
@supports(grid-template-rows:subgrid){
.day-discover .day-grid .day-find{display:grid;grid-row:span 4;grid-template-rows:subgrid;row-gap:0}
.day-discover .day-grid .day-find a:first-child{display:grid;grid-row:span 3;grid-template-rows:subgrid;row-gap:0}
}
@media(max-width:540px){.day-find strong{font-size:15px}.day-find span{font-size:13px}.day-discover .day-heading h2{font-size:21px}}
</style>
@endpush
