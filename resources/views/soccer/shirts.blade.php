<x-layouts::app.sidebar title="T-shirt reconciliation · Wren Soccer">
    <flux:main>
        <div class="mx-auto max-w-6xl space-y-6 text-zinc-900">
            <x-watershed-back :tenant="$tenant" />
            <header class="flex flex-wrap items-end justify-between gap-4">
                <h1 class="text-2xl font-semibold tracking-tight">T-shirt reconciliation</h1>
                @if ($season)
                    <div class="flex flex-wrap items-end gap-3">
                        <form action="{{ route('soccer.workspace', ['section' => 'shirts']) }}" method="get">
                            <input type="hidden" name="tenant" value="{{ $tenant->slug }}">
                            <label class="block text-sm font-medium" for="shirt-season">Season</label>
                            <div class="mt-1 flex items-center gap-2">
                                <select class="rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm" id="shirt-season" name="season" onchange="this.form.requestSubmit()">
                                    @foreach ($seasons as $option)
                                        <option value="{{ $option->id }}" @selected($option->id === $season->id)>{{ $option->name }}</option>
                                    @endforeach
                                </select>
                                <noscript><button class="rounded-lg border px-3 py-2 text-sm">Show season</button></noscript>
                            </div>
                        </form>
                        <a class="inline-flex items-center gap-2 rounded-lg bg-emerald-950 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-900"
                           href="{{ route('soccer.workspace', ['section' => 'shirts', 'tenant' => $tenant->slug, 'season' => $season->id, 'download' => 'csv']) }}">
                            <flux:icon.arrow-down-tray class="size-4" aria-hidden="true" />
                            Export CSV
                        </a>
                    </div>
                @endif
            </header>

            @if ($errors->any())
                <div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900">
                    @foreach ($errors->all() as $error)
                        <p>{{ $error }}</p>
                    @endforeach
                </div>
            @endif

            @if (! $season)
                <p class="rounded-xl border border-zinc-200 bg-white p-6">Shirt requests will appear when a soccer season is available.</p>
            @else
                <section aria-label="Season shirt requests" class="overflow-hidden rounded-xl border border-zinc-200 bg-white">
                    <dl class="grid grid-cols-2 sm:grid-cols-3">
                        <div class="col-span-2 border-b border-zinc-200 bg-emerald-50 px-4 py-3 text-emerald-950 sm:col-span-1 sm:border-r sm:border-b-0 sm:px-5 sm:py-4">
                            <dt class="text-sm font-medium">Ready to order</dt>
                            <dd class="mt-1 text-3xl font-semibold tabular-nums tracking-tight">{{ $report['totals']['required'] }}</dd>
                            <dd class="mt-1 text-sm">{{ trans_choice(':count player shirt|:count player shirts', $report['totals']['players']) }} · {{ trans_choice(':count coach shirt|:count coach shirts', $report['totals']['coaches']) }}</dd>
                            @if (count($report['review']))
                                <dd class="mt-1 text-sm"><a class="font-medium underline underline-offset-2" href="#shirts-review">{{ count($report['review']) }} needing review</a></dd>
                            @endif
                        </div>
                        @foreach (['volunteers' => 'Volunteer coach requests', 'pending' => 'Pending player requests'] as $key => $label)
                            <div @class(['px-4 py-3 sm:px-5 sm:py-4', 'border-r border-zinc-200' => $loop->first])>
                                <dt class="text-sm font-medium">
                                    @if (count($report[$key]))
                                        <a class="text-emerald-900 underline underline-offset-2" href="#shirts-{{ $key }}">{{ $label }}</a>
                                    @else
                                        {{ $label }}
                                    @endif
                                </dt>
                                <dd class="mt-1 text-3xl font-semibold tabular-nums tracking-tight">{{ count($report[$key]) }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </section>

                <section aria-labelledby="order-list" class="space-y-4">
                    <div>
                        <h2 id="order-list" class="text-xl font-semibold tracking-tight">Order by team and size</h2>
                        <p class="mt-1 text-sm text-zinc-600">Counts come from registered players and assigned coaches with a team and size. Check these quantities against any supplier orders already placed.</p>
                    </div>
                    @forelse (collect($report['groups'])->groupBy('team') as $team => $groups)
                        <div class="overflow-hidden rounded-xl border border-zinc-200 bg-white">
                            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-zinc-200 bg-zinc-50 px-4 py-3 sm:px-5">
                                <h3 class="flex items-center gap-2 text-base font-semibold">
                                    @php($teamColor = config('soccer.teams.'.$groups->first()['team_key'].'.color'))
                                    @if ($teamColor)<span aria-hidden="true" class="h-4 w-1.5 rounded-sm" style="background-color: {{ $teamColor }}"></span>@endif
                                    {{ $team }}
                                </h3>
                                <span class="text-sm font-medium text-emerald-900">{{ trans_choice(':count shirt|:count shirts', $groups->sum('required')) }}</span>
                            </div>
                            <table class="w-full text-left text-sm">
                                <caption class="sr-only">Shirts to order for {{ $team }}</caption>
                                <thead class="text-zinc-600"><tr>
                                    <th scope="col" class="w-1/3 px-4 py-2 font-medium sm:px-5">Shirt size</th>
                                    <th scope="col" class="px-3 py-2 font-medium">Recipients</th>
                                    <th scope="col" class="px-4 py-2 text-right font-medium sm:px-5">Quantity</th>
                                </tr></thead>
                                <tbody class="divide-y divide-zinc-100 border-t border-zinc-200">
                                    @foreach ($groups as $group)
                                        <tr>
                                            <th scope="row" class="px-4 py-3 align-top font-semibold sm:px-5">{{ $group['size'] }}</th>
                                            <td class="px-3 py-3 align-top">
                                                <details>
                                                    <summary class="cursor-pointer font-medium text-emerald-900 hover:underline">{{ $group['kind'] }} {{ str('name')->plural($group['required']) }}</summary>
                                                    <ul class="mt-2 space-y-1 text-zinc-600">
                                                        @foreach ($group['names'] as $name)
                                                            <li>{{ $name }}</li>
                                                        @endforeach
                                                    </ul>
                                                </details>
                                            </td>
                                            <td class="px-4 py-3 text-right align-top text-base font-semibold tabular-nums sm:px-5">{{ $group['required'] }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @empty
                        <p class="rounded-xl border border-zinc-200 bg-white p-5 text-sm text-zinc-600">No confirmed shirt quantities for this season yet.</p>
                    @endforelse
                </section>

                @foreach ([
                    ['key' => 'review', 'title' => 'Shirts needing review', 'description' => 'Confirm these details before adding the shirts to an order.'],
                    ['key' => 'volunteers', 'title' => 'Volunteer coach shirts', 'description' => 'Sizes come from volunteer sign-ups. Check the preferred teams against coach assignments before adding shirts to the order.'],
                    ['key' => 'pending', 'title' => 'Pending player requests', 'description' => 'These new shirt requests enter the order when the players are registered.'],
                ] as $queue)
                    @php($rows = $report[$queue['key']])
                    @if (count($rows))
                        <section aria-labelledby="shirts-{{ $queue['key'] }}" class="overflow-hidden rounded-xl border border-zinc-200 bg-white">
                            <div class="space-y-1 px-4 py-4 sm:px-5">
                                <h2 id="shirts-{{ $queue['key'] }}" class="text-lg font-semibold tracking-tight">{{ $queue['title'] }} <span class="text-sm font-normal text-zinc-600">({{ count($rows) }})</span></h2>
                                <p class="text-sm text-zinc-600">{{ $queue['description'] }}</p>
                                @if ($queue['key'] === 'volunteers')
                                    <dl aria-label="Volunteer requests by shirt size" class="flex flex-wrap gap-2 pt-2">
                                        @foreach (collect($rows)->countBy('size') as $size => $count)
                                            <div class="flex items-center gap-2 rounded-md bg-zinc-100 px-2.5 py-1 text-sm">
                                                <dt>{{ $size ?: 'Size needed' }}</dt><dd class="font-semibold tabular-nums">{{ $count }}</dd>
                                            </div>
                                        @endforeach
                                    </dl>
                                @endif
                            </div>
                            <details @if ($queue['key'] === 'review') open @endif>
                                <summary class="cursor-pointer border-t border-zinc-200 px-4 py-3 text-sm font-medium text-emerald-900 hover:bg-zinc-50 sm:px-5">{{ ['review' => 'Review shirt details', 'volunteers' => 'View volunteer requests', 'pending' => 'View pending players'][$queue['key']] }}</summary>
                                <div class="overflow-x-auto">
                                    <table class="w-full text-left text-sm">
                                        <caption class="sr-only">{{ $queue['title'] }}</caption>
                                        <thead class="border-y border-zinc-200 bg-zinc-50 text-zinc-600"><tr>
                                            <th scope="col" class="px-4 py-2 font-medium">Name</th>
                                            <th scope="col" class="px-3 py-2 font-medium">{{ $queue['key'] === 'volunteers' ? 'Preferred teams' : 'Team' }}</th>
                                            <th scope="col" class="px-3 py-2 font-medium">Size</th>
                                            <th scope="col" class="px-3 py-2 font-medium">Status</th>
                                        </tr></thead>
                                        <tbody class="divide-y divide-zinc-100">
                                            @foreach ($rows as $row)
                                                <tr>
                                                    <th scope="row" class="px-4 py-3 font-medium">{{ $row['name'] }}</th>
                                                    <td class="px-3 py-3">{{ $row['team'] }}</td>
                                                    <td class="px-3 py-3">{{ $row['size'] ?: 'Size needed' }}</td>
                                                    <td class="px-3 py-3 text-zinc-600">{{ $row['reason'] }}</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </details>
                        </section>
                    @endif
                @endforeach
            @endif
        </div>
    </flux:main>
</x-layouts::app.sidebar>
