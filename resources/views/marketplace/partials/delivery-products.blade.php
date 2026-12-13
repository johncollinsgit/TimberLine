@if($step==='review')
    <section class="sheet">
        <h2>Review delivery</h2>
        <div class="row line">
            <span>{{ ['pickup'=>'Market pickup','shipping'=>'US shipping','both'=>'Pickup and US shipping'][$initial] }}<small>{{ $setup['processing_days'] }} business {{ Str::plural('day',$setup['processing_days']) }} to prepare</small></span>
            <a class="text-link" href="{{ $url }}">Change</a>
        </div>
        @if($setup['pickup'])
            <p>{{ \App\Services\Marketplace\EventPickupPolicy::options($policy) }}</p>
        @endif
        @if($setup['shipping'])
            <div class="row line">
                <span>{{ $setup['origin'] ? 'Ships from '.$setup['origin']['city'].', '.$setup['origin']['state'].' '.$setup['origin']['zip'] : 'Add a shipping address' }}
                    @if($setup['return'])<small>Returns to {{ $setup['return']['city'] }}, {{ $setup['return']['state'] }} {{ $setup['return']['zip'] }}</small>@endif
                </span>
                <a class="text-link" href="{{ $url }}?step=origin">Addresses</a>
            </div>
            <div class="row">
                <span>{{ count($setup['packages']) }} {{ Str::plural('box',count($setup['packages'])) }} · {{ count($setup['items']) }} measured {{ Str::plural('option',count($setup['items'])) }}</span>
                <a class="text-link" href="{{ $url }}?step=boxes">Boxes</a>
            </div>
        @endif
        <small>Saving delivery settings does not publish a product, purchase a label or change Shopify checkout.</small>
        <a href="{{ $base }}/launch" class="button">Back to shop setup →</a>
    </section>
@endif
<section class="sheet">
    <div class="row">
        <h2>Product options</h2>
        <a class="text-link" href="{{ $base }}/bring">Import products</a>
    </div>
    <p>Choose an option to set its delivery and stock. Each size or finish can have its own box and weight.</p>
    @if($step==='items' && $native && $setup['shipping'] && count($setup['packages'])>1)
        @php
            $measured = $listings->filter(fn($row)=>$row->shipping && !$row->shopify_product_gid && isset($setup['items'][$row->id]));
        @endphp
        @if($measured->count()>1)
            <details @if(old('action')==='pack') open @endif>
                <summary>Change boxes for several options</summary>
                <form action="{{ $url }}" method="post">
                    @include('marketplace.partials.delivery-token',['action'=>'pack'])
                    <small>Choose up to 40 measured options. Weights and item dimensions stay the same.</small>
                    <label>New box
                        <select name="package" required>
                            <option value="">Choose a box</option>
                            @foreach($setup['packages'] as $key=>$box)
                                <option value="{{ $key }}" @selected($field('package')===$key)>{{ $box['name'] }} · {{ $box['length'] }} × {{ $box['width'] }} × {{ $box['height'] }} in</option>
                            @endforeach
                        </select>
                    </label>
                    @foreach($measured as $option)
                        <label class="choice">
                            <input type="checkbox" name="targets[{{ $option->id }}]" value="{{ $option->revision }}" @checked(old('targets.'.$option->id)==$option->revision)>
                            <span>{{ $option->title }} {{ $option->variant_label }}
                                <small>{{ $setup['packages'][$setup['items'][$option->id]['package']]['name'] }}</small>
                            </span>
                        </label>
                    @endforeach
                    <button class="button">Apply box to selection</button>
                </form>
            </details>
        @endif
    @endif
    @forelse($listings as $listing)
        @php
            $size = $setup['items'][$listing->id] ?? null;
            $label = $setup['shipping'] && $listing->shipping ? ($size ? $size['weight'].' oz · '.$setup['packages'][$size['package']]['name'] : 'Needs measurements') : '';
            if ($setup['pickup'] && $listing->pickup_location_ids) {
                $label .= ($label ? ' · ' : '').'Pickup';
            }
        @endphp
        <a class="product line" href="{{ $url }}?step=items&amp;listing={{ $listing->id }}">
            @if(!empty($listing->images[0]) && is_string($listing->images[0]))
                <img loading="lazy" src="{{ $listing->images[0] }}" alt="" referrerpolicy="no-referrer">
            @endif
            <span><strong>{{ $listing->title }}</strong> {{ $listing->variant_label }}
                <small>{{ $label ?: 'Choose delivery' }} · {{ $listing->levels->sum('quantity') }} in stock · {{ ucfirst($listing->status) }}</small>
            </span>
            <span aria-hidden="true">→</span>
        </a>
    @empty
        <p>Add your first product or choose options from your existing shop.</p>
    @endforelse
    <div class="row">
        <a class="text-link" href="{{ $base }}#new-product">+ Add product or variant</a>
        @if($step!=='review')<a class="button" href="{{ $url }}?step=review">Review delivery →</a>@endif
    </div>
</section>
@if($connected->isNotEmpty())
    <section class="sheet">
        <h2>Connected to Shopify</h2>
        <p>Shopify handles checkout for these options. To also sell here, make an independent draft and set aside separate units. Changes to that draft won’t sync to Shopify.</p>
        @foreach($connected as $row)
            @if(($row->snapshot['physical'] ?? true) && ($row->snapshot['price_cents'] ?? 0)>0)
                <details class="line">
                    <summary>{{ $row->title }} · {{ $row->snapshot['option'] ?? '' }}</summary>
                    @include('marketplace.partials.delivery-reference',['reference'=>$row->sourceReference($maker)])
                    <form action="{{ $url }}" method="post">
                        @include('marketplace.partials.delivery-token',['action'=>'copy'])
                        <input type="hidden" name="variant" value="{{ $row->id }}">
                        <small>&#36;{{ number_format($row->snapshot['price_cents']/100,2) }} · {{ !empty($row->snapshot['weight_oz']) ? $row->snapshot['weight_oz'].' oz' : 'Weigh this option before shipping' }}</small>
                        <label class="choice"><input type="checkbox" name="independent" value="1" required>I’ll manage price and stock separately for this listing.</label>
                        <button class="button">Open independent draft</button>
                    </form>
                </details>
            @endif
        @endforeach
        <div class="row">
            @if($connected->currentPage()>1)<a href="{{ $url }}?step=items&amp;page={{ $connected->currentPage()-1 }}">Previous options</a>@endif
            @if($connected->hasMorePages())<a href="{{ $url }}?step=items&amp;page={{ $connected->currentPage()+1 }}">More options →</a>@endif
        </div>
    </section>
@endif
