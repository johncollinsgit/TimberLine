@php
    $experience = is_array($dashboard['experience_profile'] ?? null) ? $dashboard['experience_profile'] : [];
    $workspace = is_array($experience['workspace'] ?? null) ? $experience['workspace'] : [];
    $hero = is_array($dashboard['hero'] ?? null) ? $dashboard['hero'] : [];
    $summaryCards = is_array($dashboard['summary_cards'] ?? null) ? $dashboard['summary_cards'] : [];
    $nextActions = is_array($dashboard['next_actions'] ?? null) ? $dashboard['next_actions'] : [];
    $selfServiceHome = filled($experience['self_service_home'] ?? null);
    if ($selfServiceHome) {
        // The first shortcut is already the primary action above these rows.
        $nextActions = array_slice($nextActions, 1);
    }
    $pinnedModules = is_array($dashboard['pinned_modules'] ?? null) ? $dashboard['pinned_modules'] : [];
    $dateRange = is_array($dashboard['date_range'] ?? null) ? $dashboard['date_range'] : [];
    $rangeOptions = is_array($dateRange['options'] ?? null) ? $dateRange['options'] : [];
    $upcomingJobs = is_array($dashboard['upcoming_jobs'] ?? null) ? $dashboard['upcoming_jobs'] : [];
    $ownerReporting = is_array($dashboard['owner_reporting'] ?? null) ? $dashboard['owner_reporting'] : null;
    $classCalendar = is_array($dashboard['class_calendar'] ?? null) ? $dashboard['class_calendar'] : null;
    $presentationTenant = request()->attributes->get('current_tenant');
    $productionHome = $presentationTenant instanceof \App\Models\Tenant
        && $presentationTenant->slug === config('tenancy.auth.flagship_tenant_slug')
        && (auth()->user()?->isAdmin() || auth()->user()?->isManager());
    $showcaseWorkspace = $presentationTenant instanceof \App\Models\Tenant
        && (string) $presentationTenant->slug !== (string) config('tenancy.auth.flagship_tenant_slug');
    $fieldWorkspace = $showcaseWorkspace && ($experience['use_case_profile'] ?? '') === 'field_service'
        && ($experience['workspace_focus'] ?? '') !== 'website_sales';
    $workspacePresentation = $showcaseWorkspace
        ? app(\App\Services\Tenancy\WorkspacePresentationService::class)->forTenant($presentationTenant, experience: $experience)
        : null;
    $frontYardLaunch = is_array($dashboard['front_yard_launch'] ?? null) ? $dashboard['front_yard_launch'] : null;
    $workflowHealth = is_array($dashboard['workflow_automation_health'] ?? null) ? $dashboard['workflow_automation_health'] : null;
    $channelPulse = is_array($dashboard['channel_pulse'] ?? null) ? $dashboard['channel_pulse'] : null;
    $channelChart = is_array($channelPulse['chart'] ?? null) ? $channelPulse['chart'] : [];
    $chartLabels = is_array($channelChart['labels'] ?? null) ? array_values($channelChart['labels']) : [];
    $chartCurrent = is_array($channelChart['current'] ?? null) ? array_values($channelChart['current']) : [];
    $chartPrevious = is_array($channelChart['previous'] ?? null) ? array_values($channelChart['previous']) : [];
    $chartCount = max(2, count($chartCurrent));
    $chartMax = max(array_merge([1], array_map('abs', array_merge($chartCurrent, $chartPrevious))));
    $chartPoints = static function (array $values) use ($chartCount, $chartMax): string {
        return collect($values)->map(function ($value, $index) use ($chartCount, $chartMax): string {
            $x = 24 + (($index / ($chartCount - 1)) * 676);
            $y = 190 - (((float) $value / $chartMax) * 156);

            return number_format($x, 2, '.', '').','.number_format($y, 2, '.', '');
        })->implode(' ');
    };
    $chartCurrentPoints = $chartPoints($chartCurrent);
    $chartPreviousPoints = $chartPoints($chartPrevious);
    $chartAxisIndexes = array_values(array_unique([0, (int) floor(($chartCount - 1) * 0.25), (int) floor(($chartCount - 1) * 0.5), (int) floor(($chartCount - 1) * 0.75), $chartCount - 1]));
