@extends('marketplace.layout')
@section('title', 'Cash box & closeout')
@push('head')
    @include('marketplace.closeout.styles')
@endpush
@section('content')
@php
    $money = \App\Services\Marketplace\MarketCloseout::money(...);
    $decimal = \App\Services\Marketplace\MarketCloseout::decimal(...);
    $amounts = fn ($key, $label, $required = false) => ['inputKey' => $key, 'inputName' => $key, 'key' => $key, 'label' => $label, 'required' => $required, 'amount' => isset($values[$key]) ? $decimal($values[$key]) : ''];
    $scope = hash('sha256', implode('/', [$identity->id, $kind, $subject, $day, $version]));
    $restore = old('scope') === $scope;
    $source = $restore ? old('source') : ($values['source'] ?? 'manual');
    $pending = min(150 - count($rows), $restore && is_array(old('vendors')) ? max(1, count(old('vendors')) - count($rows)) : 1);
    $drawer = $maker?->name ?? 'Market desk';
@endphp
<div class="page-shell co-shell">
    <a class="text-link" href="{{ $maker ? route('marketplace.public.maker.dashboard', $maker->id) : route('marketplace.public.organizer.dashboard', ['date' => $market->id, 'when' => $market->ends_at->isPast() ? 'past' : null]) }}">{{ $maker ? 'Maker dashboard' : 'Market dashboard' }}</a>
    @if(!$maker && $market)
        @include('marketplace.partials.organizer-tools', ['deskPage'=>'closeout'])
    @endif
    <header class="co-header">
        <p>{{ $drawer }} &middot; {{ $market?->name ?? 'Independent sales' }}</p>
        <h1>Cash box &amp; closeout</h1>
        <p>{{ $maker ? 'Keep your own booth count private. The organizer has a separate record.' : 'Count the central drawer. Leave makers’ own sales and drawers out of these totals.' }}</p>
    </header>
    @if($maker)
        <form method="get" action="{{ $base }}" class="co-bar">
            <label>Drawer
                <select name="market">
                    <option value="">Independent sales</option>
                    @foreach($markets as $event)
                        <option value="{{ $event->id }}" @selected($event->id === $market?->id)>{{ $event->name }} · {{ $event->dateLabel() }}</option>
                    @endforeach
                </select>
            </label>
            <button class="button secondary compact">Open drawer</button>
        </form>
    @endif
    @if($first && $first > $last)
        <p class="notice">Your closeout opens on {{ $first }} in {{ $zone }}.</p>
    @else
        <form method="get" action="{{ $base }}" class="co-bar">
            @if(isset($params['market']))<input type="hidden" name="market" value="{{ $params['market'] }}">@endif
            <label>Market day · {{ $zone }}<input type="date" value="{{ $day }}" name="day" required @if($first) min="{{ $first }}" @endif max="{{ $last }}"></label>
            <button class="button secondary compact">Open day</button>
            @if($record)<a class="text-link" href="{{ $export }}">Download saved CSV</a>@endif
        </form>
        @if($days)
            <details class="co-days"><summary>Saved days · {{ count($days) }}</summary>
                @foreach($days as $date => $revision)
                    <a class="text-link" href="{{ $base.'?'.http_build_query(['day' => $date] + $params) }}">{{ $date }}</a>
                @endforeach
            </details>
        @endif
        @if(!$editable && !$record)
            <p class="notice">No count was saved on this day. A newer count has already carried the balances forward.</p>
        @else
            <form id="closeout" action="{{ $base }}" method="post" data-role="{{ $maker ? 'maker' : 'organizer' }}">
                @csrf
                <input type="hidden" name="scope" value="{{ $scope }}">
                <input type="hidden" name="day" value="{{ $day }}">
                <input type="hidden" name="version" value="{{ $version }}">
                @if(isset($params['market']))<input type="hidden" name="market" value="{{ $params['market'] }}">@endif
                @if(!$editable)
                    <p class="notice">This day is locked. Its balances have carried forward.</p>
                @endif
                <section class="co-panel">
                    <h2>Sales &amp; refunds</h2>
                    <p>Enter USD from your records. Split mixed sales by amount actually taken. Enter refunds as positive amounts, even for sales from another day. Blank optional amounts count as zero.</p>
                    <label>Where did these figures come from?
                        <select name="source" @disabled(!$editable)>
                            <option value="manual" @selected($source === 'manual')>Manual tally</option>
                            <option value="report" @selected($source === 'report')>I copied a register or terminal report</option>
                        </select>
                    </label>
                    @foreach(\App\Services\Marketplace\MarketCloseout::TENDERS as $tender => $label)
                        <fieldset class="co-tender">
                            <legend>{{ $label }}</legend>
                            <div class="co-amounts">
                                @include('marketplace.closeout.amount', $amounts($tender.'_sales', 'Sales'))
                                @include('marketplace.closeout.amount', $amounts($tender.'_refunds', 'Refunds'))
                            </div>
                        </fieldset>
                    @endforeach
                    <p>Direct EBT covers purchases at your own terminal. Keep central token issuance and token redemptions separate.</p>
                </section>
                @unless($maker)
                    <section class="co-panel">
                        <h2>Central SNAP &amp; matching funds</h2>
                        <p>Use the dollar value of tokens. Returned means unused value handed back by shoppers. Enter tokens from vendors under reimbursements below.</p>
                        @if(!$previous)<p>Starting a new date or program? Enter any outstanding value from earlier markets once. Later days of this event carry it forward.</p>@endif
                        @foreach(\App\Services\Marketplace\MarketCloseout::PROGRAMS as $program => $label)
                            <fieldset class="co-tender">
                                <legend>{{ $label }}</legend>
                                <div class="co-amounts">
                                    @if($previous)
                                        <div class="co-opening" data-opening="{{ $program }}" data-cents="{{ $previous[$program.'_outstanding'] }}">Carried in <b>{{ $money($previous[$program.'_outstanding']) }}</b></div>
                                    @else
                                        @include('marketplace.closeout.amount', $amounts($program.'_opening', 'Already out'))
                                    @endif
                                    @include('marketplace.closeout.amount', $amounts($program.'_issued', 'Issued today'))
                                    @include('marketplace.closeout.amount', $amounts($program.'_returned', 'Returned unused'))
                                </div>
                                <div class="co-balance">
                                    <span>Redeemed <b data-total="{{ $program }}_redeemed">{{ $money($values[$program.'_redeemed'] ?? 0) }}</b></span>
                                    <span>Outstanding <b data-total="{{ $program }}_outstanding">{{ $money($values[$program.'_outstanding'] ?? $previous[$program.'_outstanding'] ?? 0) }}</b></span>
                                </div>
                            </fieldset>
                        @endforeach
                        <h3>Compare the central EBT report</h3>
                        <p>Optional. Compare only SNAP token transactions, excluding direct sales and matching funds. Leave both blank if you don’t have a report.</p>
                        <div class="co-amounts">
                            @include('marketplace.closeout.amount', $amounts('terminal_sales', 'EBT debits'))
                            @include('marketplace.closeout.amount', $amounts('terminal_refunds', 'EBT reversals'))
                        </div>
                        <div class="co-balance">Report minus net SNAP issued <b data-terminal>{{ isset($values['terminal_variance']) ? $money($values['terminal_variance']) : 'Not compared' }}</b></div>
                    </section>
                @endunless

                <section class="co-panel">
                    <h2>{{ $maker ? 'Token reimbursements' : 'Vendor reimbursements' }}</h2>
                    <p>{{ $maker ? 'Record tokens submitted to the organizer and payments received. Enter only money put into this cash box as received in drawer.' : 'Choose each vendor who turned in tokens or received a payment. Only payments made from this drawer affect expected cash.' }}</p>
                    @unless($previous)<p>Already owed is the unpaid balance before this day. Use it once for each starting balance.</p>@endunless
                    @if(!$vendors && !$rows)<p>No confirmed vendors yet. Assign makers to this event before recording redemptions.</p>@endif
                    <div data-vendors>
                        @foreach($rows as $id => $row)
                            @include('marketplace.closeout.vendor', ['index' => $loop->index])
                        @endforeach
                        @if(!$maker && $editable && $vendors)
                            @for($i = 0; $i < $pending; $i++)
                                @include('marketplace.closeout.vendor', ['index' => count($rows)+$i, 'row' => [], 'id' => null])
                            @endfor
                        @endif
                    </div>
                    @if(!$maker && $editable && $vendors && $pending && count($rows) + $pending < 150)
                        <button type="button" class="button secondary compact" data-add hidden>Add another vendor</button>
                    @endif
                </section>

                <section class="co-panel">
                    <h2>Count the cash box</h2>
                    <p>Count bills and coins. Exclude card, EBT and tokens. Leave sales, refunds and the reimbursements above out of other cash movements.</p>
                    <div class="co-amounts">
                        @include('marketplace.closeout.amount', $amounts('opening', 'Starting cash', true))
                        @include('marketplace.closeout.amount', $amounts('counted', 'Cash counted now', true))
                        @include('marketplace.closeout.amount', $amounts('added', 'Other cash added'))
                        @include('marketplace.closeout.amount', $amounts('removed', 'Other cash removed'))
                    </div>
                    <p>Enter 0 if the drawer started or ended empty.</p>
                </section>

                <section class="co-summary" id="totals">
                    <h2>{{ $record ? 'Saved closeout' : 'Day totals' }} · {{ $day }}</h2>
                    <dl>
                        @foreach(['cash_net' => 'Net cash sales', 'card_net' => 'Net card sales', 'ebt_net' => 'Net direct EBT', 'direct_net' => 'Direct sales after refunds', 'paid' => $maker ? 'Reimbursements received' : 'Reimbursements paid', 'due' => $maker ? 'Still owed to you' : 'Still owed to vendors', 'expected' => 'Expected physical cash', 'counted' => 'Cash counted'] as $key => $label)
                            <div><dt>{{ $label }}</dt><dd data-total="{{ $key }}">{{ isset($values[$key]) ? $money($values[$key]) : '—' }}</dd></div>
                        @endforeach
                    </dl>
                    <strong data-variance role="status">{{ !isset($values['variance']) ? 'Enter a starting and closing count.' : ($values['variance'] === 0 ? 'Cash balances' : $money(abs($values['variance'])).($values['variance'] < 0 ? ' short' : ' over')) }}</strong>
                    <p data-check></p>
                    @if($editable)
                        <p>Save days in order. You can correct this day until a later day is saved. These entries record your figures only. No payments or refunds are sent.</p>
                        <input type="hidden" name="complete" value="1">
                        <button class="button">{{ $record ? 'Save corrected count' : 'Save day closeout' }}</button>
                    @endif
                </section>
            </form>
        @endif
    @endif
</div>
@endsection
@push('scripts')
    @include('marketplace.closeout.preview')
@endpush
