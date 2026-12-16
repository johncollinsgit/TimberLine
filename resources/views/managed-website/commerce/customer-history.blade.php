@if($canLink ?? false)
    <section class="rounded-xl border border-zinc-200 bg-white p-4 text-sm text-zinc-900">
        @if($snapshot)
            <header class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-base font-semibold">Linked purchase history</h2>
                <span class="rounded-lg bg-emerald-50 px-3 py-2 font-semibold text-emerald-900">{{ $snapshot['confirmed_purchase_count'] }} confirmed purchases</span>
                @if(data_get($snapshot, 'rewards.balance') !== null)
                    <span>{{ $snapshot['rewards']['label'] }} · {{ $snapshot['rewards']['balance'] }}</span>
                @endif
            </header>
            <p class="mt-2 text-zinc-600">Customer #{{ $snapshot['customer_id'] }} · Verified links only{{ $snapshot['has_more'] ? ' · Recent activity' : '' }}</p>
            @if($snapshot['issues'] || $snapshot['unverified_record_count'])<p class="mt-2 text-amber-800">Some records need review. Only confirmed purchases count toward this total.</p>@endif
            <div class="mt-3 divide-y divide-zinc-100">
                @forelse($snapshot['purchases'] as $purchase)
                    <div class="flex flex-wrap items-center justify-between gap-2 py-3">
                        <strong>{{ $purchase['number'] ?: 'Purchase' }}</strong>
                        <span>{{ str($purchase['channel'] ?: $purchase['source'])->headline() }}</span>
                        <span>{{ $purchase['confirmed'] ? str($purchase['status'])->headline() : 'Needs review' }}</span>
                        @if($purchase['amount_minor'] !== null && $purchase['currency_scale'] === 2)
                            <span>{{ strtoupper($purchase['currency']) }} {{ number_format($purchase['amount_minor']/100, 2) }}</span>
                        @endif
                    </div>
                @empty
                    <p class="text-zinc-600">No linked purchases yet.</p>
                @endforelse
            </div>
        @else
            <details @if($query !== '' || $errors->has('reason')) open @endif>
                <summary class="cursor-pointer py-2 text-base font-semibold">Link verified customer history</summary>
                <form method="GET" action="{{ route('managed-website.customers.show', $customer) }}" class="mt-2 grid gap-2 sm:grid-cols-[minmax(0,1fr)_auto]">
                    <input type="hidden" name="tenant" value="{{ $site->tenant->slug }}">
                    <input required minlength="2" maxlength="120" name="profile_search" type="search" value="{{ $query }}" aria-label="Find customer profiles" placeholder="Name, phone or email" class="min-h-11 min-w-0 rounded-lg border border-zinc-300 px-3">
                    <button class="min-h-11 rounded-lg border border-zinc-300 px-4 font-semibold">Find profiles</button>
                </form>
                @if($matches->isNotEmpty())
                    <form method="POST" action="{{ route('managed-website.customers.link', ['tenant' => $site->tenant->slug, 'customer' => $customer]) }}" class="mt-4 grid gap-3">
                        @csrf
                        @foreach($matches as $candidate)
                            <label class="flex cursor-pointer items-center gap-3 rounded-lg bg-zinc-50 p-3">
                                <input type="radio" required name="profile_id" value="{{ $candidate->id }}">
                                <span class="min-w-0 break-words"><strong>#{{ $candidate->id }} · {{ $candidate->first_name }} {{ $candidate->last_name }}</strong><br>{{ $candidate->email }} {{ $candidate->phone }}</span>
                            </label>
                        @endforeach
                        <label>How did you verify this match?<textarea name="reason" required minlength="8" maxlength="1000" rows="2" class="mt-1 w-full rounded-lg border border-zinc-300 px-3 py-2"></textarea></label>
                        <label><input type="checkbox" name="confirmed" value="1" required> I verified both records belong to this customer. Communication permissions stay unchanged.</label>
                        <button class="min-h-11 rounded-lg bg-emerald-900 px-4 font-semibold text-white sm:justify-self-start">Link history</button>
                    </form>
                @elseif($query !== '')
                    <p class="mt-3 text-zinc-600">No matching profiles in this business.</p>
                @endif
            </details>
        @endif
    </section>
@endif
