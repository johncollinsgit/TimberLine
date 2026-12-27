@php
    // A stale task may refer to a revoked grant. Show no shop, event or membership details.
    $signedIn = request()->hasSession() && request()->session()->has('marketplace_identity');
    $brand = \App\Services\Marketplace\MarketplaceBrand::class;
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>Page unavailable · {{ $brand::name() }}</title>
    <style>
        body{margin:0;background:#faf7ef;color:#22372b;font:1rem/1.5 system-ui,sans-serif}
        main{max-width:28rem;margin:10vh auto;padding:1.25rem}
        header{display:flex;align-items:center;gap:.6rem;font:1.4rem Georgia,serif}
        h1{font:2rem/1.12 Georgia,serif;margin:2rem 0 .6rem}
        a{display:inline-flex;align-items:center;min-height:44px;padding:0 1.25rem;background:#183f2d;color:#fff;border-radius:2rem;text-decoration:none;font-weight:600}
        a:focus-visible{outline:3px solid #af4827;outline-offset:3px}
    </style>
</head>
<body>
    <main>
        <header><img src="{{ $brand::mark() }}" alt="" width="52" height="52">{{ $brand::name() }}</header>
        @if($signedIn)
            <h1>This page is unavailable</h1>
            <p>Choose a workspace you can access.</p>
            <a href="/account/home">Choose your Home</a>
        @else
            <h1>Sign in to continue</h1>
            <p>Use the account you used to join {{ $brand::name() }}.</p>
            <a href="/account">Sign in</a>
        @endif
    </main>
</body>
</html>
