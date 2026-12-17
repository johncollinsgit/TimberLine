<x-layouts::auth :title="__('Create account')">
    @php
        $storeStart = session('everbranch.store_start') === true;
        $branchLabel = session('everbranch.store_branch') ? config('module_catalog.modules.'.session('everbranch.store_branch').'.display_name') : null;
    @endphp
    @include('onboarding.partials.account-steps', ['currentStep' => 'account'])
    <h1 class="fb-auth-title">Create account</h1>
    <p class="text-sm font-semibold text-emerald-900">U.S. businesses only @if($storeStart) · Prices in USD @endif</p>
    @if($storeStart)
        @php($pricing = \App\Support\PublicPricing::plans())
        <p class="eb-store-signup text-sm text-zinc-700">Everbranch Store @if($branchLabel) · {{ $branchLabel }} included @endif
            @if(config('self_service.trial_enabled', true)) · {{ config('module_catalog.offers.standard.trial.days', 14) }} days free, no card.@endif<br>{{ $pricing['monthly']['store'] }}/month on activation. No setup fee.
            @if($pricing['deadline'])
                <br>Start a trial by {{ $pricing['deadline']->subDay()->format('M j, Y') }} (ET) to keep this rate. New trials from {{ $pricing['deadline']->format('M j') }} are {{ $pricing['regular'] }}/month.
            @endif
        </p>
    @elseif(config('self_service.trial_enabled', true))<p class="text-sm text-zinc-600">You’ll verify your email and name your business before your {{ config('module_catalog.offers.standard.trial.days', 14) }}-day private trial. No card. No automatic charge.</p>@endif
    @if(session('status_error'))<p role="alert">{{ session('status_error') }}</p>@endif
    <form method="post" action="{{ route('self-service.signup.store') }}" class="flex flex-col gap-2.5">
        @csrf
        <flux:input name="name" label="Your name" :value="old('name')" required autocomplete="name" />
        <flux:input name="email" type="email" label="Email" :value="old('email')" required autocomplete="email" />
        <flux:input name="password" type="password" label="Password" required autocomplete="new-password" />
        <flux:input name="password_confirmation" type="password" label="Confirm password" required autocomplete="new-password" />
        <label class="flex gap-3 text-sm"><input name="terms" type="checkbox" value="1" required> <span>I agree to the <a class="underline" href="{{ route('legal.terms') }}" target="_blank" rel="noopener">terms</a> and <a class="underline" href="{{ route('legal.privacy') }}" target="_blank" rel="noopener">privacy policy</a>.</span></label>
        @error('terms')<p class="text-sm text-red-700">{{ $message }}</p>@enderror
        <flux:button type="submit" class="w-full min-h-12" variant="primary">Create account</flux:button>
    </form>
    <p class="mt-2 text-center text-sm">Already have an account? <a class="underline" href="{{ route('login') }}">Log in</a></p>
</x-layouts::auth>
