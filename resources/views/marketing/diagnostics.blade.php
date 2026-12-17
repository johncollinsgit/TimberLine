<x-layouts::app title="Advanced Diagnostics">
    <style>
        .eb-diagnostics { max-width:66rem; margin:auto; display:grid; gap:1rem; min-width:0; }
        .eb-diagnostics header,.eb-diagnostics .summary { display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:.6rem }
        .eb-diagnostics h1 { font-size:1.5rem; font-weight:700; line-height:1.25 }
        .eb-diagnostics p { font-size:.9rem; line-height:1.45 }
        .eb-diagnostics :is(.fb-btn,input,select,summary,.return) { min-height:44px }
        .eb-diagnostics :is(.fb-btn,.return) { display:inline-flex; align-items:center; justify-content:center }
        .eb-diagnostics .return { text-decoration:underline; font-weight:600 }
        .eb-diagnostics :is(details,.deliveries) { background:#fff; border:1px solid #d0ded6; border-radius:14px; overflow:hidden; color:#19362f }
        .eb-diagnostics details { padding:.3rem .9rem }
        .eb-diagnostics summary { display:flex; align-items:center; justify-content:space-between; list-style:none; font-weight:600; cursor:pointer }
        .eb-diagnostics summary::-webkit-details-marker { display:none }
        .eb-diagnostics summary:after { content:"+"; font:600 22px/1 system-ui }
        .eb-diagnostics details[open] summary:after { content:"−" }
        .eb-diagnostics form { display:flex; flex-wrap:wrap; gap:.75rem; align-items:end; padding:.6rem 0 }
        .eb-diagnostics label { display:grid; flex:1 1 10rem; font-size:.875rem; gap:.25rem; min-width:0 }
        .eb-diagnostics :is(input,select) { width:100%; min-width:0; font-size:1rem; border:1px solid #a4b5ac; border-radius:8px; padding:.5rem; background-color:white }
        .eb-diagnostics select { padding-right:2rem }
        .eb-diagnostics article { padding:1rem; display:grid; align-items:center; grid-template-columns:1fr 1fr 1.6fr; gap:.75rem; font-size:.95rem }
        .eb-diagnostics article + article { border-top:1px solid #dde6e0 }
        .eb-diagnostics small { display:block; margin-top:.2rem; font-size:.82rem; color:#485d54 }
        .eb-diagnostics .empty { padding:1rem }
        @media(max-width:670px) {
            .eb-diagnostics article { grid-template-columns:1fr 1fr; gap:.55rem; overflow-wrap:anywhere }
            .eb-diagnostics article p { grid-column:1/-1 }
            .eb-diagnostics form { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:.5rem }
            .eb-diagnostics form .fb-btn { grid-column:1/-1 }
        }
        @media(max-width:389px) { .eb-diagnostics form { grid-template-columns:minmax(0,1fr) } }
    </style>
    <main class="eb-diagnostics">
        <header>
            <div>
                <h1>Advanced Diagnostics</h1>
                <p>{{ $tenant->name }} · Email delivery</p>
            </div>
            <a class="return" href="{{ route('marketing.modules', ['tenant' => $tenant->slug, 'module' => 'diagnostics_advanced']) }}">Branches</a>
        </header>
        @if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
        <details @if($errors->any()) open @endif>
            <summary>Filter deliveries</summary>
            <form method="GET" action="{{ route('marketing.diagnostics.index') }}">
                <input type="hidden" name="tenant" value="{{ $tenant->slug }}">
                <label>From (UTC)<input type="date" name="from" required value="{{ $filters['from'] }}"></label>
                <label>To (UTC)<input type="date" name="to" required value="{{ $filters['to'] }}"></label>
                <label>Status
                    <select name="status">
                        @foreach(\App\Services\Marketing\AdvancedDiagnostics::FILTERS as $key => $label)
                            <option value="{{ $key }}" @selected($filters['status'] === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                @if($canFilterCustomers)
                    <label>Customer number<input type="number" name="customer" min="1" inputmode="numeric" placeholder="All customers" value="{{ $filters['customer'] ?? '' }}"></label>
                @endif
                <button class="fb-btn fb-btn-secondary">Apply filters</button>
            </form>
        </details>
        <div class="summary">
            <div>
                <strong>{{ number_format($results->total()) }} {{ str('delivery')->plural($results->total()) }} · {{ \App\Services\Marketing\AdvancedDiagnostics::FILTERS[$filters['status']] }}</strong>
                <p>{{ $filters['from'] }} – {{ $filters['to'] }} UTC @isset($filters['customer']) · Customer #{{ $filters['customer'] }} @endisset</p>
            </div>
            @if($results->total())
                <a class="fb-btn fb-btn-primary" href="{{ route('marketing.diagnostics.export', $params) }}">Download CSV</a>
            @endif
        </div>
        <section class="deliveries" aria-label="Delivery results">
            @forelse($results as $row)
                <article>
                    <div><strong>{{ $row['reference'] }}</strong><small>{{ $row['attempted'] }} UTC</small></div>
                    <div><strong>{{ $row['outcome'] }}</strong><small>Sender setup · {{ $row['setup'] }}</small></div>
                    <p>{{ $row['action'] }}</p>
                </article>
            @empty
                <div class="empty">
                    <p>No deliveries match this view.</p>
                    @if($filters['status'] !== 'all')
                        <a class="return" href="{{ route('marketing.diagnostics.index', ['status' => 'all'] + $params) }}">All attempts in this period</a>
                    @elseif(isset($filters['customer']))
                        <a class="return" href="{{ route('marketing.diagnostics.index', \Illuminate\Support\Arr::except($params, 'customer')) }}">View all customers</a>
                    @else
                        <p>Try a different date range of up to 31 days.</p>
                    @endif
                </div>
            @endforelse
        </section>
        @if($results->hasPages()){{ $results->links() }}@endif
        @if($results->total())<p>Share delivery references with support. The CSV excludes customer addresses and message content.</p>@endif
    </main>
</x-layouts::app>
