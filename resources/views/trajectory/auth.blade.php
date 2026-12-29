@php
    $title = match ($screen) {
        'signup' => 'Create your account',
        'verify' => 'Check your email',
        'verify-expired' => 'This link couldn’t be verified',
        'setup' => 'Start your plan',
        'two-factor' => 'Confirm it’s you',
        'forgot-password' => 'Reset your password',
        'reset-password' => 'Choose a new password',
        default => 'Sign in',
    };
    $fieldEmail = old('email', $screen === 'reset-password' ? request('email') : '');
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#194637">
    <meta name="robots" content="noindex,nofollow">
    <title>{{ $title }} · Trajectory</title>
    <link rel="manifest" href="{{ route('trajectory.manifest', absolute: false) }}">
    <link rel="apple-touch-icon" href="/trajectory-brand/personal-192.png">
    <style>
        :root{font:16px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;color:#183d34;background:#f4f7f1}
        *{box-sizing:border-box}body{margin:0;min-height:100vh}
        a{color:inherit;text-underline-offset:3px}a:focus-visible,input:focus-visible,button:focus-visible{outline:3px solid #996725;outline-offset:4px}
        .shell{width:min(100%,1280px);margin:auto;min-height:100vh;display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr)}
        .panel{display:flex;min-height:100%;flex-direction:column;align-items:center;justify-content:center;padding:clamp(22px,5vw,64px)}
        .wordmark{display:inline-flex;align-items:center;gap:9px;font-size:25px;font-weight:700;letter-spacing:-.04em;text-decoration:none;align-self:start;margin-bottom:clamp(36px,7vw,84px)}
        .mark{background:#236450;color:#edf6eb;width:34px;height:34px;border-radius:11px;display:grid;place-items:center}
        article{width:min(100%,390px);margin-bottom:auto}
        h1{font-size:clamp(32px,5vw,44px);line-height:1.05;letter-spacing:-.05em;font-weight:630;margin:0 0 28px}
        form{display:grid;gap:14px;margin:0}label{display:grid;gap:5px;font-size:14px;font-weight:560}
        input:not([type=checkbox]){width:100%;min-height:48px;padding:11px 13px;border:1px solid #b5c7ba;border-radius:10px;background:#fff;color:#183d34;font:inherit}
        input[type=checkbox]{accent-color:#21654f;width:17px;height:17px;margin:3px 9px 0 0;flex:none}
        .check{display:flex;align-items:flex-start;font-weight:400;font-size:14px}
        button,.button{display:inline-grid;place-items:center;min-height:48px;padding:12px 20px;border:0;border-radius:10px;background:#20614e;color:#fff;font:inherit;font-weight:650;text-decoration:none;cursor:pointer}
        .secondary{background:transparent;color:#1c5a49;border:1px solid #b5c7ba}
        .actions{display:flex;gap:20px;align-items:center;flex-wrap:wrap;margin-top:22px;font-size:14px}
        .actions form{margin:0}.actions button{padding-inline:13px;font-size:14px}.note,.status{font-size:15px;color:#4b6257;margin:0 0 16px}
        .error{font-size:14px;color:#982f31;background:#fbeeed;border-radius:10px;padding:11px 14px;margin-bottom:15px}
        .error p{margin:0}.photo{position:relative;margin:11px 11px 11px 0;background:#214a3c url('/images/marketplace/studio.jpg') center / cover;border-radius:22px;min-height:640px}
        footer{align-self:start;display:flex;gap:18px;font-size:13px;margin-top:40px;color:#52665b}
        @media(max-width:760px){.shell{display:block}.photo{display:none}.panel{min-height:100dvh;justify-content:flex-start}.wordmark{margin-bottom:55px}.panel article{margin:0}footer{margin-top:auto;padding-top:35px}}
    </style>
</head>
<body>
<main class="shell">
    <div class="panel">
        <a class="wordmark" href="{{ route('trajectory.welcome', absolute: false) }}"><span class="mark" aria-hidden="true">↗</span>trajectory.</a>
        <article>
            <h1>{{ $title }}</h1>
            @if (session('status'))
                <p class="status" role="status">{{ session('status') }}</p>
            @endif
            @if ($errors->any())
                <div class="error" role="alert">
                    @foreach ($errors->all() as $error)
                        <p>{{ $error }}</p>
                    @endforeach
                </div>
            @endif

            @if ($screen === 'signup' || $screen === 'login')
                <form method="post" action="{{ route($screen === 'signup' ? 'trajectory.signup.submit' : 'login.store', absolute: false) }}">
                    @csrf
                    @if ($screen === 'signup')
                        <label>Name<input name="name" autocomplete="name" value="{{ old('name') }}" required></label>
                    @endif
                    <label>Email<input name="email" type="email" autocomplete="username" value="{{ $fieldEmail }}" required></label>
                    <label>Password<input name="password" type="password" autocomplete="{{ $screen === 'signup' ? 'new-password' : 'current-password' }}" required></label>
                    @if ($screen === 'signup')
                        <label>Confirm password<input name="password_confirmation" type="password" autocomplete="new-password" required></label>
                        <label class="check"><input type="checkbox" name="terms" value="1" required><span>I accept the <a href="{{ route('legal.terms', absolute: false) }}" target="_blank" rel="noopener">Terms</a> and <a href="{{ route('legal.privacy', absolute: false) }}" target="_blank" rel="noopener">Privacy Policy</a>.</span></label>
                    @endif
                    <button>{{ $screen === 'signup' ? 'Create account' : 'Sign in' }}</button>
                </form>
                <div class="actions">
                    @if ($screen === 'signup')
                        <a href="{{ route('login', absolute: false) }}">Already have an account? Sign in</a>
                    @else
                        <a href="{{ route('password.request', absolute: false) }}">Forgot password?</a>
                        @if (\App\Support\Auth\TrajectoryApp::signupOpen())
                            <a href="{{ route('trajectory.signup', absolute: false) }}">Create an account</a>
                        @endif
                    @endif
                </div>
            @elseif ($screen === 'verify')
                <p class="note">Open the link sent to <strong>{{ auth()->user()->email }}</strong> to continue.</p>
                <form method="post" action="{{ route('trajectory.verify.resend', absolute: false) }}">@csrf<button class="secondary">Resend email</button></form>
            @elseif ($screen === 'verify-expired')
                <p class="note">Sign in to request a new verification email.</p>
                <a class="button" href="{{ route(auth()->check() ? 'trajectory.start' : 'login', absolute: false) }}">Continue to Trajectory</a>
            @elseif ($screen === 'setup')
                @if ($canCreateHousehold)
                    <p class="note">Create a private household. You can add accounts and connect a business when you’re ready.</p>
                    <form method="post" action="{{ route('trajectory.setup', absolute: false) }}">@csrf<button>Open my plan</button></form>
                @else
                    <p class="note">Your household setup is unavailable. <a href="{{ route('platform.contact', absolute: false) }}">Contact support</a> to continue.</p>
                @endif
                @if ($canOpenBusiness)
                    <div class="actions"><a href="{{ route('trajectory.index', absolute: false) }}">Open business view</a></div>
                @endif
            @elseif ($screen === 'two-factor')
                <form method="post" action="{{ route('two-factor.login.store', absolute: false) }}">
                    @csrf
                    <label>Authenticator code<input name="code" autocomplete="one-time-code" inputmode="numeric"></label>
                    <label>Recovery code<input name="recovery_code" autocomplete="off"></label>
                    <button>Continue</button>
                </form>
            @else
                <form method="post" action="{{ route($screen === 'reset-password' ? 'password.update' : 'password.email', absolute: false) }}">
                    @csrf
                    <label>Email<input name="email" type="email" autocomplete="email" value="{{ $fieldEmail }}" required></label>
                    @if ($screen === 'reset-password')
                        <input type="hidden" name="token" value="{{ request()->route('token') }}">
                        <label>New password<input name="password" type="password" autocomplete="new-password" required></label>
                        <label>Confirm password<input name="password_confirmation" type="password" autocomplete="new-password" required></label>
                    @endif
                    <button>{{ $screen === 'reset-password' ? 'Save password' : 'Send reset link' }}</button>
                </form>
                <div class="actions"><a href="{{ route('login', absolute: false) }}">Back to sign in</a></div>
            @endif

            @auth
                <div class="actions"><form method="post" action="{{ route('logout', absolute: false) }}">@csrf<button class="secondary">Sign out</button></form></div>
            @endauth
        </article>
        <footer><a href="{{ route('legal.privacy', absolute: false) }}">Privacy</a><a href="{{ route('legal.support', absolute: false) }}">Support</a></footer>
    </div>
    <div class="photo" aria-hidden="true"></div>
</main>
</body>
</html>
