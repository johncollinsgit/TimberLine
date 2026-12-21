@if($step==='review')
    <section class="sheet">
        <h2>Review delivery</h2>
        <div class="row line">
            <span>{{ ['pickup'=>$pickupLabel,'shipping'=>'US shipping','both'=>'Pickup and US shipping'][$initial] }}
                <small>
                    @if(!isset($setup['processing_days'])) Prep time not set
                    @elseif($setup['processing_days'] === 0) Same day
                    @else {{ $setup['processing_days'] }} business {{ Str::plural('day',$setup['processing_days']) }} to prepare
                    @endif
                </small>
            </span>
            <a class="text-link" href="{{ $url }}">Change</a>
        </div>
        @if($studio)
            <p><strong>{{ $studio->name }}</strong><br>{{ $studio->instructions }}</p>
        @endif
        @if($setup['pickup'] && (!$studio || $listings->contains(fn($row)=>array_diff($row->pickup_location_ids ?? [],[$studio->id]))))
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
        @if($native && $setup['shipping'])
            @php
                [$nextStep, $nextAction] = \App\Services\Marketplace\MakerShippingSetup::nextStep($maker, $setup, $listings);
            @endphp
            <div class="postage-next">
                <div class="row"><strong>{{ $carrier->value }}</strong><small>Rates by box · 4 × 6 labels</small></div>
                <a href="{{ $nextStep === 'launch' ? $base.'/launch' : $url.'?step='.$nextStep }}" class="button">{{ $nextAction }}</a>
            </div>
        @else
            <a href="{{ $base }}/launch" class="button">Back to shop setup</a>
        @endif
    </section>
