<x-layouts::app.sidebar title="Watershed Co-op"><flux:main><style>.ws{max-width:1160px;margin:auto;color:#173e3b;font-size:16px}.ws h1{font-size:34px;font-weight:650}.ws h2{scroll-margin-top:5rem;font-size:23px;margin:20px 0}.ws h3{font-size:19px;font-weight:600}.ws section,.ws article{background:#fff;border:1px solid #d7e4df;border-radius:14px;padding:24px;margin:18px 0}.ws p{line-height:1.6}.ws button,.ws .button{display:inline-block;background:#173e3b;color:white;border-radius:8px;padding:10px 17px;margin:8px 8px 8px 0}.ws input,.ws select,.ws textarea{border:1px solid #94b2a6;border-radius:6px;padding:9px;max-width:100%}.ws .grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px}.ws .quiet{color:#527268;font-size:14px}.ws summary{padding:12px;cursor:pointer}.ws label{display:block;margin:10px 0}.ws button:disabled{opacity:.55;cursor:not-allowed}.ws .notice{padding:15px;background:#edf4f2;border-radius:10px}</style><div class="ws">
@php
    $actionUrl = fn ($action) => route('watershed.action', ['action' => $action, 'tenant' => $tenant->slug]);
    $inReview = fn ($application) => in_array($application['status'], ['pending', 'needs_parent_review'], true);
    $pendingPlacements = fn ($application) => collect($application['data']['children'])->where('placement_status', 'pending')->count();
    $placementCount = $applications->filter($inReview)->sum($pendingPlacements);
@endphp
<x-watershed-back :tenant="$tenant" />
<h1>Watershed Co-op</h1><p>{{ $term->name }} · School year {{ $term->school_year }}–{{ $term->school_year+1 }} · Placement cutoff September 1 · Through grade {{ $maximum }}</p>
<a href="{{ route('community.home',['tenant'=>$tenant->slug]) }}">Everbranch Community</a> · <a href="https://watershedfellowship.com/register" target="_blank" rel="noopener">Parent registration</a>
@if(session('status'))<p role="status" class="notice">{{ session('status') }}</p>
@endif

@if($errors->any())<div role="alert">@foreach($errors->all() as $e)<p>{{ $e }}</p>
@endforeach
</div>
@endif

<section x-data="{
    query: '', payment: '', approximate: false, count: {{ $applications->count() }},
    normalize(value) {
        return value.toLowerCase().normalize('NFD').replace(/\p{M}/gu, '').replace(/[^\p{L}\p{N}]/gu, '')
    },
    filter() {
        const needle = this.normalize(this.query)
        const rows = Array.from(this.$el.querySelectorAll('[data-registrant]'))
        const candidates = rows.filter(row => !this.payment || row.dataset.payment === this.payment)
        const matching = predicate => candidates.filter(row =>
            JSON.parse(row.dataset.registrant).some(value => predicate(this.normalize(value)))
        )
        let results = matching(value => value.includes(needle))
        this.approximate = false
        if (!results.length && /^\p{L}{5,}$/u.test(needle)) {
            // Accept one omitted letter only when a direct search found nothing.
            const patterns = Array.from(needle).slice(1).map((_, i) =>
                new RegExp(needle.slice(0, i + 1) + '\\p{L}' + needle.slice(i + 1), 'u')
            )
            results = matching(value => patterns.some(pattern => pattern.test(value)))
            this.approximate = results.length > 0
        }
        const visible = new Set(results)
        for (const row of rows) row.hidden = !visible.has(row)
        this.count = visible.size
    }
}" x-effect="filter()">
    <h2 id="applications">Applications</h2>
    @if ($applications->isNotEmpty())
        <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:end;margin-bottom:12px">
            <label style="flex:1 1 280px;min-width:0">Search registrants
                <input type="search" maxlength="80" style="display:block;width:100%" placeholder="Parent, child, email or phone" autocomplete="off" x-model="query">
            </label>
            <label>Payment
                <select style="display:block" x-model="payment">
                    <option value="">All payments</option>
                    @foreach (['Paid', 'Unpaid', 'No charge', 'No invoice', 'Payment review', 'Checkout pending'] as $label)
                        <option>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <button type="button" @click="query = ''; payment = ''">Clear filters</button>
        </div>
        <p role="status" x-text="count ? (approximate ? 'Possible spelling match · ' : '') + count + ' of {{ $applications->count() }} applications shown' : 'No matching families. Try a shorter name or clear the filters.'"></p>
    @endif
    <p class="quiet">{{ $term->name }} totals</p>
    <div class="grid">
        @foreach (['pending', 'accepted', 'registered', 'declined'] as $status)
            <p><b>{{ $status === 'pending' ? $applications->whereIn('status', ['pending', 'needs_parent_review'])->count() : $applications->where('status', $status)->count() }}</b> {{ ucwords(str_replace('_', ' ', $status)) }}</p>
        @endforeach
    </div>
    @if ($placementCount)
        <p class="notice"><strong>{{ $placementCount }} {{ Str::plural('placement request', $placementCount) }} to review</strong></p>
    @endif
    @forelse ($applications->sortByDesc(fn ($application) => $inReview($application) && $pendingPlacements($application) > 0) as $a)
        @php
            $family = $families->get($a['family_id']);
            $contact = $a['data']['contact'] ?? [];
            $invoice = $a['invoice'];
            $payment = match ($invoice?->status) {
                'paid' => 'Paid',
                'unpaid' => 'Unpaid',
                'open', 'creating' => 'Checkout pending',
                null => $a['status'] === 'registered' && ! $a['amount_cents'] ? 'No charge' : 'No invoice',
                default => 'Payment review',
            };
            $searchFields = array_filter([
                $family['name'] ?? '', $family['email'] ?? '', $a['data']['guardianSignature'] ?? '',
                ...array_column($a['data']['children'], 'name'),
                ...\Illuminate\Support\Arr::only($contact, ['parentName', 'motherName', 'fatherName', 'spouseName', 'phone', 'motherPhone', 'fatherPhone', 'spousePhone']),
            ], 'is_string');
        @endphp
        <article data-registrant="{{ json_encode(array_values($searchFields)) }}" data-payment="{{ $payment }}" style="overflow-wrap:anywhere">
            @include('watershed.family-contact')
            @foreach (collect($a['data']['children'])->sortByDesc(fn ($child) => $child['placement_status'] === 'pending') as $child)
                @include('watershed.application-placement', ['application' => $a, 'reviewable' => $inReview($a)])
            @endforeach

            @if ($inReview($a))
                @php($needsPlacementReview = $pendingPlacements($a) > 0)
                <form method="post" action="{{ $actionUrl('accept') }}">
                    @csrf
                    <input type="hidden" name="application_id" value="{{ $a['id'] }}">
                    <input type="hidden" name="version" value="{{ $a['version'] }}">
                    <label>Leadership note (visible to parent) <textarea name="reason" maxlength="2000"></textarea></label>
                    @if ($needsPlacementReview)
                        <p class="quiet">The family is approved when the final placement decision is saved.</p>
                    @endif
                    <button @disabled($needsPlacementReview)>Approve family</button>
                    <button formaction="{{ $actionUrl('decline') }}">Decline family</button>
                </form>
            @endif
        </article>
    @empty
        <p>No applications yet.</p>
    @endforelse
