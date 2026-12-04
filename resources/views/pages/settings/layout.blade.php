<div class="ws-account-layout">
    <div class="ws-account-nav">
        <flux:navlist aria-label="{{ __('Settings') }}">
            @if(request()->attributes->get('current_tenant'))
                <flux:navlist.item :href="route('workspace-settings.index', ['tenant' => request()->attributes->get('current_tenant')->slug])">{{ __('All settings') }}</flux:navlist.item>
            @endif
            <flux:navlist.item :href="route('profile.edit')" wire:navigate>{{ __('Profile') }}</flux:navlist.item>
            <flux:navlist.item :href="route('user-password.edit')" wire:navigate>{{ __('Password') }}</flux:navlist.item>
            @if (Laravel\Fortify\Features::canManageTwoFactorAuthentication())
                <flux:navlist.item :href="route('two-factor.show')" wire:navigate>{{ __('Two-Factor Auth') }}</flux:navlist.item>
            @endif
            <flux:navlist.item :href="route('appearance.edit')" wire:navigate>{{ __('Workspace layout') }}</flux:navlist.item>
            @can('view-tenant-module-store', request()->attributes->get('current_tenant_id'))
                <flux:navlist.item :href="route('marketing.modules', ['tab' => 'plan'])">{{ __('Workspace plan & branches') }}</flux:navlist.item>
            @endcan
        </flux:navlist>
    </div>

    <div class="ws-account-panel">
        <flux:heading>{{ $heading ?? '' }}</flux:heading>
        <flux:subheading>{{ $subheading ?? '' }}</flux:subheading>

        <div class="ws-account-fields">
            {{ $slot }}
        </div>
    </div>
</div>
