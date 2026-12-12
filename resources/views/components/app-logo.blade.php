@props([
    'sidebar' => false,
    'logoSrc' => null,
    'logoAlt' => config('everbranch.product_name', 'Everbranch'),
])

@php
    $tenant = request()->attributes->get('current_tenant');
    $brandPresentation = app(\App\Services\Tenancy\TenantBrandProfileService::class)->presentationFor(
        $tenant instanceof \App\Models\Tenant ? $tenant : null
    );
    $brandLogoSrc = $logoSrc ?: (string) $brandPresentation['icon_url'];
    $productName = (string) $brandPresentation['display_name'];
    $showWordmark = ! $logoSrc && ! $brandPresentation['themed'] && $productName === 'Everbranch';
@endphp

@if($sidebar)
    <flux:sidebar.brand {{ $attributes }}>
        <x-slot name="name">
            @if ($showWordmark)
                <x-brand.wordmark class="dark:brightness-0 dark:invert" />
            @else
                {{ $productName }}
            @endif
        </x-slot>
        <x-slot name="logo" class="flex aspect-square size-8 items-center justify-center rounded-md overflow-hidden">
            <img
                src="{{ $brandLogoSrc }}"
                alt="{{ $showWordmark ? '' : $logoAlt }}"
                class="block size-8 object-contain"
                loading="eager"
                decoding="async"
            />
        </x-slot>
    </flux:sidebar.brand>
@else
    <flux:brand {{ $attributes }}>
        <x-slot name="name">
            @if ($showWordmark)
                <x-brand.wordmark class="dark:brightness-0 dark:invert" />
            @else
                {{ $productName }}
            @endif
        </x-slot>
        <x-slot name="logo" class="flex aspect-square size-8 items-center justify-center rounded-md overflow-hidden">
            <img
                src="{{ $brandLogoSrc }}"
                alt="{{ $showWordmark ? '' : $logoAlt }}"
                class="block size-8 object-contain"
                loading="eager"
                decoding="async"
            />
        </x-slot>
    </flux:brand>
@endif
