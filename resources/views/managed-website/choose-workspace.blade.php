<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Choose a website · Everbranch</title>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-stone-50 px-4 py-10 text-zinc-900">
    <main class="mx-auto max-w-lg">
        <h1 class="mb-4 text-2xl font-semibold">Choose a website</h1>
        <ul class="divide-y divide-stone-200 overflow-hidden rounded-2xl border border-stone-200 bg-white">
            @foreach ($choices as $choice)
                <li>
                    <a href="{{ route('managed-website.index', ['tenant_id' => $choice->id]) }}" class="block break-words px-4 py-3 hover:bg-emerald-50 focus:bg-emerald-50">
                        <span class="block font-semibold text-emerald-950">{{ $choice->name }}</span>
                        <span class="text-sm text-zinc-600">{{ app(\App\Support\Tenancy\TenantHostBuilder::class)->hostForSlug($choice->slug) }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </main>
</body>
</html>
