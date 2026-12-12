<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex,nofollow">
    <meta name="theme-color" content="#1d5348">
    <title>Cash forecast · {{ $space->name }} · Trajectory</title>
    @viteReactRefresh
    @vite('resources/js/trajectory/cash-forecast.jsx')
</head>
<body class="cf-page">
    <header class="cf-brandbar">
        <div><a class="cf-brand" href="{{ route('trajectory.index', ['space' => $space->id]) }}" aria-label="Trajectory home"><span aria-hidden="true">↗</span>trajectory.</a>
        <span class="cf-workspace">{{ $space->name }}</span></div>
        <a href="{{ route('trajectory.annual-plan', $space) }}#debt-activity">Monthly loan payments and interest</a>
        <a href="{{ route('trajectory.index', ['space' => $space->id, 'tab' => 'planning']) }}">Back to planning</a>
    </header>
    <main id="cash-forecast" class="cf-main" data-api="{{ url('/trajectory/spaces/'.$space->id.'/cash-forecasts') }}" data-space="{{ $space->id }}" data-viewer="{{ auth()->id() }}" data-edit="{{ $canEdit ? '1' : '0' }}">
        <p role="status">Loading your cash forecast…</p>
    </main>
    <noscript>Enable JavaScript to use the cash forecast.</noscript>
</body>
</html>
