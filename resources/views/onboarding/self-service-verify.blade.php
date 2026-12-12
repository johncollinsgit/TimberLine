<x-layouts::auth :title="__('Verify email')">
    @include('onboarding.partials.account-steps', ['currentStep' => 'account'])
    <h1 class="fb-auth-title">Verify your email</h1>
    <p>Open the link in your email. Once you’re verified, you can choose or confirm your business template and name your workspace.</p>
    @if(session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if(session('status_error'))<p role="alert">{{ session('status_error') }}</p>@endif
    <form method="post" action="{{ route('self-service.verify.resend') }}">@csrf<flux:button type="submit" variant="primary">Send verification email</flux:button></form>
    <form method="post" action="{{ route('logout') }}">@csrf<flux:button type="submit">Use another account</flux:button></form>
</x-layouts::auth>
