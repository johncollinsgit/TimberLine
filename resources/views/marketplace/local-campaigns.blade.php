@extends('marketplace.management-layout', ['consoleRole' => 'operator', 'consoleContext' => 'Markets & Makers', 'consoleTab' => 'advertising', 'consoleTitle' => 'Local placements', 'consoleBase' => '/marketplace/operations'])
@section('title', 'Local placements')
@section('content')
<div class="page-shell">
    <h1>Local placements</h1>
    @include('marketplace.partials.local-campaigns')
    <section class="panel">
        <h2>Publish a placement</h2>
        <p>Link to a published event in Georgia or the Carolinas. The roundup includes markets within seven days. Sponsored placements and perks only go to readers who also opted in to sponsor messages.</p>
        <form class="stack" method="post" action="{{ route('marketplace.operator.campaigns.store') }}" data-local-placement>
            @csrf
            <label>Placement
                <select name="kind" required>
                    @foreach(['editorial'=>'Free editorial pick','sponsored'=>'Reviewed sponsorship','perk'=>'Pre-funded perk'] as $kind => $label)
                        <option value="{{ $kind }}" @selected(old('kind',$selected ? 'sponsored' : 'editorial') === $kind)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label>Market
                <select name="market_id" required>
                    <option value="">Choose a market</option>
                    @foreach($markets as $market)
                        <option value="{{ $market->id }}" @selected((int)old('market_id') === $market->id)>{{ $market->name }} · {{ $market->dateLabel() }}</option>
                    @endforeach
                </select>
            </label>
            <label>Headline<input name="title" maxlength="120" value="{{ old('title',$selected?->title) }}" required></label>
            <label>What should people know?<textarea rows="3" maxlength="500" name="description" required>{{ old('description') }}</textarea></label>
            <div class="form-grid">
                <label>Starts (Eastern)<input name="starts_at" type="datetime-local" value="{{ old('starts_at', now('America/New_York')->format('Y-m-d\TH:i')) }}" required></label>
                <label>Ends (Eastern)<input name="ends_at" type="datetime-local" required value="{{ old('ends_at') }}"></label>
            </div>
            <label data-kinds="sponsored perk">Sponsor’s public name<input name="sponsor" maxlength="100" value="{{ old('sponsor',$selected?->name) }}"></label>
            <section data-kinds="sponsored" class="stack">
                <label>Reviewed inquiry
                    <select name="request_id">
                        <option value="">Independent local sponsor</option>
                        @foreach($inquiries as $inquiry)
                            <option value="{{ $inquiry->id }}" @selected((int)old('request_id',$selected?->id) === $inquiry->id)>{{ $inquiry->name }} · {{ $inquiry->title }} · up to ${{ number_format($inquiry->budget_cents/100,2) }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Single spot fee in cents<input type="number" step="1" min="1" max="10000000" name="placement_cents" value="{{ old('placement_cents',$selected?->budget_cents ?? \App\Services\Marketplace\PilotPolicy::current()['monday_cents']) }}"></label>
                <small>The linked maker’s name replaces the sponsor label. Record verified results separately in Advertising inquiries.</small>
            </section>
            <section data-kinds="perk" class="stack">
                <label>Verified funds received (USD cents)<input type="number" step="1" min="1" name="funded_cents" value="{{ old('funded_cents') }}"></label>
                <label>Cost per redemption (USD cents)<input type="number" step="1" min="1" name="cost_cents" value="{{ old('cost_cents') }}"></label>
                <label>Passport stamps required<input type="number" step="1" min="1" name="threshold" value="{{ old('threshold',1) }}"></label>
                <label>Private funding reference<input name="funding_reference" maxlength="240" autocomplete="off"></label>
                <small>Enter a unique accounting reference for money already received. Never enter account or card numbers.</small>
            </section>
            <label><input type="checkbox" name="reviewed" required value="1"> I reviewed the copy, market and any agreed fee or cleared funds. Publishing does not collect money.</label>
            <button class="button" @disabled($markets->isEmpty())>Publish on schedule</button>
            @if($markets->isEmpty())<p>No upcoming published markets with a recognized state.</p>@endif
        </form>
    </section>
    <h2>Placement history</h2>
    @forelse($campaigns as $entry)
        <section class="panel">
            <small>{{ $entry->label() }} · {{ $entry->market?->name }}</small>
            <h3>{{ $entry->title }}</h3><p>{{ $entry->description }}</p>
            <p>{{ $entry->starts_at->timezone('America/New_York')->format('M j Y, g:i a') }} – {{ $entry->ends_at->timezone('America/New_York')->format('M j Y, g:i a') }} ET</p>
            @if($entry->kind === 'perk')
                <p>Funding recorded ${{ number_format($entry->funded_cents/100,2) }} · ${{ number_format($entry->cost_cents/100,2) }} per redemption · {{ $entry->threshold }} stamps</p>
            @elseif($entry->kind === 'sponsored')
                <p>Agreed fee ${{ number_format($entry->placement_cents/100,2) }}</p>
            @endif
            @if($entry->ends_at->isPast())
                <strong>Ended</strong>
            @else
                <form method="post" action="{{ route('marketplace.operator.campaigns.state', $entry->id) }}">@csrf
                    <button class="button secondary" name="state" value="{{ $entry->paused_at ? 'resume' : 'pause' }}">{{ $entry->paused_at ? 'Resume' : 'Pause' }}</button>
                </form>
            @endif
        </section>
    @empty
        <p>No placements yet.</p>
    @endforelse
    {{ $campaigns->links() }}
</div>
<script>
    (() => {
        const form = document.querySelector('[data-local-placement]');
        const kind = form.elements.kind;
        function selectFields() {
            for (const group of form.querySelectorAll('[data-kinds]')) {
                group.hidden = !group.dataset.kinds.split(' ').includes(kind.value);
                for (const field of group.querySelectorAll('input,select')) {
                    field.disabled = group.hidden;
                    field.required = !group.hidden && field.name !== 'request_id';
                }
            }
        }
        kind.addEventListener('change',selectFields);
        selectFields();
    })();
</script>
@endsection
