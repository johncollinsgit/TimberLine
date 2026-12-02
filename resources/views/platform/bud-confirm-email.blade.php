<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $confirmed ? 'Email confirmed' : 'Confirm your email' }} · Everbranch</title>
</head>
<body style="background:#f1f4ed;color:#193f30;font:16px/1.6 Arial,sans-serif;margin:0;padding:28px 18px;">
    <main style="max-width:540px;margin:6vh auto 0;padding:28px;background:#fffdf7;border:1px solid #dce4d6;border-radius:18px;">
        <p style="margin:0;letter-spacing:2px;font-weight:bold;font-size:13px;">EVERBRANCH</p>
        <h1 style="font-family:Georgia,serif;">{{ $confirmed ? 'Email confirmed' : 'Confirm your email' }}</h1>
        @if($confirmed)
            <p>Bud will email your recap after the conversation ends.</p>
            <a href="{{ url('/') }}">Back to Everbranch</a>
        @else
            <p>Confirm this address to receive a recap of your conversation with Bud.</p>
            <form method="POST" action="{{ request()->fullUrl() }}">
                @csrf
                <button type="submit" style="border:0;border-radius:22px;padding:12px 20px;background:#193f30;color:white;font:inherit;cursor:pointer;">Confirm email address</button>
            </form>
        @endif
    </main>
</body>
</html>
