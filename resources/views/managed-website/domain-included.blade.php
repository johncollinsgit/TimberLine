@php $currentHost = parse_url($platformUrl, PHP_URL_HOST); @endphp
<div class="eb-domain-included flex-wrap gap-2">
    <div>
        <strong>{{ $currentHost }}</strong>
        <small>{{ $publishedHomeAvailable ?? false ? 'Included address' : 'Private until you publish' }}</small>
    </div>
    <div class="flex flex-wrap gap-2">
        @if($canEditAddress ?? false)
            <button class="eb-admin-button" type="button" aria-controls="change-website-address" aria-expanded="{{ $errors->has('address') ? 'true' : 'false' }}" data-change-address>Change</button>
        @endif
        <button class="eb-admin-button" type="button" data-domain-copy="{{ $platformUrl }}" aria-label="Copy included address">Copy</button>
        @if($publishedHomeAvailable ?? false)<a class="eb-admin-button" href="{{ $platformUrl }}" target="_blank" rel="noopener">Open site</a>@endif
        @if(($canEditAddress ?? false) && $domainsEnabled && $siteDomains->where('status', 'active')->contains('is_primary', true))
            <form method="POST" action="{{ route('managed-website.domains.primary', ['tenant' => $tenant->id]) }}">@csrf
                <button class="eb-admin-button" type="submit" name="domain_id" value="0">Make primary</button>
            </form>
        @endif
    </div>
</div>
@if($canEditAddress ?? false)
    <form id="change-website-address" class="eb-domain-add" method="POST"
        action="{{ route('managed-website.domains.rename', ['tenant' => $tenant->id]) }}"
        data-address-check="{{ route('managed-website.domains.availability', ['tenant' => $tenant->id]) }}"
        @unless($errors->has('address')) hidden @endunless>
        @csrf
        <input type="hidden" name="current_address" value="{{ $currentHost }}">
        <label for="included-address">New Everbranch address</label>
        <div>
            <input name="address" id="included-address" required pattern="[a-zA-Z0-9\-]+" maxlength="63"
                autocapitalize="none" spellcheck="false" autocomplete="off" aria-describedby="address-preview"
                value="{{ old('address', explode('.', $currentHost)[0]) }}">
            <button class="eb-admin-button eb-admin-button--primary" type="submit">Save address</button>
        </div>
        <p id="address-preview" class="mt-2 break-all text-sm" role="status" data-base-domain="{{ config('tenancy.domains.canonical.base_domain') }}">{{ $currentHost }}</p>
        @error('address')<p class="text-sm text-rose-700" role="alert">{{ $message }}</p>@enderror
        <p class="mt-1 text-sm">Your old public links will redirect to this address.</p>
    </form>
@endif
