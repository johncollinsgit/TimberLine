@props(['tenant' => null, 'presentation' => null, 'photo' => null])
@php
    $photo = $tenant instanceof \App\Models\Tenant
        ? app(\App\Services\Tenancy\WorkspacePresentationService::class)->headerPhoto($tenant, $presentation)
        : $photo;
@endphp
<header {{ $attributes->class(['eb-photo-header', 'eb-photo-header--pictured' => $photo]) }}>
    <div class="eb-photo-header__copy">{{ $slot }}</div>
    @if($photo)
        <div class="eb-photo-header__frame" aria-hidden="true">
            <img src="{{ asset($photo) }}" alt="" width="480" height="240" decoding="async">
        </div>
    @endif
</header>
