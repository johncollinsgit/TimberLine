@extends('marketplace.management-layout', ['consoleRole' => $hq ? 'operator' : 'maker', 'consoleContext' => $hq ? 'Supplier partnerships' : $maker->name, 'consoleBase' => $hq ? '/marketplace/operations' : '/maker/'.$maker->id, 'consoleTitle' => 'Wholesale'])
@section('title', 'Wholesale partnerships')
@section('content')
@php
    $state = $deal?->status ?? 'new';
    $data = $deal?->payload ?? [];
    $money = fn ($amount) => '$'.number_format($amount / 100, 2);
    $labels = ['new'=>'No invitation', 'requested'=>'Interest received', 'invited'=>'Invited', 'quoted'=>'Awaiting retail price',
        'offered'=>'Awaiting supplier approval', 'approved'=>'Terms approved', 'sample'=>'Practice order ready',
        'shipped'=>'Practice shipment sent', 'rehearsed'=>'Rehearsal complete', 'closed'=>'Closed', 'cancelled'=>'Practice order cancelled',
        'return_review'=>'Supplier review', 'revision_requested'=>'Credit revision requested',
        'credit_approved'=>'Practice credit approved', 'settled'=>'Practice settlement complete'];
@endphp
<style>
.mm-console .partner{max-width:820px;margin:auto;padding:16px;display:grid;gap:14px}
.partner .partner-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,130px),1fr));gap:10px}
.partner fieldset,.partner .partner-row{border:1px solid #ced8d0;border-radius:12px;padding:12px;min-width:0;margin:0;overflow-wrap:anywhere}
.partner :is(h1,h2,p){margin:0}.partner .partner-row{display:flex;gap:8px;justify-content:space-between;flex-wrap:wrap}
.partner input,.partner select{min-width:0;max-width:100%}.partner .notice{margin:0}.partner summary{cursor:pointer}
</style>
<main class="partner">
    <div><h1>Wholesale partnerships</h1><p>Markets &amp; Makers runs the storefront. The supplier quotes costs and ships. No sales commission.</p></div>
    <p class="notice">Private rehearsal only. No listings, payments or shipments go live.</p>
    @if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
    @if($hq)
        <form method="get" class="inline-actions">
            <label>Supplier<select name="maker" required><option value="">Select a maker</option>
                @foreach($makers as $id=>$name)<option value="{{ $id }}" @selected($maker?->id == $id)>{{ $name }}</option>@endforeach
            </select></label>
            <button class="button secondary">Open</button>
        </form>
    @endif
    @if($maker)
        @php
            $url = $hq ? route('marketplace.operator.wholesale.update', $maker->id) : route('marketplace.public.maker.wholesale.update', $maker->id);
            $pricing = $hq && in_array($state,['quoted','offered'],true);
            $editing = !$hq && in_array($state,['invited','quoted','offered'],true);
            $draft = old('lines');
            $recover = old('action') === 'quote' && is_array($draft) && array_is_list($draft) && count($draft) && count($draft) <= 40
                && collect($draft)->every(fn ($row) => is_array($row) && collect($row)->every(fn ($cell) => is_scalar($cell) || $cell === null));
            $rows = $recover ? $draft : ($data['lines'] ?? [[]]);
        @endphp
        <div class="heading-row"><h2>{{ $maker->name }}</h2><span class="badge">{{ $labels[$state] }}</span></div>
        <form class="stack" method="post" action="{{ $url }}">
            @csrf
            <input type="hidden" name="revision" value="{{ $data['revision'] ?? 0 }}">
            @if($hq && in_array($state,['new','closed','requested'],true))
                <button class="button" name="action" value="invite">Invite to quote</button>
            @elseif(!$hq && in_array($state,['new','closed'],true))
                <button class="button" name="action" value="request">Request an invitation</button>
            @elseif($state === 'requested')
                <p>We’ll review your request. Invitations appear here.</p>
            @elseif(isset($data['lines']))
                <p>Ships within {{ $data['ship_days'] }} days. {{ $data['terms'] }}</p>
                @if($pricing)
                    <input type="hidden" name="minimum_bps" value="{{ $policy['margin_bps'] }}">
                    <p>Minimum margin after supplier freight is {{ $policy['margin_bps']/100 }}% before processing and other costs.</p>
                @endif
                @foreach($data['lines'] as $i=>$line)
                    <div class="partner-row">
                        <div><strong>{{ $line['name'] }}</strong> · {{ $line['sku'] }} · {{ $line['stock'] }} available
                            <p>{{ $money($line['cost']) }} cost + {{ $money($line['freight']) }} freight each</p>
                            @if(isset($line['retail']))<p>{{ $money($line['retail']) }} retail @if($hq) · {{ $money($line['margin']) }} gross margin ({{ $line['margin_bps']/100 }}%)@endif</p>@endif
                        </div>
                        @if($pricing)
                            @php
                                $landed = $line['cost'] + $line['freight'];
                                $minimum = intdiv($landed * 10000 + 9999 - $policy['margin_bps'],10000 - $policy['margin_bps']);
                                $retail = old('retail.'.$i, isset($line['retail']) ? $line['retail']/100 : '');
                            @endphp
                            <label>Retail price ($)<input type="number" min="{{ $minimum/100 }}" step=".01" inputmode="decimal" name="retail[]" data-landed="{{ $landed }}" required value="{{ is_scalar($retail) ? $retail : '' }}">
                                <small>Minimum {{ $money($minimum) }} <output></output></small>
                            </label>
                        @endif
                    </div>
                @endforeach
                @if($pricing)
                    <script>
                        document.querySelectorAll('[data-landed]').forEach(input => {
                            const output = input.parentElement.querySelector('output');
                            function preview(){
                                const price = Math.round(input.valueAsNumber * 100);
                                const margin = price - Number(input.dataset.landed);
                                output.textContent = price > 0 ? ' · $' + (margin / 100).toFixed(2) + ' margin (' + (100 * margin / price).toFixed(2) + '%)' : '';
                            }
                            input.addEventListener('input', preview);
                            preview();
                        });
                    </script>
                @endif
                @if($pricing || (!$hq && $state === 'offered'))
                    <label class="check"><input type="checkbox" name="accept" value="1" required> I approve these prices, quantities, shipping and return terms.</label>
                    <button class="button" name="action" value="{{ $pricing ? 'price' : 'approve' }}">{{ $pricing ? 'Send prices for approval' : 'Approve agreement' }}</button>
                @endif
                @if(isset($data['agreement_id']))
                    <p>Agreement #{{ $data['agreement_id'] }} · both parties approved</p>
                    @if(isset($data['sample']))
                        @php
                            $sample = $data['sample'];
                            $issue = $sample['issue'] ?? null;
                            $summary = \App\Services\Marketplace\WholesalePartnership::summary($sample);
                        @endphp
                        <div class="partner-row">
                            <div>
                                <strong>{{ $sample['units'] }} × {{ $sample['sku'] }}</strong>
                                @if($state === 'sample') · Ship by {{ $sample['due'] }}@endif
                                @if(isset($sample['tracking']))<p>Practice tracking · {{ $sample['tracking'] }}</p>@endif
                                @if($issue)
                                    <p>{{ $issue['reason'] === 'damage' ? 'Damage' : 'Return' }} · {{ $issue['units'] }} affected</p>
                                    <p>Customer refund {{ $money($issue['customer_refund_cents']) }} · Supplier credit {{ $money($issue['supplier_credit_cents']) }}</p>
                                @endif
                            </div>
                            <div>
                                <strong>{{ in_array($state, ['return_review', 'revision_requested'], true) ? 'Before adjustments' : 'Practice totals' }}</strong>
                                <p>Supplier {{ $money($summary['supplier_cents']) }}
                                    @if($hq) · Net retail {{ $money($summary['retail_cents']) }} · Margin {{ $money($summary['margin_cents']) }}@endif
                                </p>
                            </div>
                        </div>
                        @if($state === 'sample')
                            <div class="inline-actions">
                                @if(!$hq)<button class="button" name="action" value="ship">Simulate shipment</button>@endif
                                <button class="button secondary" name="action" value="cancel">Cancel practice order</button>
                            </div>
                        @elseif($hq && $state === 'shipped')
                            <button class="button" name="action" value="received">Confirm practice delivery</button>
                        @elseif(!$hq && $state === 'return_review')
                            <label class="check"><input type="checkbox" name="accept" value="1" required> I reviewed this practice credit against the agreed terms.</label>
                            <div class="inline-actions">
                                <button class="button" name="action" value="approve_credit">Approve practice credit</button>
                                <button class="button secondary" name="action" value="revise_credit" formnovalidate>Request revision</button>
                            </div>
                        @elseif($hq && in_array($state, ['rehearsed', 'credit_approved'], true))
                            <label class="check"><input type="checkbox" name="accept" value="1" required> I checked the supplier amount, freight and margin.</label>
                            <button class="button" name="action" value="settle">Confirm practice settlement</button>
                        @endif
                    @endif
                    @if($hq && in_array($state, ['approved', 'cancelled', 'settled'], true))
                        <div class="partner-grid">
                            <label>Variant<select name="line">@foreach($data['lines'] as $i=>$line)<option value="{{ $i }}">{{ $line['sku'] }}</option>@endforeach</select></label>
                            <label>Units<input name="units" type="number" value="1" min="1" required></label>
                        </div>
                        <button class="button" name="action" value="sample">Start practice order</button>
                    @endif
                @endif
            @endif
        </form>
        @if($hq && in_array($state, ['rehearsed', 'revision_requested'], true))
            <details @if($state === 'revision_requested' || $errors->any()) open @endif>
                <summary>Practice a return or damage claim</summary>
                <form method="post" action="{{ $url }}" class="stack">
                    @csrf
                    <input type="hidden" name="revision" value="{{ $data['revision'] }}">
                    <p>Enter totals for the affected units under the approved terms. Use zero if no credit applies.</p>
                    <div class="partner-grid">
                        <label>Reason<select name="reason" required>
                            <option value="return">Return</option>
                            <option value="damage" @selected(($issue['reason'] ?? '') === 'damage')>Damage</option>
                        </select></label>
                        <label>Units affected<input name="affected" type="number" min="1" max="{{ $sample['units'] }}" value="{{ $issue['units'] ?? 1 }}" required></label>
                        <label>Customer refund ($)<input name="customer_refund" type="number" min="0" step="0.01" inputmode="decimal" required></label>
                        <label>Supplier credit ($)<input name="supplier_credit" type="number" min="0" step="0.01" inputmode="decimal" required></label>
                    </div>
                    <button class="button secondary" name="action" value="issue">Send for supplier review</button>
                </form>
            </details>
        @endif
        @if($editing)
            <details @if($state === 'invited' || $errors->any()) open @endif>
                <summary>{{ $state === 'invited' ? 'Quote a product' : 'Revise quote and reset approvals' }}</summary>
                <form action="{{ $url }}" method="post" class="stack" id="supplier-quote">
                    @csrf
                    <input type="hidden" name="revision" value="{{ $data['revision'] }}">
                    <div class="stack" id="supplier-variants">
                        @foreach($rows as $i=>$row)
                            <fieldset class="partner-grid">
                                <label>Product &amp; variant<input required name="lines[{{ $i }}][name]" value="{{ $row['name'] ?? '' }}" maxlength="150" placeholder="Soy candle · Pine 8 oz"></label>
                                <label>SKU<input required name="lines[{{ $i }}][sku]" value="{{ $row['sku'] ?? '' }}" maxlength="80"></label>
                                <label>Cost each ($)<input type="number" inputmode="decimal" required min=".01" step=".01" name="lines[{{ $i }}][cost]" value="{{ $recover ? ($row['cost'] ?? '') : (isset($row['cost']) ? $row['cost']/100 : '') }}"></label>
                                <label>Freight each ($)<input type="number" inputmode="decimal" required min="0" step=".01" name="lines[{{ $i }}][freight]" value="{{ $recover ? ($row['freight'] ?? '') : ($row['freight'] ?? 0)/100 }}"></label>
                                <label>Available<input required type="number" name="lines[{{ $i }}][stock]" min="1" value="{{ $row['stock'] ?? '' }}"></label>
                                <button class="text-link" type="button" data-remove>Remove</button>
                            </fieldset>
                        @endforeach
                    </div>
                    <button type="button" class="button secondary" id="add-variant">Add a variant</button>
                    <label>Days to ship<input type="number" min="1" max="365" required name="ship_days" value="{{ is_scalar(old('ship_days')) ? old('ship_days') : ($data['ship_days'] ?? '') }}"></label>
                    <label>Payment, shipping and return terms<textarea name="terms" required maxlength="1500">{{ is_string(old('terms')) ? old('terms') : ($data['terms'] ?? '') }}</textarea></label>
                    <button class="button" name="action" value="quote">Submit private quote</button>
                </form>
            </details>
            <script>
                (() => {
                    const rows = document.querySelector('#supplier-variants');
                    const add = document.querySelector('#add-variant');
                    function indexRows(){
                        [...rows.children].forEach((row, i) => {
                            row.querySelector('[data-remove]').hidden = rows.children.length === 1;
                            row.querySelectorAll('input').forEach(input => input.name = input.name.replace(/^lines\[\d+\]/, 'lines[' + i + ']'));
                        });
                        add.disabled = rows.children.length >= 40;
                    }
                    rows.addEventListener('click', e => {
                        if (e.target.matches('[data-remove]') && rows.children.length > 1) {
                            e.target.closest('fieldset').remove();
                            indexRows();
                        }
                    });
                    add.addEventListener('click', () => {
                        const row = rows.firstElementChild.cloneNode(true);
                        row.querySelectorAll('input').forEach(input => input.value = '');
                        rows.append(row);
                        indexRows();
                        row.querySelector('input').focus();
                    });
                    indexRows();
                })();
            </script>
        @endif
        @if(!in_array($state,['new','closed'],true))
            <details><summary>End this proposal</summary>
                <form action="{{ $url }}" method="post">@csrf<input type="hidden" name="revision" value="{{ $data['revision'] }}">
                    <button class="button secondary" name="action" value="close">Close partnership</button>
                </form>
            </details>
        @endif
    @endif
    @if($hq)
        <h2>Recent proposals</h2>
        @foreach($deals as $entry)
            @if(isset($makers[$entry->subject_id]))
                <a class="partner-row" href="?maker={{ $entry->subject_id }}"><strong>{{ $makers[$entry->subject_id] }}</strong><span>{{ $labels[$entry->status] }}</span></a>
            @endif
        @endforeach
        {{ $deals->links('marketplace.partials.pagination') }}
    @endif
</main>
@endsection
