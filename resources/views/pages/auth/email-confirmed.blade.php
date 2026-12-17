<x-layouts::auth>
    <div class="eb-email-confirmation flex flex-col gap-4 text-center">
        <h1 class="fb-auth-title">Email confirmed</h1>
        @if ($signedInAsDifferentAccount)
            <flux:text>You are signed in to a different account in this browser. Sign out before continuing.</flux:text>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <flux:button type="submit" variant="primary" class="w-full">Sign out</flux:button>
            </form>
        @elseif ($pendingSetup ?? false)
            <flux:text>If you opened this link in another browser, sign in to finish setup.</flux:text>
            <flux:button :href="route('login')" variant="primary" class="fb-auth-submit w-full min-h-12">Continue setup</flux:button>
        @else
            <flux:text>Your email address is verified. Return to Everbranch and sign in to continue.</flux:text>
            <flux:button :href="route('login')" variant="primary" class="fb-auth-submit w-full min-h-12">Sign in</flux:button>
        @endif
    </div>
</x-layouts::auth>