@endphp

<div class="mx-auto w-full max-w-[1800px] px-3 pb-4 pt-2 sm:px-4 sm:pb-6 sm:pt-3 md:px-6 min-w-0">
    @include('onboarding.partials.guide-nav', ['active' => 'today'])
    @unless($productionHome)
        @include('workspace-settings.home-entry')
    @endunless
    <div class="space-y-4 min-w-0 eb-dashboard-stack">
        <x-workspace-photo-header :tenant="$presentationTenant" :presentation="$workspacePresentation" class="eb-dashboard-header">
            <div>
                @if($showcaseWorkspace)
                    <div class="eb-photo-header__brandline">
                        <span class="eb-photo-header__context">{{ $workspacePresentation['collection'] }}</span>
                        <span class="eb-photo-header__brand"><img src="{{ asset('brand/everbranch-mark.svg') }}" alt="" width="15" height="16"> everbranch</span>
                    </div>
                @endif
                @if($productionHome)
                    <h1>{{ $presentationTenant->name }}</h1>
                    <p>Review the pour list, then open the queue to see what’s in production.</p>
                    <nav aria-label="Candle production" class="eb-production-links">
                        <a href="{{ route('retail.plan', ['tenant' => $presentationTenant->slug]) }}">Review pour lists</a>
                        <a href="{{ route('pouring.index', ['tenant' => $presentationTenant->slug]) }}">Pouring queue</a>
                    </nav>
                @else
                    <h1>{{ $showcaseWorkspace ? ($experience['tenant_name'] ?? 'Home') : 'Home' }}</h1>
                    @if(filled($workspace['label'] ?? null))
                        <p>{{ filled($workspacePresentation['summary'] ?? null) ? $workspacePresentation['summary'] : $workspace['label'] }}</p>
                    @endif
                @endif
            </div>
        </x-workspace-photo-header>

        @if($productionHome)
            <details class="eb-production-setup">
                <summary>Setup and additional tools</summary>
                @include('workspace-settings.home-entry')
                @if(filled($dashboard['field_app_href'] ?? null))
                    <a href="{{ $dashboard['field_app_href'] }}" class="inline-flex min-h-11 items-center font-semibold underline">Open Everbranch Field</a>
                @endif
            </details>
        @elseif(filled($dashboard['field_app_href'] ?? null))
            <nav class="grid gap-2" aria-label="Field work app">
                <a href="{{ $dashboard['field_app_href'] }}" class="flex min-h-20 items-center justify-between gap-4 rounded-2xl border border-emerald-200 bg-emerald-50 px-5 py-4 text-emerald-950 shadow-sm transition hover:border-emerald-400 hover:bg-emerald-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-700">
                    <span class="flex items-center gap-4">
                        <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-emerald-800 text-white" aria-hidden="true"><svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 5.5h16v13H4z"/><path d="M8 9h8M8 12h5M8 15h7"/><path d="m17 2 2 2-2 2"/></svg></span>
                        <span><strong class="block text-base font-semibold">Open Everbranch Field</strong><small class="mt-0.5 block text-sm text-emerald-800">Your jobs, messages, and time clock</small></span>
                    </span>
                    <span class="text-xl" aria-hidden="true">→</span>
                </a>
            </nav>
        @endif

        @if(is_array($dashboard['fleet_tracker'] ?? null))
            <nav class="grid gap-2" aria-label="Field operations shortcuts">
                <a href="{{ $dashboard['fleet_tracker']['href'] }}" class="flex min-h-20 items-center justify-between gap-4 rounded-2xl border border-emerald-200 bg-emerald-50 px-5 py-4 text-emerald-950 shadow-sm transition hover:border-emerald-400 hover:bg-emerald-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-700">
                    <span class="flex items-center gap-4">
                        <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-emerald-800 text-white" aria-hidden="true"><svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 6.5 9 4l6 2 6-2.5v14L15 20l-6-2-6 2.5v-14Z"/><path d="M9 4v14m6-12v14"/><circle cx="15" cy="11" r="2"/><path d="m15 13 1.5 2"/></svg></span>
                        <span><strong class="block text-base font-semibold">Fleet Tracker</strong><small class="mt-0.5 block text-sm text-emerald-800">Find company vehicle locations and routes</small></span>
                    </span>
                    <span class="text-xl" aria-hidden="true">→</span>
                </a>
                <a href="{{ $dashboard['fleet_tracker']['hours_href'] }}" class="flex min-h-20 items-center justify-between gap-4 rounded-2xl border border-zinc-200 bg-white px-5 py-4 text-zinc-950 shadow-sm transition hover:border-emerald-300 hover:bg-zinc-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-700">
                    <span class="flex items-center gap-4">
                        <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-zinc-900 text-white" aria-hidden="true"><svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3.5 2"/></svg></span>
                        <span><strong class="block text-base font-semibold">Time Clock &amp; Hours</strong><small class="mt-0.5 block text-sm text-zinc-600">Review team time and work hours</small></span>
                    </span>
                    <span class="text-xl" aria-hidden="true">→</span>
                </a>
            </nav>
        @endif

        @unless($fieldWorkspace || $selfServiceHome)
            @include('livewire.dashboard.partials.channel-pulse')
        @endunless

        @if($workflowHealth)
            <section class="eb-dashboard-notice" aria-labelledby="workflow-health-title">
                <div class="eb-dashboard-notice__copy">
                    <span class="eb-dashboard-notice__icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M13 2 4.5 13H11l-1 9 8.5-12H12l1-8Z"/></svg>
                    </span>
                    <div>
                        <h2 id="workflow-health-title">Workflow automations</h2>
                        <p>
                            {{ $workflowHealth['active'] }} active of {{ $workflowHealth['total'] }} workflow{{ $workflowHealth['total'] === 1 ? '' : 's' }}.
                            @if(($workflowHealth['needs_attention'] ?? 0) > 0)
                                {{ $workflowHealth['needs_attention'] }} run{{ $workflowHealth['needs_attention'] === 1 ? '' : 's' }} need attention.
                            @elseif($workflowHealth['total'] > 0)
                                Recent runs are healthy.
                            @else
                                Connect Asana and Google Calendar to build your first workflow.
                            @endif
                        </p>
                    </div>
                </div>
                <div class="eb-dashboard-notice__actions">
                    <a href="{{ $workflowHealth['history_href'] }}">Run history</a>
                    <a href="{{ $workflowHealth['href'] }}" class="eb-dashboard-notice__primary">Open automations</a>
                </div>
            </section>
        @endif

        @if($frontYardLaunch)
            <section class="fb-panel overflow-hidden">
                <div class="p-5 sm:p-6">
                    <div class="relative grid gap-6 xl:grid-cols-[1.05fr_0.95fr]">
                        <div>
                            <div class="inline-flex items-center text-sm font-semibold text-emerald-900">{{ $frontYardLaunch['brand']['name'] ?? 'Front Yard Foods' }}</div>
                            <h1 class="mt-4 text-3xl font-semibold tracking-tight text-zinc-950 sm:text-5xl">{{ $frontYardLaunch['headline'] ?? 'Welcome' }}</h1>
                            <p class="mt-4 max-w-3xl text-sm leading-7 text-zinc-700 sm:text-base">{{ $frontYardLaunch['subheadline'] ?? '' }}</p>
                            <p class="mt-3 max-w-3xl text-sm leading-6 text-zinc-600">{{ $frontYardLaunch['explain'] ?? '' }}</p>
                            <div class="mt-5 flex flex-wrap gap-3">
                                @if($frontYardLaunch['events_href'] ?? null)<a href="{{ $frontYardLaunch['events_href'] }}" class="rounded-full bg-emerald-800 px-4 py-2 text-sm font-semibold text-white shadow-sm">Open Events & Classes</a>@endif
                                @if($frontYardLaunch['inventory_href'] ?? null)<a href="{{ $frontYardLaunch['inventory_href'] }}" class="rounded-full border border-emerald-200 bg-white/80 px-4 py-2 text-sm font-semibold text-emerald-900 shadow-sm">Open Plant Inventory</a>@endif
                                @if($frontYardLaunch['agreement_href'] ?? null)<a href="{{ $frontYardLaunch['agreement_href'] }}" class="rounded-full border border-zinc-200 bg-white/80 px-4 py-2 text-sm font-semibold text-zinc-800 shadow-sm">View signed agreement</a>@endif
                            </div>
                        </div>
                        <div class="grid gap-3 sm:grid-cols-3 xl:grid-cols-1">
                            @foreach(($frontYardLaunch['statuses'] ?? []) as $status)
                                <div class="rounded-lg border border-zinc-200 bg-zinc-50 p-4">
                                    <p class="text-[11px] font-semibold uppercase tracking-[0.18em] text-zinc-500">{{ $status['label'] ?? 'Status' }}</p>
                                    <p class="mt-2 text-lg font-semibold capitalize text-zinc-950">{{ $status['value'] ?? 'pending' }}</p>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>

                <div class="grid gap-4 bg-white/70 p-5 sm:p-6 xl:grid-cols-3">
                    <div class="rounded-lg border border-zinc-200 bg-white p-5 shadow-sm">
                        <h2 class="text-lg font-semibold text-zinc-950">What Evergrove is doing</h2>
                        <ul class="mt-4 space-y-3 text-sm leading-6 text-zinc-700">
                            @foreach(($frontYardLaunch['evergrove_doing'] ?? []) as $item)
                                <li class="flex gap-3"><span class="mt-0.5 inline-flex size-5 shrink-0 items-center justify-center rounded-full bg-emerald-100 text-xs font-bold text-emerald-900">✓</span><span>{{ $item }}</span></li>
                            @endforeach
                        </ul>
                    </div>
                    <div class="rounded-lg border border-zinc-200 bg-white p-5 shadow-sm">
                        <h2 class="text-lg font-semibold text-zinc-950">What I need from you</h2>
                        <ul class="mt-4 space-y-3 text-sm leading-6 text-zinc-700">
                            @foreach(($frontYardLaunch['client_needs'] ?? []) as $item)
                                <li class="flex gap-3"><span class="mt-0.5 inline-flex size-5 shrink-0 items-center justify-center rounded-full bg-amber-100 text-xs font-bold text-amber-900">•</span><span>{{ $item }}</span></li>
                            @endforeach
                        </ul>
                    </div>
                    <div class="rounded-lg border border-emerald-100 bg-emerald-50 p-5 shadow-sm">
                        <h2 class="text-lg font-semibold text-emerald-950">How your data is used</h2>
                        <ul class="mt-4 space-y-3 text-sm leading-6 text-emerald-950">
                            @foreach(($frontYardLaunch['data_assurance'] ?? []) as $item)
                                <li class="flex gap-3"><span class="mt-0.5 inline-flex size-5 shrink-0 items-center justify-center rounded-full bg-white text-xs font-bold text-emerald-900">✓</span><span>{{ $item }}</span></li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            </section>
        @endif

        @if($classCalendar)
            @php
                $calendarMonth = \Illuminate\Support\Carbon::createFromFormat('!Y-m', $classCalendar['month']);
                $calendarStart = $calendarMonth->copy()->startOfMonth()->startOfWeek();
                $calendarEnd = $calendarMonth->copy()->endOfMonth()->endOfWeek();
                $classesByDate = collect($classCalendar['classes'])->groupBy(fn (array $class): string => \Illuminate\Support\Carbon::parse($class['starts_at'])->format('Y-m-d'));
            @endphp
            <section class="fb-panel overflow-hidden">
                <div class="flex items-center justify-between gap-4 border-b border-[var(--fb-border)] px-5 py-4 sm:px-6">
                    <div><div class="text-[11px] uppercase tracking-[0.22em] text-[var(--fb-muted)]">Class calendar</div><h2 class="mt-1 text-xl font-semibold text-[var(--fb-text)]">{{ $classCalendar['label'] }}</h2></div>
                    <a href="{{ $classCalendar['href'] }}" class="text-sm font-semibold text-[var(--fb-brand)]">Manage classes</a>
                </div>
                <div class="grid grid-cols-7 border-b border-[var(--fb-border)] bg-[var(--fb-surface-muted)] text-center text-[10px] font-semibold uppercase tracking-[0.14em] text-[var(--fb-muted)]">
                    @foreach(['Sun','Mon','Tue','Wed','Thu','Fri','Sat'] as $day)<div class="px-1 py-2">{{ $day }}</div>@endforeach
                </div>
                <div class="grid grid-cols-7">
                    @for($day = $calendarStart->copy(); $day->lte($calendarEnd); $day->addDay())
                        @php
                            $dayClasses = $classesByDate->get($day->format('Y-m-d'), collect());
                        @endphp
                        <div class="min-h-24 border-b border-r border-[var(--fb-border)] p-1.5 {{ $day->month !== $calendarMonth->month ? 'bg-zinc-50/70 text-zinc-400' : 'bg-white' }}">
                            <div class="text-xs font-semibold">{{ $day->day }}</div>
                            <div class="mt-1 space-y-1">
                                @foreach($dayClasses as $class)
                                    <a href="{{ $class['href'] }}" class="block rounded-lg bg-emerald-50 px-1.5 py-1 text-[10px] font-semibold leading-tight text-emerald-900 hover:bg-emerald-100">
                                        {{ \Illuminate\Support\Carbon::parse($class['starts_at'])->format('g:i A') }} · {{ $class['title'] }}
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @endfor
                </div>
            </section>
        @endif

        <section class="eb-dashboard-summary" style="--eb-metric-columns: {{ max(1, min(4, count($summaryCards))) }}">
            <div class="eb-dashboard-panel__header">
                <div>
                    <h2>{{ $hero['label'] ?? 'Workspace readiness' }}</h2>
                    <p>{{ $hero['supporting'] ?? '' }}</p>
                </div>
                <a href="{{ $hero['href'] ?? route('dashboard') }}" class="eb-dashboard-kpi-value" @if($selfServiceHome) aria-label="{{ $hero['label'] }}" @endif>{{ $hero['value'] ?? 'Ready' }}</a>
            </div>

            @if($summaryCards !== [])
                <div class="eb-dashboard-metrics">
                    @foreach($summaryCards as $card)
                        <a href="{{ $card['href'] ?? route('dashboard') }}">
                            <span>{{ $showcaseWorkspace && ($card['label'] ?? '') === 'Total gross revenue' && ($card['detail'] ?? '') === 'Active job value' ? 'Active job value' : ($card['label'] ?? 'Metric') }}</span>
                            <strong>{{ $card['value'] ?? '0' }}</strong>
                            <small>{{ $card['detail'] ?? '' }}</small>
                        </a>
                    @endforeach
                </div>
            @endif
        </section>

        @if($upcomingJobs !== [] || $ownerReporting)
            <div class="eb-dashboard-columns">
                <section class="eb-dashboard-panel">
                    <div class="eb-dashboard-panel__header">
                        <div><h2>Next jobs</h2><p>Upcoming incomplete work, address, and assignment.</p></div>
                        <a href="{{ route('field-service.calendar') }}" class="eb-dashboard-text-link">Open calendar</a>
                    </div>
                    <div class="eb-dashboard-rows">
                        @forelse($upcomingJobs as $job)
                            <a href="{{ $job['href'] ?? route('field-service.jobs.show', ['job' => $job['id']]) }}">
                                <div><strong>{{ $job['title'] }}</strong><small>{{ $job['address'] ?: 'Address not set' }} · {{ $job['assigned_to'] ?: 'Unassigned' }}</small></div>
                                <time>{{ filled($job['scheduled_for'] ?? null) ? \Illuminate\Support\Carbon::parse($job['scheduled_for'])->format('M j, g:i A') : 'Unscheduled' }}</time>
                            </a>
                        @empty
                            <div class="eb-dashboard-empty">No upcoming jobs are scheduled.</div>
                        @endforelse
                    </div>
                </section>
                @if($ownerReporting)
                    <a href="{{ route('quickbooks.reports.index', ['tenant' => $dashboard['tenant_slug'], 'range' => $dateRange['key'] ?? '1m']) }}" class="eb-dashboard-panel eb-dashboard-link-panel">
                        <div><h2>Owner reporting</h2><p>Labor, supplies, receivables, comparisons, and sync health.</p></div>
                        <span>Open reporting <span aria-hidden="true">→</span></span>
                    </a>
                @endif
            </div>
        @endif

        @if(! $selfServiceHome || $nextActions !== [])
        <div @class(['eb-dashboard-columns' => ! $selfServiceHome])>
            <section class="eb-dashboard-panel">
                <div class="eb-dashboard-panel__header">
                    <div>
                        <h2>Recommended next actions</h2>
                        <p>Based on your workspace and recent activity.</p>
                    </div>
                    @if($selfServiceHome && auth()->user()?->canAccessMarketing())
                        <a href="{{ route('marketing.modules', ['tenant' => $dashboard['tenant_slug']]) }}" class="eb-dashboard-text-link">Browse branches</a>
                    @endif
                </div>

                <div class="eb-dashboard-rows">
                    @foreach($nextActions as $action)
                        <a href="{{ $action['href'] ?? route('dashboard') }}">
                            <div><strong>{{ $action['label'] ?? 'Action' }}</strong><small>{{ $action['description'] ?? '' }}</small></div>
                            <span aria-hidden="true">›</span>
                        </a>
                    @endforeach
                </div>
            </section>

            @unless($selfServiceHome)
            <section class="eb-dashboard-panel">
                <div class="eb-dashboard-panel__header">
                    <div>
                        <h2>Your branches</h2>
                        <p>Enabled tools and available additions.</p>
                    </div>
                    @if(auth()->user()?->canAccessMarketing())
                        <a href="{{ route('marketing.modules') }}" class="eb-dashboard-text-link">Browse branches</a>
                    @endif
                </div>

                <div class="eb-dashboard-rows">
                    @forelse($pinnedModules as $module)
                        <a href="{{ $module['href'] ?? '#' }}">
                            <div><strong>{{ $module['display_name'] ?? 'Module' }}</strong><small>{{ $module['description'] ?? '' }}</small></div>
                            <span class="eb-dashboard-status">{{ $module['state_label'] ?? 'Module' }}</span>
                        </a>
                    @empty
                        <div class="eb-dashboard-empty">
                            Branch recommendations will appear here as workspace access and catalog availability evolve.
                        </div>
                    @endforelse
                </div>
            </section>
            @endunless
        </div>
        @endif
        @if(($fieldWorkspace || $selfServiceHome) && $channelPulse)
            <details class="eb-dashboard-sales-details">
                <summary>Sales channels and storefront activity</summary>
                @include('livewire.dashboard.partials.channel-pulse')
            </details>
        @endif
    </div>
</div>
