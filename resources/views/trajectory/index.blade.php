@php($trajectoryStandalone = \App\Support\Auth\TrajectoryApp::onHost(request()))
@php($trajectoryEntry = isset($trajectorySurface) && in_array($trajectorySurface, ['personal','business'], true) ? url('/trajectory/'.$trajectorySurface.'/') : route('trajectory.index'))
<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"><meta name="csrf-token" content="{{ csrf_token() }}"><meta name="robots" content="noindex,nofollow"><meta name="theme-color" content="#25766b"><title>Trajectory · Your money, in focus</title>@if(isset($trajectorySurface) && in_array($trajectorySurface, ['personal','business'], true))<link rel="manifest" href="/trajectory/{{ $trajectorySurface }}/manifest.webmanifest"><link rel="apple-touch-icon" href="/trajectory-brand/{{ $trajectorySurface }}-192.png"><meta name="apple-mobile-web-app-capable" content="yes">@elseif($trajectoryStandalone)<link rel="manifest" href="/trajectory/manifest.webmanifest"><link rel="apple-touch-icon" href="/trajectory-brand/personal-192.png"><style>.tr-signout{border:0;background:transparent;color:inherit;font:inherit;font-size:12px;min-height:44px;padding:0 12px;text-decoration:underline;text-underline-offset:3px;cursor:pointer}.tr-signout:focus-visible{outline:2px solid currentColor}</style>@endif</head><body class="trajectory-site">
    @vite('resources/js/trajectory/app.js')
    @php($primaryTabs = ['overview'=>['⌂','Home'],'home-transactions'=>['⇄','Transactions'],'budget'=>['▦','Budget'],'planning'=>['↗','Plan']] + ($spaces->contains('kind','household') ? ['debt'=>['↘','Debt']] : []) + ['accounts'=>['▤','Accounts']])
    <main id="trajectory" class="tr-app" data-viewer-id="{{ request()->user()->getAuthIdentifier() }}" data-spaces="{{ json_encode($spaces->map->only(['id','name','kind'])->values()) }}" data-invite="{{ request('invite','') }}" data-access-url="{{ route('platform.contact') }}" data-surface="{{ $trajectorySurface ?? '' }}">
        <div id="tr-mobile-overlay" class="tr-mobile-overlay" aria-hidden="true" hidden></div>
        <section id="tr-mobile-splash" class="tr-mobile-splash" aria-label="Loading Trajectory" hidden>
            <div><svg class="tr-splash-art" viewBox="0 0 200 200" aria-hidden="true"><circle class="tr-splash-orbit" cx="100" cy="100" r="84"/><circle class="tr-splash-orbit" cx="100" cy="100" r="65" stroke-dasharray="2 12"/><path class="tr-splash-path" d="M46 137L84 99L111 117L154 67M121 67H154V100"/><circle class="tr-splash-glow" cx="46" cy="137" r="5"/><circle class="tr-splash-glow" cx="154" cy="67" r="5"/></svg><p class="tr-splash-wordmark">trajectory<span>.</span></p><p class="tr-splash-caption">A little clarity.<br>More room for what matters.</p><button type="button" id="tr-splash-skip" class="tr-splash-skip">Skip introduction</button></div>
        </section>
        <aside id="tr-mobile-drawer" class="tr-sidebar" aria-label="Trajectory navigation" tabindex="-1">
            <button type="button" id="tr-mobile-close" class="tr-mobile-close" aria-label="Close navigation">×</button>
            <a class="tr-wordmark" href="{{ $trajectoryEntry }}"><span class="tr-logo" aria-hidden="true">↗</span>trajectory<span class="tr-brand-dot">.</span></a>
            <p class="tr-nav-label">YOUR MONEY, IN FOCUS</p>
            <nav class="tr-tabs tr-primary-navigation" aria-label="Trajectory sections">
                @foreach($primaryTabs as $key=>$item)
                <button data-tab="{{ $key }}" @if($key==='debt') hidden @endif @if($key==='overview') aria-current="page" @endif><span aria-hidden="true">{{ $item[0] }}</span>{{ $item[1] }}</button>
                @endforeach
                @if($spaces->contains('kind','household'))<button type="button" data-tab="house" hidden><span aria-hidden="true">⌂</span>House</button>@endif
            </nav>
            <details class="tr-nav-tools"><summary>More tools</summary><nav class="tr-tabs" aria-label="Financial tools">@foreach(['analysis'=>['◴','Analysis'],'transactions'=>['⇄','Review transactions'],'money-flow'=>['⇢','Money flow'],'history'=>['◷','Cash flow & history'],'bills'=>['▣','Bills & goals'],'medical'=>['♡','Medical sharing'],'assets'=>['◈','Wealth & debt'],'business'=>['▥','Business'],'anomalies'=>['!','Category anomalies'],'profit'=>['▤','Profit & loss'],'sales-tax'=>['▤','Sales tax'],'tax'=>['✓','Tax review'],'companies'=>['▦','Businesses'],'legacy-overview'=>['↗','Detailed forecast']] as $key=>$item)<button data-tab="{{ $key }}"><span aria-hidden="true">{{ $item[0] }}</span>{{ $item[1] }}</button>@endforeach</nav></details>
            <div class="tr-sidebar-bottom"><div class="tr-drawer-photo" aria-hidden="true"><img src="{{ asset('images/marketplace/studio.jpg') }}" alt="" loading="lazy"><span>Room for what matters.</span></div><details class="tr-help-menu"><summary>Help &amp; information</summary><div><a href="{{ route('legal.support') }}">Help &amp; support ↗</a><a href="{{ route('platform.contact') }}">Contact Everbranch ↗</a><div class="tr-footer-legal"><a href="{{ route('legal.privacy') }}">Privacy</a><a href="{{ route('legal.terms') }}">Terms</a></div><a href="{{ route('trajectory.welcome') }}">About Trajectory ↗</a></div></details>@if($trajectoryStandalone)<form action="{{ route('logout', absolute: false) }}" method="post">@csrf<button class="tr-signout" type="submit">Sign out</button></form>@else<a href="{{ route('home') }}">← Back to Everbranch</a>@endif<div class="tr-user"><span class="tr-avatar">{{ mb_substr(auth()->user()->name,0,1) }}</span><div>{{ auth()->user()->name }}<small>Private financial workspace</small></div></div></div>
        </aside>
        <div class="tr-workspace">
        <div class="tr-mobile-bar"><a class="tr-mobile-brand" href="{{ $trajectoryEntry }}"><span class="tr-logo" aria-hidden="true">↗</span>trajectory<span>.</span></a><div id="tr-mobile-top-actions"></div><button type="button" id="tr-mobile-menu" class="tr-mobile-menu" aria-label="Open navigation" aria-controls="tr-mobile-drawer" aria-expanded="false"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M4 6H20M4 12H20M4 18H20"/></svg></button></div>
        <header class="tr-header">
            <div class="tr-heading-main">
                <button id="tr-back" type="button" aria-label="Back to previous view" hidden>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m14 5-7 7 7 7M7 12h14"/></svg><span>Back</span>
                </button>
                <div class="tr-page-heading">
                    <h1 id="tr-page-title">Home</h1>
                    <div id="tr-context">Loading your financial picture…</div>
                    <span id="tr-mobile-period-label"></span>
                    <button type="button" class="tr-plan-ask" data-action="home-ask" aria-haspopup="dialog" aria-label="Ask Everbranch">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10 4q1 8 8 9-7 1-8 9-1-8-8-9 7-1 8-9ZM19 2v6m-3-3h6"/></svg>Ask
                    </button>
                </div>
                <label id="tr-home-scope-field" hidden><select id="tr-home-scope" aria-label="Finance view"></select></label>
            </div>
            <div id="tr-month-nav" class="tr-month-nav" role="group" aria-label="Browse calendar months" hidden>
                <button type="button" id="tr-month-prev" aria-label="Previous month" disabled>‹</button>
                <button type="button" id="tr-month-picker" aria-label="Choose reporting month" aria-expanded="false" aria-haspopup="dialog" aria-controls="tr-calendar-chooser" disabled>
                    <strong id="tr-month-name"></strong><span id="tr-month-year"></span><span class="tr-month-chevron" aria-hidden="true">⌄</span>
                </button>
                <button type="button" id="tr-month-next" aria-label="Next month" disabled>›</button>
                <div id="tr-calendar-chooser" role="dialog" aria-label="Choose reporting month" hidden>
                    <form>
                        <label>Month<select name="month" aria-label="Month" required>
                            @foreach(['January','February','March','April','May','June','July','August','September','October','November','December'] as $i=>$name)
                                <option value="{{ sprintf('%02d', $i + 1) }}">{{ $name }}</option>
                            @endforeach
                        </select></label>
                        <label>Year<input type="number" name="year" aria-label="Year" inputmode="numeric" min="1000" max="9999" required></label>
                        <div><button type="button" data-current-calendar>Current month</button><button type="button" data-close-calendar>Cancel</button><button type="submit">Show month</button></div>
                    </form>
                </div>
            </div>
            <div class="tr-header-actions tr-actions">
                <div class="tr-header-filters">
                    <div id="tr-space-tabs" class="tr-space-tabs" role="tablist" aria-label="Finance view"></div>
                </div>
                <div class="tr-header-priority">
                <button type="button" id="tr-add-account" class="tr-icon-action" data-action="add-account" aria-label="Add Account" title="Add Account" @disabled($spaces->isEmpty())>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 10h14M4 8l6-4 6 4M5 10v7m5-7v7m5-7v4M3 19h10m6-5v6m-3-3h6"/></svg>
                    <span class="tr-action-text">Add Account</span>
                </button>
                <button type="button" class="tr-icon-action" data-action="vf-inbox" aria-label="Open expense notifications" title="Expense notifications">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg><span class="tr-action-text">Notifications</span>
                </button>
                <button type="button" id="tr-add" class="tr-primary tr-icon-action" aria-label="Add to your plan" title="Add to your plan">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg><span class="tr-action-text">Add to your plan</span>
                </button>
                <button type="button" id="tr-date-toggle" class="tr-date-toggle tr-icon-action" aria-label="Dates and view options" aria-controls="tr-report-controls" aria-expanded="false" aria-haspopup="dialog" title="Dates and view options">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 4h14a2 2 0 0 1 2 2v14H3V6a2 2 0 0 1 2-2ZM7 2v5M17 2v5M3 10h18M7 14h3M14 14h3M7 17h3"/></svg>
                </button>
                </div>
            </div>
        </header>
        <div id="tr-feedback" role="status" aria-live="polite" hidden></div>
        <section id="tr-first-account" class="tr-notice" hidden>
            <strong>Set up your financial space</strong>
            <p>Start with an account, then review your transactions, bills and monthly budget.</p>
            <button type="button" data-action="welcome-open">Open guided setup</button>
        </section>
        <div id="tr-invite" hidden class="tr-notice">You have a household invitation. <button id="tr-accept">Accept invitation</button></div>
        <div id="tr-report-controls" class="tr-report-controls">
            <div class="tr-report-controls-heading">
                <h2 id="tr-report-controls-title">Dates &amp; view</h2>
                <button type="button" id="tr-date-close" aria-label="Close date and view options">Done</button>
            </div>
            <div id="tr-context-controls"></div>
            <div class="tr-report-strip">
                <label id="tr-company-label" hidden>Organization<select id="tr-company"></select></label>
                <label class="tr-account-picker">Account<select id="tr-account-filter" aria-label="Filter financial figures by account"><option value="">All accounts</option></select></label>
                <label class="tr-period-field">Period
                    <select id="tr-range" aria-label="Reporting period">
                        @foreach(['day' => 'Today', 'week' => 'Week', 'month' => 'Month', 'quarter' => 'Quarter', 'year' => 'Year', 'all' => 'All history', 'custom' => 'Custom'] as $value => $label)
                        <option value="{{ $value }}" @selected($value === 'month')>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <div id="tr-grouping-controls" hidden><span class="tr-control-label">Group by</span></div>
                <button type="button" id="tr-options-toggle" aria-label="Report options" title="Report options" aria-controls="tr-report-options" aria-expanded="false">
                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true"><path d="M3 7h5m5 0h8M3 17h9m5 0h4"/><circle cx="10.5" cy="7" r="2.5"/><circle cx="14.5" cy="17" r="2.5"/></svg>
                    <span class="tr-options-text">Report options</span>
                </button>
                <div id="tr-date-fields" hidden>
                    <label>Start date<input id="tr-start" type="date"></label>
                    <label>End date<input id="tr-end" type="date"></label>
                </div>
            </div>
            <div id="tr-report-options" hidden>
                <div id="tr-analysis-controls"></div>
                <div class="tr-report-utilities">
                    <button type="button" class="tr-compact-ask" data-action="home-ask">Ask Everbranch</button>
                    <button id="tr-compare" type="button" aria-pressed="false">Compare last year</button>
                    <button id="tr-refresh" type="button"><svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 7v5h-5M20 12a8 8 0 1 0-2.34 5.66"/></svg>Refresh</button>
                </div>
            </div>
        </div>
        @php($homeTabs = ['overview'=>'Summary','home-transactions'=>'Transactions','home-pies'=>'Pie Graphs','home-bills'=>'Upcoming Bills','home-review'=>'Transaction Review'])
        <label id="tr-home-choice" hidden>Home view
            <select id="tr-home-view-picker">@foreach($homeTabs as $key=>$label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select>
        </label>
        <nav id="tr-home-tabs" role="tablist" aria-label="Home views" hidden>
            @foreach($homeTabs as $key=>$label)
            <button type="button" role="tab" id="tr-tab-{{ $key }}" data-home-view="{{ $key }}" aria-controls="tr-content" aria-selected="{{ $key === 'overview' ? 'true' : 'false' }}" tabindex="{{ $key === 'overview' ? '0' : '-1' }}">{{ $label }}</button>
            @endforeach
        </nav>
        <div class="tr-home-landscape" aria-hidden="true"></div>
        <div id="tr-content" aria-busy="true"><div class="tr-empty">Loading Home…</div></div>
        <dialog id="tr-dialog" class="tr-dialog" aria-labelledby="tr-dialog-title"><form id="tr-form"><header><h2 id="tr-dialog-title">Add to your plan</h2><button type="button" id="tr-close" aria-label="Close dialog">×</button></header><div id="tr-fields"></div><div id="tr-form-error" class="tr-error" role="alert" hidden></div><footer><button type="button" id="tr-cancel">Cancel</button><button type="submit" class="tr-primary" id="tr-save">Save</button></footer></form></dialog>
        </div>
    </main>
    @php($phoneIcons = [
        'overview' => 'M3 10l9-7 9 7v9q0 2-2 2h-4v-7H9v7H5q-2 0-2-2z',
        'home-transactions' => 'M3 7h17m-4-4 4 4-4 4m5 6H4m4 4-4-4 4-4',
        'budget' => 'M11 3a9 9 0 1 0 10 10H11zM15 2v7h7a8 8 0 0 0-7-7Z',
        'planning' => 'M2 17l7-7 4 4 8-9M14 5h7v7',
        'debt' => 'M5 5h14q3 0 3 3v8q0 3-3 3H5q-3 0-3-3V8q0-3 3-3zM2 10h20M6 15h4',
        'accounts' => 'M2 9h20L12 3 2 9ZM5 12v6m7-6v6m7-6v6M2 21h20',
    ])
    <nav class="vf-mobile-nav" aria-label="Primary phone navigation">@foreach($primaryTabs as $key=>$item)<button type="button" data-tab="{{ $key }}" @if($key==='debt') hidden @endif @if($key==='overview') aria-current="page" @endif><svg viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $phoneIcons[$key] }}"/></svg>{{ $item[1] }}</button>@endforeach</nav>
</body></html>
