<x-layouts::auth :title="__('Your business')">
    @php($storeStart = $storeStart ?? false)
    @php($additionalStore = $additionalStore ?? false)
    @unless($additionalStore)
        @include('onboarding.partials.account-steps', ['currentStep' => 'business'])
    @endunless
    <h1 class="fb-auth-title">{{ $additionalStore ? 'Add store' : ($storeStart ? 'Name your store' : 'Your business') }}</h1>
    <form method="post" action="{{ route($additionalStore ? 'workspace.first-login.additional.store' : 'workspace.first-login.store') }}" class="flex flex-col gap-3">
        @csrf
        @if($additionalStore)
            <input type="hidden" name="request_id" value="{{ old('request_id', $requestId) }}">
            <p class="text-sm text-zinc-600">This store has its own catalog, orders, customers and plan.</p>
        @else
            <input type="hidden" name="start_path" value="self">
            <input type="hidden" name="template_key" value="{{ $selectedBusinessTemplate['blueprint_template'] }}">
        @endif
        @unless($storeStart)
        <div class="overflow-hidden rounded-2xl border border-zinc-200 bg-white">
            <img src="{{ asset($selectedBusinessTemplate['image']) }}" alt="" class="h-36 w-full object-cover" width="640" height="360">
            <div class="flex items-center justify-between gap-4 p-4">
                <strong>{{ $selectedBusinessTemplate['label'] }}</strong>
                <a href="{{ route('platform.build') }}" class="text-sm underline">Change template</a>
            </div>
        </div>
        @endunless
        <flux:input name="workspace_name" label="Business name" :value="old('workspace_name', $workspaceName)" required maxlength="120" autocomplete="organization" />
        @if($storeStart)
            @include('onboarding.partials.store-address')
        @endif
        @error('template_key')<p role="alert">{{ $message }}</p>@enderror
        @include('onboarding.partials.us-business')
        @if($storeStart && config('self_service.trial_enabled', true))
            <p class="text-sm text-zinc-600">14 days free. {{ \App\Support\PublicPricing::storeMonthly() }}/month if you activate. No automatic charge. Your store stays private until you publish.</p>
        @elseif(config('self_service.trial_enabled', true))
            <p class="text-sm text-zinc-600">Your {{ config('module_catalog.offers.standard.trial.days', 14) }} days start here. No automatic charge. Next, open Website to choose a design and preview your homepage in private.</p>
        @else
            <p class="text-sm text-zinc-600">Next, review the plan and fees. Creating a workspace leaves your website unpublished.</p>
        @endif
        <flux:button type="submit" class="w-full min-h-12" variant="primary"><x-everbranch.action-leaf />{{ config('self_service.trial_enabled', true) ? 'Start trial' : 'Review plan' }}</flux:button>
    </form>
</x-layouts::auth>
