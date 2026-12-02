<x-layouts::app.sidebar title="Watershed Fellowship">
    <flux:main>
        <section class="mx-auto max-w-5xl space-y-6">
            <h1 class="text-3xl font-semibold tracking-tight sm:text-4xl">Watershed Fellowship</h1>

            <div class="grid max-w-3xl grid-cols-1 gap-5 sm:grid-cols-2">
                @foreach ([
                    ['name' => 'Wren Family Soccer', 'route' => 'soccer.workspace', 'photo' => 'soccer.webp'],
                    ['name' => 'Watershed Co-op', 'route' => 'watershed.workspace', 'photo' => 'watershed.webp'],
                ] as $program)
                    <a href="{{ route($program['route'], ['tenant' => $tenant->slug]) }}"
                        class="group relative isolate flex aspect-square items-end overflow-hidden rounded-2xl bg-zinc-950 text-white shadow-sm focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-emerald-600">
                        <img src="{{ asset('community-assets/'.$program['photo']) }}" alt=""
                            class="absolute inset-0 -z-20 size-full object-cover transition-transform motion-safe:group-hover:scale-105">
                        <div aria-hidden="true" class="absolute inset-x-0 bottom-0 -z-10 h-1/2 bg-gradient-to-t from-black to-transparent"></div>
                        <span class="flex w-full items-center justify-between gap-4 p-5 text-xl font-semibold sm:p-6 sm:text-2xl">
                            {{ $program['name'] }}
                            <flux:icon.arrow-right aria-hidden="true" class="size-5 shrink-0" />
                        </span>
                    </a>
                @endforeach
            </div>
        </section>
    </flux:main>
</x-layouts::app.sidebar>
