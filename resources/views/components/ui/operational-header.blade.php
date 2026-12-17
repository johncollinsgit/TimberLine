@props(['eyebrow' => null, 'title', 'description' => null, 'back' => null])

<header {{ $attributes->merge(['class' => 'flex flex-col gap-3 border-b border-zinc-200 pb-4 sm:flex-row sm:items-end sm:justify-between']) }}>
    <div class="min-w-0">
        @if($back)
            <a class="inline-flex min-h-11 items-center gap-2 text-base font-semibold text-emerald-800 hover:underline" href="{{ $back['href'] }}">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 5 4 12l7 7M4 12h16"/></svg>
                {{ $back['label'] }}
            </a>
        @endif
        @if($eyebrow)<p class="mt-1 text-[11px] font-bold uppercase tracking-[.14em] text-emerald-800">{{ $eyebrow }}</p>@endif
        <h1 class="mt-1 font-sans text-2xl font-semibold tracking-tight text-zinc-950">{{ $title }}</h1>
        @if($description)<p class="mt-1 max-w-3xl text-sm leading-5 text-zinc-600">{{ $description }}</p>@endif
    </div>
    @if(trim($slot) !== '')<div class="flex min-w-0 flex-wrap items-center gap-2">{{ $slot }}</div>@endif
</header>
