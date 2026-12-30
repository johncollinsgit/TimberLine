<section class="maker-guide maker-quick-start" aria-labelledby="quick-title">
    <h1 id="quick-title">Start your shop</h1>
    <p>List for free. Add products later. Your shop stays private until approved.</p>
    <a class="guide-primary guide-website" href="{{ route('marketplace.public.sell') }}">
        @include('marketplace.partials.maker-glyph', ['glyph'=>'markets'])
        {{ $canConnectShopify ? 'Import from website or Shopify' : 'Import from my website' }}
    </a>
    <div class="guide-divider">Or enter your details</div>
    <form action="{{ route('marketplace.public.apply') }}" method="post">
        @csrf
        <input type="hidden" name="quick_maker" value="1">
        @include('marketplace.applications.onboarding')
        <div class="guide-profile-fields">
            @include('marketplace.partials.maker-basic-fields')
        </div>
        <datalist id="maker-towns">
            @foreach($towns as $town)<option value="{{ $town }}"></option>@endforeach
        </datalist>
        @include('marketplace.partials.maker-promise')
        <button class="guide-primary" type="submit">Submit application</button>
        @if(!session()->has(\App\Services\Marketplace\ApplicationHandoff::SESSION)
            && !request()->attributes->has('studio_maker') && \App\Services\Marketplace\MakerPlusAccess::verifiedSession(request()))
            <button class="guide-primary guide-preview-plus" type="submit" name="after_signup" value="preview_plus">
                @include('marketplace.partials.maker-glyph', ['glyph'=>'star']) Submit &amp; preview Maker Plus
            </button>
        @endif
        <div class="guide-cost">Pay when you sell. <a href="{{ route('marketplace.public.fees') }}" target="_blank" rel="noopener">Selling fees</a></div>
    </form>
</section>
