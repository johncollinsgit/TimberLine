<x-layouts::auth :title="__('Verify email')">
    @php($storeStart = data_get(auth()->user()?->onboarding_guide_answers, 'store_start') === true)
    @include('onboarding.partials.account-steps', ['currentStep' => 'account'])
    <h1 class="fb-auth-title">Verify your email</h1>
    <p class="break-words">Open the link we sent to {{ auth()->user()->email }} to continue.</p>
    @if(session('status') && session('status') !== 'Check your email to continue.')<p role="status">{{ session('status') }}</p>@endif
    @if(session('status_error'))<p role="alert">{{ session('status_error') }}</p>@endif
    <form method="post" action="{{ route('self-service.verify.resend') }}">@csrf<flux:button class="w-full min-h-11" type="submit" variant="primary">Send verification email</flux:button></form>
    <form method="post" action="{{ route('logout') }}">@csrf<flux:button class="w-full min-h-11" type="submit">Use another account</flux:button></form>
</x-layouts::auth>
