<x-layouts::app title="Audience groups">
    <div class="cm">
        @include('marketing.campaigns.navigation')
        <header class="cm-between">
            <h1>Audience groups</h1>
            <a class="cm-btn primary" href="{{ route('marketing.groups.create') }}">+ New group</a>
        </header>
        <section class="cm-panel">
            <form method="GET" action="{{ route('marketing.groups') }}" class="cm-filter">
                <input type="search" name="search" aria-label="Find a group" value="{{ $search }}" placeholder="Find a group by name or description">
                <select name="internal" aria-label="Group type">
                    <option value="">All groups</option>
                    <option value="no" @selected($internal === 'no')>Standard</option>
                    <option value="yes" @selected($internal === 'yes')>Internal</option>
                </select>
                <button class="cm-btn">Search</button>
                @if($search || $internal)<a class="cm-link" href="{{ route('marketing.groups') }}">Reset</a>@endif
            </form>
            <div class="cm-table group-list">
                <div class="cm-row cm-columns"><span>Group</span><span>Members</span><span>Updated</span><span></span></div>
                @forelse($groups as $group)
                    <div class="cm-row">
                        <div>
                            <a class="cm-name" href="{{ route('marketing.groups.show', $group) }}">{{ $group->name }}</a>
                            @if($group->is_internal)<span class="cm-status">Internal</span>@endif
                            <p class="cm-muted">{{ Str::limit($group->description, 140) }}</p>
                        </div>
                        <span>{{ number_format($group->members_count) }}<span class="cm-mobile"> members</span></span>
                        <span class="cm-muted">{{ $group->updated_at?->format('M j, Y') }}</span>
                        <a class="cm-btn" href="{{ route('marketing.groups.show', $group) }}">View group</a>
                    </div>
                @empty
                    <p class="cm-pad cm-muted">No groups found.</p>
                @endforelse
            </div>
            @if($groups->hasPages())<div class="cm-pad">{{ $groups->links() }}</div>@endif
        </section>
    </div>
</x-layouts::app>