</section>
<section><h2 id="registration">Registration</h2><p>{{ $term->registration_open?'Open for applications':'Closed for applications' }}. Leadership controls admissions; classes have no capacity limits.</p><form method="post" action="{{ $actionUrl('term') }}">@csrf<input type="hidden" name="term_id" value="{{ $term->id }}"><input type="hidden" name="open" value="{{ $term->registration_open?'0':'1' }}"><button>{{ $term->registration_open?'Close registration':'Open registration' }}</button></form><details><summary>Create the next semester</summary><form method="post" action="{{ $actionUrl('new-term') }}">@csrf<label>School year starting in <input type="number" name="year" min="2026" max="2040" value="{{ $term->school_year }}" required></label><label>Semester <select name="semester"><option value="fall">Fall</option><option value="spring">Spring of the following calendar year</option></select></label><button>Create closed semester</button></form></details></section>
<section><h2 id="class-rosters">Class rosters</h2><div class="grid">@foreach($classes as $key=>$name)<div><h3>{{ $name }}</h3>@foreach($applications->whereIn('status',['accepted','registered']) as $a)@foreach($a['data']['children'] as $c)@if($c['class']===$key)<p>{{ $c['name'] }}<span class="quiet"> · {{ $a['status']==='registered'?'Complete':'Awaiting payment' }}</span></p>
@endif

@endforeach

@endforeach
</div>
@endforeach
</div></section>
<section><h2 id="family-preapproval">Family preapproval</h2><p>Preapproval applies to future complete applications. Accepting one semester does not automatically preapprove future semesters.</p>@foreach($imports as $import)<div class="notice"><p>Roster match needed: {{ $import['name'] }}</p><form method="post" action="{{ $actionUrl('preapprove') }}">@csrf<input type="hidden" name="import_id" value="{{ $import['id'] }}"><input type="hidden" name="preapproved" value="1"><select name="family_id" required><option value="">Choose verified family</option>@foreach($families as $f)<option value="{{ $f['id'] }}">{{ $f['name'] }} · {{ $f['email'] }}</option>
@endforeach
</select><button>Confirm match and preapprove</button></form></div>
@endforeach

<details><summary>Manage family preapprovals</summary>@foreach($families as $f)<form method="post" action="{{ $actionUrl('preapprove') }}">@csrf<input type="hidden" name="family_id" value="{{ $f['id'] }}"><input type="hidden" name="preapproved" value="{{ $f['preapproved']?'0':'1' }}"><p>{{ $f['name'] }} · {{ $f['email'] }} <button>{{ $f['preapproved']?'Remove preapproval':'Preapprove family' }}</button></p></form>
@endforeach
</details></section>
<section><h2 id="email-delivery">Email delivery</h2>@foreach($deliveries as $state=>$count)<p>{{ ucfirst($state) }}: {{ $count }}</p>
@endforeach
<p class="quiet">Uncertain deliveries require provider review; they are never resent automatically.</p></section></div></flux:main></x-layouts::app.sidebar>
