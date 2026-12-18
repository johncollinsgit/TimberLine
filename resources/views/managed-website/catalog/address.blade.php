@php
    $handle = old('handle', $record?->handle);
    $handle = is_string($handle) ? $handle : '';
    if ($nativeCatalog) {
        $hosts = app(\App\Support\Tenancy\TenantHostBuilder::class);
        $base = $site->exists
            ? app(\App\Services\ManagedWebsite\ManagedWebsiteDomainService::class)->publicUrl($site)
            : $hosts->urlForHostPath($hosts->hostForSlug($site->tenant->slug), '/');
        $prefix = rtrim((string) $base, '/').$path;
    }
@endphp
<div class="min-w-0">
    <label for="address" class="block text-sm font-semibold">{{ $label }} address</label>
    <input id="address" name="handle" value="{{ $handle }}" maxlength="160" pattern="[a-z0-9]+(-[a-z0-9]+)*"
        autocapitalize="none" spellcheck="false" autocomplete="off" title="Use lowercase letters, numbers and single hyphens."
        @if($record) required @else placeholder="Generated from the title" @endif
        @if($errors->has('handle')) aria-invalid="true" autofocus aria-describedby="address-error" @elseif($nativeCatalog) aria-describedby="address-preview" @endif
        class="mt-1 block min-h-11 w-full scroll-mt-24 rounded-lg border-zinc-300 text-base">
    @error('handle')<p id="address-error" role="alert" class="mt-1 text-sm text-rose-800">{{ $message }}</p>@enderror
    @if($nativeCatalog)
        <p id="address-preview" data-address-prefix="{{ $prefix }}" class="mt-1 break-all text-sm text-emerald-900">{{ $prefix }}{{ $handle }}</p>
    @endif
</div>
