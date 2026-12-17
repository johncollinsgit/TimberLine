<x-layouts::app :title="$group->name">
    <div class="cm" x-data>
        @include('marketing.campaigns.navigation')
        @if($origin = $linkedCampaigns->firstWhere('id', request()->integer('campaign')))
            <a class="cm-link" href="{{ route('marketing.campaigns.show', $origin) }}">← Back to {{ $origin->name }}</a>
        @endif
        <header class="cm-between">
            <div>
                <h1>{{ $group->name }}</h1>
                <p class="cm-muted">{{ number_format($memberCount) }} members · {{ $group->is_internal ? 'Internal' : 'Standard' }} group</p>
                @if($group->description)<p>{{ $group->description }}</p>@endif
            </div>
            <div class="cm-line">
                <a class="cm-btn" href="{{ route('marketing.groups.edit', $group) }}">Edit group</a>
                @if($group->is_internal)<a class="cm-btn" href="{{ route('marketing.groups.send', $group) }}">Direct send</a>@endif
                @if($memberCount)
                    <a class="cm-btn primary" href="{{ route('marketing.campaigns.create', ['group_id' => $group->id]) }}">New campaign</a>
                @endif
            </div>
        </header>
        @if($linkedCampaigns->isNotEmpty())
            <details class="cm-panel cm-detail">
                <summary>Campaigns using this group ({{ $linkedCampaigns->count() }})</summary>
                <div class="cm-pad cm-stack">
                    @foreach($linkedCampaigns as $campaign)
                        <a class="cm-link" href="{{ route('marketing.campaigns.show', $campaign) }}">{{ $campaign->name }}</a>
                    @endforeach
                </div>
            </details>
        @endif
        <section class="cm-panel">
            <div class="cm-pad cm-between">
                <h2>Group members</h2>
                <div class="cm-line">
                    <a class="cm-link" href="#add" @click="$refs.add.open = true">+ Add members</a>
                    <a class="cm-link" href="#import" @click="$refs.csv.open = true">Import CSV</a>
                </div>
            </div>
            <form method="GET" action="{{ route('marketing.groups.show', $group) }}" class="cm-filter">
                <input type="search" aria-label="Find a member" placeholder="Find by name, email or phone" name="member_search" value="{{ $memberSearch }}">
                @if($origin)<input type="hidden" name="campaign" value="{{ $origin->id }}">@endif
                <button class="cm-btn">Search</button>
                @if($memberSearch)<a href="{{ route('marketing.groups.show', $group) }}" class="cm-link">Reset</a>@endif
            </form>
            <div class="cm-table members">
                <div class="cm-row cm-columns"><span>Member</span><span>Email</span><span>Phone</span><span></span></div>
                @forelse($members as $member)
                    <div class="cm-row">
                        <a class="cm-name" href="{{ route('marketing.customers.show', $member) }}">{{ trim($member->first_name.' '.$member->last_name) ?: 'Profile #'.$member->id }}</a>
                        <span>{{ $member->email ?: '—' }}</span>
                        <span>{{ $member->phone ?: '—' }}</span>
                        <form method="POST" action="{{ route('marketing.groups.members.remove', [$group, $member]) }}" @submit="if (!confirm('Remove this member from the group?')) $event.preventDefault()">
                            @csrf
                            @method('DELETE')
                            <button class="cm-btn">Remove</button>
                        </form>
                    </div>
                @empty
                    <p class="cm-pad cm-muted">{{ $memberSearch ? 'No members match your search.' : 'Add members or import a CSV to start this group.' }}</p>
                @endforelse
            </div>
            @if($members->hasPages())<div class="cm-pad">{{ $members->links() }}</div>@endif
        </section>
        <div class="cm-panel">
            <details class="cm-detail" id="add" x-ref="add" @if($candidateSearch || !$memberCount) open @endif>
                <summary>Add members</summary>
            <article class="rounded-3xl border border-zinc-200 bg-zinc-50 p-5 sm:p-6 space-y-4">
                <form method="GET" action="{{ route('marketing.groups.show', $group) }}#add" class="grid gap-2 sm:grid-cols-3">
                    <div class="sm:col-span-2">
                        <input type="text" name="candidate_search" value="{{ $candidateSearch }}" placeholder="Search profiles not yet in this group"
                               class="w-full rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-950">
                    </div>
                    <button type="submit" class="rounded-xl border border-zinc-300 bg-zinc-50 px-3 py-2 text-sm font-semibold text-zinc-700">Search</button>
                </form>

                <div class="space-y-2">
                    @forelse($candidates as $candidate)
                        <form method="POST" action="{{ route('marketing.groups.members.add', $group) }}" class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2">
                            @csrf
                            <input type="hidden" name="marketing_profile_id" value="{{ $candidate->id }}">
                            <div class="text-sm text-zinc-800">
                                {{ trim((string) ($candidate->first_name . ' ' . $candidate->last_name)) ?: ('Profile #' . $candidate->id) }}
                                <div class="text-xs text-zinc-500">{{ $candidate->email ?: $candidate->phone ?: 'No contact' }}</div>
                            </div>
                            <button type="submit" class="inline-flex rounded-full border border-zinc-300 bg-emerald-100 px-3 py-1 text-xs font-semibold text-emerald-900">
                                Add
                            </button>
                        </form>
                    @empty
                        <div class="rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-500">No candidate profiles found.</div>
                    @endforelse
                </div>
            </article>
            </details>
            <details class="cm-detail" id="import" x-ref="csv">
                <summary>Import CSV and view import history</summary>
            <article class="rounded-3xl border border-zinc-200 bg-zinc-50 p-5 sm:p-6 space-y-4">
                <h3 class="text-sm font-semibold text-zinc-950">CSV Import</h3>
                <x-admin.help-hint tone="neutral" title="Expected columns">
                    Upload CSV files with columns: <code>email</code>, <code>phone</code>, <code>first_name</code>, <code>last_name</code>. Email/phone are normalized for matching.
                </x-admin.help-hint>
                <form method="POST" action="{{ route('marketing.groups.import-csv', $group) }}" enctype="multipart/form-data" class="space-y-3">
                    @csrf
                    <input type="file" name="csv_file" accept=".csv,text/csv" required
                           class="block w-full rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-950 file:mr-3 file:rounded-lg file:border-0 file:bg-zinc-100 file:px-3 file:py-1 file:text-xs file:text-zinc-950">
                    <label class="inline-flex items-center gap-2 text-sm text-zinc-700">
                        <input type="checkbox" name="dry_run" value="1" class="rounded border-zinc-300 bg-zinc-50">
                        Dry run (no membership changes)
                    </label>
                    <button type="submit" class="inline-flex rounded-full border border-sky-300/35 bg-sky-100 px-4 py-2 text-sm font-semibold text-sky-900">Run Import</button>
                </form>

                <div class="space-y-2">
                    <h4 class="text-xs uppercase tracking-[0.2em] text-zinc-500">Recent Import Runs</h4>
                    @forelse($recentRuns as $run)
                        <div class="rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2 text-xs text-zinc-700">
                            <div>Run #{{ $run->id }} · {{ $run->status }} · {{ $run->file_name ?: 'n/a' }}</div>
                            <div class="mt-1 text-zinc-500">
                                Started: {{ optional($run->started_at)->format('Y-m-d H:i') ?: '—' }}
                                · Finished: {{ optional($run->finished_at)->format('Y-m-d H:i') ?: '—' }}
                            </div>
                        </div>
                    @empty
                        <div class="rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-500">No import runs yet.</div>
                    @endforelse
                </div>
            </article>
            </details>
        </div>
    </div>
</x-layouts::app>
