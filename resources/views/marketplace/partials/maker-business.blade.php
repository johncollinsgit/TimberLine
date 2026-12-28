@if($tab === 'markets')
    @include('marketplace.partials.maker-events')
@elseif($tab === 'business-details')
<section data-mm-pane class="panel subsection" id="business-details"><h2>Business details</h2><p>Private contact information for Markets &amp; Makers support.</p><form method="post" action="/maker/{{ $maker->id }}/details" class="form-grid">@csrf @foreach(['legal_business_name'=>'Legal business name','contact_name'=>'Contact name','phone'=>'Phone','business_address'=>'Business address'] as $field=>$label)<label>{{ $label }}<input name="{{ $field }}" value="{{ $maker->private_details[$field] ?? '' }}" maxlength="{{ $field==='business_address' ? 2000 : 160 }}"></label>@endforeach<label class="full">Supplier or support notes<textarea name="notes">{{ $maker->private_details['notes'] ?? '' }}</textarea></label><button class="button compact">Save business details</button></form></section>
@elseif($tab === 'storefronts')
<section data-mm-pane class="panel subsection" id="storefronts"><h2>Share a store link</h2>
<p>Only the Markets &amp; Makers team sees this link. It won’t import products or sync inventory.</p>
@if(in_array($maker->status, ['pending','approved'], true))
    <a class="button secondary" href="{{ route('marketplace.public.bring', $maker->id) }}">Import products</a>
@endif
@if($maker->status === 'approved' && ! $maker->tenant_id)
    <p><a class="button secondary" href="{{ route('marketplace.public.selected-catalog', $maker->id) }}">Manage Shopify products</a></p>
@endif
@if($maker->status === 'approved' && $maker->tenant_id)
    <p><a class="button secondary" href="{{ route('marketplace.public.selected-catalog', $maker->id) }}">Manage connected store products</a> <a class="button secondary" href="{{ route('marketplace.public.external-orders', $maker->id) }}">Store order delivery</a></p>
@endif
@foreach($storeLinks as $link)<div class="section-box inline-actions"><a class="text-link" href="{{ $link->url }}" target="_blank" rel="noopener noreferrer">{{ \App\Models\Marketplace\StoreLink::PLATFORMS[$link->platform] ?? ucfirst($link->platform) }} · {{ $link->label ?: parse_url($link->url,PHP_URL_HOST) }}</a><form method="post" action="/maker/{{ $maker->id }}/store-links/{{ $link->id }}">@csrf<button class="text-button">Remove shared link</button></form></div>@endforeach<form method="post" action="/maker/{{ $maker->id }}/store-links" class="form-grid section-box">@csrf<label>Store platform<select name="platform">@foreach(\App\Models\Marketplace\StoreLink::PLATFORMS as $key=>$name)<option value="{{ $key }}">{{ $name }}</option>@endforeach</select></label><label>Store name<input name="label" maxlength="160"></label><label class="full">Public store URL<input name="url" type="url" placeholder="https://…" required maxlength="1000"></label><button class="button compact">Share storefront</button></form></section>
@endif