@endif
<section class="sheet">
    <div class="row">
        <h2>Product options</h2>
        <a class="text-link" href="{{ $base }}/bring">Import products</a>
    </div>

    @if($step==='items' && $native && $setup['shipping'] && count($setup['packages'])>1)
        @php
            $measured = $listings->filter(fn($row)=>$row->shipping && !$row->shopify_product_gid && isset($setup['items'][$row->id]));
        @endphp
        @if($measured->count()>1)
            <details class="bulk" @if(old('action')==='pack') open @endif>
                <summary>Change boxes for several options</summary>
                <form action="{{ $url }}" method="post">
                    @include('marketplace.partials.delivery-token',['action'=>'pack'])
                    <small>Select up to 40 measured options.</small>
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
                                <small>{{ $setup['items'][$option->id]['weight'] }} oz · {{ $setup['packages'][$setup['items'][$option->id]['package']]['name'] }}</small>
                            </span>
                        </label>
                    @endforeach
                    <button class="button">Apply box to selection</button>
                </form>
            </details>
        @endif
    @endif
    @php
        $plans = $listings->mapWithKeys(fn ($row) => [$row->id => \App\Services\Marketplace\MakerShippingSetup::plan($row, $setup)])->filter();
        $canPlan = $step === 'items' && $native && $listings->contains(fn ($row) => !isset($shopifyBoundIds[$row->id]) && \App\Services\Marketplace\MakerShippingSetup::plannable($row, $setup));
        $labels = ['shipping' => 'Ship', 'pickup' => 'Pickup', 'both' => 'Ship and pickup'];
        $collections = collect($sourceGroups)->flatten()->filter()->unique()->sort();
    @endphp
    @if($listings->count() > 1)
        <div data-delivery-filter hidden>
            <div class="dl-pair">
                @if($collections->isNotEmpty())
                    <label>Collection<select data-group><option value="">All collections</option>
                        @foreach($collections as $name)<option>{{ $name }}</option>@endforeach
                    </select></label>
                @endif
                <label>Find a product<input type="search" data-find placeholder="Name or size"></label>
            </div>
            <div class="dl-filter" role="group" aria-label="Filter your plans">
                <button type="button" aria-pressed="{{ $plans->isEmpty() ? 'true' : 'false' }}" data-method="">All {{ $listings->count() }}</button>
                @if($plans->isNotEmpty())
                    <button type="button" aria-pressed="true" data-method="planned">Planned {{ $plans->count() }}</button>
                    @foreach($plans->countBy() as $key => $count)
                        <button type="button" aria-pressed="false" data-method="{{ $key }}">{{ $labels[$key] }} {{ $count }}</button>
                    @endforeach
                @endif
            </div>
            <small data-results role="status"></small>
        </div>
    @endif
    @if($canPlan)
        <form id="delivery-plan" method="post" action="{{ $url }}" class="dl-plan">
            @include('marketplace.partials.delivery-token', ['action'=>'plan'])
            <small>Check drafts to plan delivery together. Open one to confirm its box or pickup location.</small>
            <label class="choice" data-all-wrap hidden><input type="checkbox" data-all> Select all shown on this page</label>
            <div class="dl-pair">
                <label class="dl-method"><span class="sr-only">Delivery method</span>
                    <select name="plan" required>
                        <option value="">Choose method</option>
                        @foreach($labels as $key=>$name)
                            @if($initial === 'both' || $initial === $key)<option value="{{ $key }}">{{ $name }}</option>@endif
                        @endforeach
                        @if($plans->isNotEmpty())<option value="clear">Clear plan</option>@endif
                    </select>
                </label>
                <button class="button" data-apply>Save plan</button>
            </div>
        </form>
    @endif
    @forelse($listings as $listing)
        @php
            $size = $setup['items'][$listing->id] ?? null;
            $label = $setup['shipping'] && $listing->shipping ? ($size ? $size['weight'].' oz · '.($setup['packages'][$size['package']]['name'] ?? 'Check box') : 'Needs measurements') : '';
            if ($setup['pickup'] && $listing->pickup_location_ids) {
                $label .= ($label ? ' · ' : '').($studio && in_array($studio->id,$listing->pickup_location_ids) ? 'Studio pickup' : 'Pickup');
            }
        @endphp
        <div class="dl-row line" data-delivery-row="{{ $plans->get($listing->id) }}" data-collections="{{ json_encode($sourceGroups[$listing->source_variant_id] ?? []) }}">
            @if($canPlan && !isset($shopifyBoundIds[$listing->id]) && \App\Services\Marketplace\MakerShippingSetup::plannable($listing, $setup))
                <label><input form="delivery-plan" type="checkbox" name="choices[{{ $listing->id }}]" value="{{ $listing->revision }}" aria-label="Choose {{ $listing->title }} {{ $listing->variant_label }}"></label>
            @endif
        <a class="product" href="{{ $url }}?step=items&amp;listing={{ $listing->id }}">
            @if(!empty($listing->images[0]) && is_string($listing->images[0]))
                <img loading="lazy" src="{{ $listing->images[0] }}" alt="" referrerpolicy="no-referrer">
            @endif
            <span><strong>{{ $listing->title }}</strong> {{ $listing->variant_label === 'Default Title' ? '' : $listing->variant_label }}
                @if($plans->has($listing->id))<small class="dl-tag">Planned · {{ $labels[$plans[$listing->id]] }}</small>@endif
                @unless($plans->has($listing->id))
                    <small>{{ $label ?: 'Choose delivery' }} · {{ isset($shopifyBoundIds[$listing->id]) ? 'Shopify stock' : $listing->levels->sum('quantity').' in stock' }} · {{ ucfirst($listing->status) }}</small>
                @endunless
            </span>
        </a>
        </div>
    @empty
        <p>No products yet.</p>
    @endforelse
    <a class="text-link" href="{{ $base }}?tab=products#new-product">Add a product or variant</a>
    @if($step!=='review')<a class="button continue" href="{{ $url }}?step=review">Review delivery</a>@endif
</section>
@if($connected->isNotEmpty())
    <section class="sheet">
        <h2>Connected to Shopify</h2>
        <p>Shopify handles checkout. Independent drafts use separate pricing and stock.</p>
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
                        <button class="secondary-action">Open independent draft</button>
                    </form>
                </details>
            @endif
        @endforeach
        <div class="row">
            @if($connected->currentPage()>1)<a href="{{ $url }}?step=items&amp;page={{ $connected->currentPage()-1 }}">Previous options</a>@endif
            @if($connected->hasMorePages())<a href="{{ $url }}?step=items&amp;page={{ $connected->currentPage()+1 }}">More options</a>@endif
        </div>
    </section>
@endif
