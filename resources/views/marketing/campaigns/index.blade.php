<x-layouts::app title="Marketing Campaigns">
    <div class="cm">
        @include('marketing.campaigns.navigation')
        <header class="cm-between">
            <h1>Campaigns</h1>
            <a class="cm-btn primary" href="{{ route('marketing.campaigns.create') }}">+ New campaign</a>
        </header>
        <section class="cm-panel">
            <form class="cm-filter" method="GET" action="{{ route('marketing.campaigns') }}">
                <input type="search" aria-label="Search campaigns" placeholder="Find a campaign, subject or group" name="search" value="{{ request()->string('search') }}">
                <select name="channel" aria-label="Channel">
                    <option value="">All channels</option>
                    <option value="email" @selected(request('channel') === 'email')>Email</option>
                    <option value="sms" @selected(request('channel') === 'sms')>Text (SMS)</option>
                </select>
                <select name="status" aria-label="Status">
                    <option value="">All statuses</option>
                    @foreach(['draft','ready_for_review','active','queued','scheduled','sending','sent','completed','paused','archived','failed'] as $status)
                        <option value="{{ $status }}" @selected(request('status') === $status)>{{ Str::headline($status) }}</option>
                    @endforeach
                </select>
                <button class="cm-btn">Search</button>
                @if(request()->anyFilled(['search','channel','status']))<a class="cm-link" href="{{ route('marketing.campaigns') }}">Reset</a>@endif
            </form>
            <div class="cm-table campaigns">
                <div class="cm-row cm-columns"><span>Campaign</span><span>Status</span><span>Audience</span><span>Recipients</span><span></span></div>
                @forelse($campaigns as $campaign)
                    @php($url = route('marketing.campaigns.show', $campaign))
                    <div class="cm-row">
                        <div>
                            <a class="cm-name" href="{{ $url }}">{{ $campaign->name }}</a>
                            <div class="cm-muted">{{ $campaign->channel === 'email' ? 'Email' : 'Text (SMS)' }} · Updated {{ $campaign->updated_at?->format('M j, Y') }}</div>
                        </div>
                        <div><span class="cm-status">{{ Str::headline($campaign->status) }}</span></div>
                        <div>@include('marketing.campaigns.groups')</div>
                        <a class="cm-link" href="{{ $url }}?audience=1#audience">{{ number_format($campaign->recipients_count) }}<span class="cm-mobile"> {{ Str::plural('recipient', $campaign->recipients_count) }}</span></a>
                        <a class="cm-btn" href="{{ $url }}" aria-label="View {{ $campaign->name }}">View campaign</a>
                    </div>
                @empty
                    <div class="cm-pad cm-muted">{{ request()->anyFilled(['search','channel','status']) ? 'No campaigns match these filters.' : 'Start with New campaign to write a message and choose a group.' }}</div>
                @endforelse
            </div>
            @if($campaigns->hasPages())<div class="cm-pad">{{ $campaigns->links() }}</div>@endif
        </section>
    </div>
</x-layouts::app>
