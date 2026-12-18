@php
    $emailReadinessStatus = $emailReadiness['status'] ?? 'not_configured';
    $emailCanSend = (bool) ($emailReadiness['can_send'] ?? false);
    $emailDryRun = (bool) ($emailReadiness['dry_run'] ?? false);
    $readinessLabel = match ($emailReadinessStatus) {
        'ready' => $emailDryRun ? 'Email ready (dry run mode)' : 'Email ready for live send',
        'unsupported' => 'Provider unsupported for runtime sends',
        'incomplete' => 'Email setup incomplete',
        'error' => 'Email readiness error',
        default => 'Email not configured',
    };
    $readinessTone = match ($emailReadinessStatus) {
        'ready' => $emailDryRun ? 'warning' : 'success',
        'unsupported' => 'critical',
        'incomplete' => 'critical',
        'error' => 'critical',
        default => 'warning',
    };
    $readinessSubtitle = match ($emailReadinessStatus) {
        'ready' => (bool) ($emailReadiness['using_fallback_config'] ?? false)
            ? 'Ready using fallback global configuration because tenant-specific settings are not present.'
            : ($emailDryRun
                ? 'Provider is configured, but global dry-run mode is enabled.'
                : 'Provider is configured for tenant-scoped runtime sending.'),
        'unsupported' => (string) (data_get($emailReadiness, 'notes.0') ?? 'Selected provider does not support app-driven runtime sends yet.'),
        'incomplete' => 'Provider settings are incomplete for this tenant.',
        'error' => (string) (data_get($emailReadiness, 'missing_requirements.0') ?? 'Provider validation returned an error.'),
        default => 'Email is disabled or not configured for this tenant.',
    };
    $missingReasons = $emailReadiness['missing_requirements'] ?? $emailReadiness['missing_reasons'] ?? [];
@endphp

@if($campaign->channel === 'email')
    <article class="rounded-2xl border border-zinc-200 bg-zinc-50 p-4">
        <div class="flex items-center justify-between gap-2">
            <div>
                <div class="text-xs uppercase tracking-[0.3em] text-zinc-500">Email readiness</div>
                <div class="mt-1 text-base font-semibold text-zinc-950">{{ $readinessLabel }}</div>
                <div class="mt-1 text-xs text-zinc-600">{{ $readinessSubtitle }}</div>
            </div>
            <span class="inline-flex items-center rounded-full border border-zinc-300 px-3 py-1 text-xs font-semibold text-zinc-900">
                {{ strtoupper($readinessTone) }}
            </span>
        </div>
        @if($missingReasons)
            <div class="mt-3 space-y-1">
                @foreach($missingReasons as $reason)
                    <div class="text-xs text-zinc-500">- {{ $reason }}</div>
                @endforeach
            </div>
        @endif
    </article>
@endif
@if($campaign->channel === 'email')
    @php
        $diag = $diagnostics ?? [];
        $tracking = (array) ($diag['recipient_tracking'] ?? []);
        $webhookHealth = (array) ($diag['webhook_health'] ?? []);
        $providerContext = (array) ($diag['provider_context'] ?? []);
        $providerResolutionRows = collect((array) ($providerContext['by_resolution_source'] ?? []));
        $providerReadinessRows = collect((array) ($providerContext['by_readiness_status'] ?? []));
        $providerRuntimeRows = collect((array) ($providerContext['by_runtime_path'] ?? []));
        $rows = collect((array) ($diag['deliveries'] ?? []))->take(14);
        $status = $diag['overall_status'] ?? 'ready';
        $statusLabel = match ($status) {
            'ready' => 'Ready',
            'needs_config' => 'Needs config',
            'awaiting_webhook' => 'Send attempted, awaiting webhook',
            'webhook_received' => 'Webhook received',
            'error' => 'Error / needs review',
            default => 'Unknown',
        };
        $statusClass = match ($status) {
            'ready' => 'border-sky-300/40 bg-sky-100 text-sky-900',
            'needs_config' => 'border-slate-300/40 bg-slate-500/20 text-slate-100',
            'awaiting_webhook' => 'border-amber-300/40 bg-amber-100 text-amber-900',
            'webhook_received' => 'border-emerald-300/40 bg-emerald-100 text-emerald-900',
            'error' => 'border-rose-300/40 bg-rose-100 text-rose-900',
            default => 'border-zinc-300 bg-zinc-50 text-zinc-700',
        };
        $healthIndicator = $webhookHealth['indicator'] ?? 'healthy';
        $healthLabel = match ($healthIndicator) {
            'healthy' => 'Healthy',
            'delayed' => 'Delayed',
            'missing_events' => 'Missing events',
            'failures_detected' => 'Failures detected',
            default => 'Unknown',
        };
        $healthClass = match ($healthIndicator) {
            'healthy' => 'border-zinc-300 bg-emerald-100 text-emerald-900',
            'delayed' => 'border-amber-300/35 bg-amber-100 text-amber-900',
            'missing_events' => 'border-sky-300/35 bg-sky-100 text-sky-900',
            'failures_detected' => 'border-rose-300/35 bg-rose-100 text-rose-900',
            default => 'border-zinc-300 bg-zinc-50 text-zinc-700',
        };
        $smokeConfigured = (bool) ($diag['smoke_test_configured'] ?? false);
        $smokeRecipient = (string) ($diag['smoke_test_recipient'] ?? '');
        $summaryCards = [
            ['label' => 'Smoke test configured', 'value' => $smokeConfigured ? 'Yes' : 'Missing'],
            ['label' => 'Last smoke test', 'value' => optional($diag['last_smoke_test_attempt_at'] ?? null)->format('Y-m-d H:i') ?? 'Never'],
            ['label' => 'Last webhook', 'value' => optional($diag['last_webhook_at'] ?? null)->format('Y-m-d H:i') ?? 'None'],
            ['label' => 'Last live send', 'value' => optional($diag['last_live_send_at'] ?? null)->format('Y-m-d H:i') ?? 'Never'],
            ['label' => 'Smoke recipient', 'value' => $smokeConfigured ? $smokeRecipient : 'Configure env'],
            ['label' => 'Fallback-path sends', 'value' => (string) (int) $providerResolutionRows->where('key', 'fallback')->sum('attempted')],
        ];
    @endphp

    <section class="mt-5 fb-panel p-5 sm:p-6 space-y-5">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h3 class="text-sm font-semibold tracking-wide text-zinc-950">Delivery Diagnostics</h3>
                <p class="text-xs text-zinc-500">Readiness, smoke verification, provider acceptance, webhook health, and recipient outcomes in one view.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <span class="rounded-full border px-3 py-1 text-xs font-semibold {{ $statusClass }}">{{ $statusLabel }}</span>
                <span class="rounded-full border px-3 py-1 text-xs font-semibold {{ $healthClass }}">{{ $healthLabel }}</span>
            </div>
        </div>

        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
            @foreach($summaryCards as $card)
                <article class="rounded-2xl border border-zinc-200 bg-zinc-50 p-3 text-sm text-zinc-600">
                    <div class="text-[0.65rem] uppercase tracking-[0.3em] text-zinc-500">{{ $card['label'] }}</div>
                    <div class="mt-1 text-base font-semibold text-zinc-950">{{ $card['value'] }}</div>
                </article>
            @endforeach
        </div>

        <div class="rounded-2xl border border-zinc-200 bg-zinc-50 px-4 py-3 text-sm text-zinc-700">
            <div class="font-semibold text-zinc-950">Operator hint</div>
            <div class="mt-1 text-xs text-zinc-600">{{ $diag['overall_hint'] ?? 'No diagnostics hint available yet.' }}</div>
        </div>

        <div class="grid gap-3 lg:grid-cols-2">
            <article class="rounded-2xl border border-zinc-200 bg-zinc-50 p-4">
                <div class="flex items-center justify-between">
                    <div class="text-xs uppercase tracking-[0.2em] text-zinc-500">Recipient-level Tracking</div>
                    <div class="text-xs text-zinc-500">{{ (int) ($tracking['total_deliveries'] ?? 0) }} deliveries</div>
                </div>
                <div class="mt-3 grid grid-cols-2 gap-2 text-xs text-zinc-700">
                    <div class="rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2">Delivered: <span class="font-semibold text-zinc-950">{{ (int) ($tracking['delivered_count'] ?? 0) }}</span></div>
                    <div class="rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2">Opened: <span class="font-semibold text-zinc-950">{{ (int) ($tracking['open_count'] ?? 0) }}</span></div>
                    <div class="rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2">Clicked: <span class="font-semibold text-zinc-950">{{ (int) ($tracking['click_count'] ?? 0) }}</span></div>
                    <div class="rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2">Failures: <span class="font-semibold text-zinc-950">{{ (int) ($tracking['failure_count'] ?? 0) }}</span></div>
                    <div class="rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2">Bounce/Drop/Deferred: <span class="font-semibold text-zinc-950">{{ (int) ($tracking['bounce_drop_deferred_count'] ?? 0) }}</span></div>
                    <div class="rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2">Unsub/Spam: <span class="font-semibold text-zinc-950">{{ (int) (($tracking['unsubscribe_count'] ?? 0) + ($tracking['spam_report_count'] ?? 0)) }}</span></div>
                </div>
            </article>

            <article class="rounded-2xl border border-zinc-200 bg-zinc-50 p-4">
                <div class="text-xs uppercase tracking-[0.2em] text-zinc-500">Webhook Health</div>
                <div class="mt-3 grid grid-cols-2 gap-2 text-xs text-zinc-700">
                    <div class="rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2">Last webhook: <span class="font-semibold text-zinc-950">{{ optional($webhookHealth['last_webhook_at'] ?? null)->format('Y-m-d H:i') ?? 'None' }}</span></div>
                    <div class="rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2">Recent webhook events: <span class="font-semibold text-zinc-950">{{ (int) ($webhookHealth['recent_webhook_count'] ?? 0) }}</span></div>
                    <div class="rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2">With ID but no events: <span class="font-semibold text-zinc-950">{{ (int) ($webhookHealth['deliveries_with_message_id_no_events'] ?? 0) }}</span></div>
                    <div class="rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2">Awaiting too long: <span class="font-semibold text-zinc-950">{{ (int) ($webhookHealth['deliveries_awaiting_webhook_overdue'] ?? 0) }}</span></div>
                    <div class="rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2 col-span-2">Failure events: <span class="font-semibold text-zinc-950">{{ (int) ($webhookHealth['failure_event_count'] ?? 0) }}</span></div>
                </div>
                <p class="mt-3 text-xs text-zinc-500">{{ $webhookHealth['hint'] ?? 'No webhook diagnostics available yet.' }}</p>
            </article>
        </div>

        <div class="grid gap-3 lg:grid-cols-3">
            <article class="rounded-2xl border border-zinc-200 bg-zinc-50 p-4">
                <div class="text-xs uppercase tracking-[0.2em] text-zinc-500">Resolution Source</div>
                <div class="mt-3 space-y-2 text-xs text-zinc-700">
                    @forelse($providerResolutionRows as $row)
                        <div class="rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2">
                            <div class="font-semibold text-zinc-950">{{ $row['label'] ?? 'Legacy / unavailable' }}</div>
                            <div class="mt-1 text-zinc-600">
                                Attempted {{ (int) ($row['attempted'] ?? 0) }}
                                · Sent {{ (int) ($row['sent'] ?? 0) }}
                                · Failed {{ (int) ($row['failed'] ?? 0) }}
                            </div>
                        </div>
                    @empty
                        <div class="rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2 text-zinc-500">No provider-resolution context rows yet.</div>
                    @endforelse
                </div>
            </article>

            <article class="rounded-2xl border border-zinc-200 bg-zinc-50 p-4">
                <div class="text-xs uppercase tracking-[0.2em] text-zinc-500">Readiness at Attempt Time</div>
                <div class="mt-3 space-y-2 text-xs text-zinc-700">
                    @forelse($providerReadinessRows as $row)
                        <div class="rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2">
                            <div class="font-semibold text-zinc-950">{{ $row['label'] ?? 'Legacy / unavailable' }}</div>
                            <div class="mt-1 text-zinc-600">
                                Attempted {{ (int) ($row['attempted'] ?? 0) }}
                                · Unsupported {{ (int) ($row['unsupported'] ?? 0) }}
                            </div>
                        </div>
                    @empty
                        <div class="rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2 text-zinc-500">No readiness-context rows yet.</div>
                    @endforelse
                </div>
            </article>

            <article class="rounded-2xl border border-zinc-200 bg-zinc-50 p-4">
                <div class="text-xs uppercase tracking-[0.2em] text-zinc-500">Runtime Path</div>
                <div class="mt-3 space-y-2 text-xs text-zinc-700">
                    @forelse($providerRuntimeRows as $row)
                        <div class="rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2">
                            <div class="font-semibold text-zinc-950">{{ $row['label'] ?? 'Legacy / unavailable' }}</div>
                            <div class="mt-1 text-zinc-600">Attempted {{ (int) ($row['attempted'] ?? 0) }}</div>
                        </div>
                    @empty
                        <div class="rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2 text-zinc-500">No runtime-path rows yet.</div>
                    @endforelse
                </div>
            </article>
        </div>

        <div class="flex flex-wrap gap-2">
            <form method="POST" action="{{ route('marketing.campaigns.send-smoke-test-email', $campaign) }}">
                @csrf
                <button
                    type="submit"
                    class="inline-flex rounded-full border border-amber-300/50 bg-amber-100 px-4 py-2 text-sm font-semibold text-amber-900 disabled:cursor-not-allowed disabled:border-zinc-300 disabled:bg-zinc-100 disabled:text-zinc-500"
                    {{ $smokeConfigured ? '' : 'disabled' }}
                >
                    {{ $smokeConfigured ? 'Send Smoke Test to ' . $smokeRecipient : 'Smoke Test Unavailable' }}
                </button>
            </form>
            @if(! $smokeConfigured)
                <span class="text-xs text-zinc-500">Set <code class="font-mono text-[0.7rem]">MARKETING_EMAIL_SMOKE_TEST_RECIPIENT</code> to enable staging-safe smoke tests.</span>
            @else
                <span class="text-xs text-zinc-500">Smoke tests only target the configured recipient and never send to the full campaign audience.</span>
            @endif
        </div>

        <div class="space-y-2">
            @if($rows->isEmpty())
                <p class="text-sm text-zinc-500">No deliveries yet. Run a smoke test or approved send to populate diagnostics.</p>
            @else
                <div class="overflow-hidden rounded-2xl border border-zinc-300 bg-zinc-50">
                    <table class="min-w-full text-left text-xs text-zinc-600">
                        <thead>
                            <tr class="border-b border-zinc-200 bg-zinc-100 text-[0.65rem] uppercase tracking-[0.2em] text-zinc-500">
                                <th class="px-3 py-2">Recipient</th>
                                <th class="px-3 py-2">Mode</th>
                                <th class="px-3 py-2">Status</th>
                                <th class="px-3 py-2">Sent At</th>
                                <th class="px-3 py-2">Provider Context</th>
                                <th class="px-3 py-2">Provider ID</th>
                                <th class="px-3 py-2">Webhook</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($rows as $row)
                                @php
                                    $statusTone = match ($row['status_tone'] ?? 'neutral') {
                                        'success' => 'border-zinc-300 bg-emerald-100 text-emerald-900',
                                        'warning' => 'border-amber-300/35 bg-amber-100 text-amber-900',
                                        'danger' => 'border-rose-300/35 bg-rose-100 text-rose-900',
                                        default => 'text-zinc-500',
                                    };
                                @endphp
                                <tr class="border-b border-zinc-200 text-[0.78rem]">
                                    <td class="px-3 py-2">
                                        <div class="font-semibold text-zinc-950">{{ $row['recipient_email'] }}</div>
                                        <div class="text-[0.65rem] text-zinc-500">{{ $row['recipient_phone'] ?: 'No phone on profile' }}</div>
                                    </td>
                                    <td class="px-3 py-2">
                                        <span class="inline-flex items-center gap-1 rounded-full border border-zinc-300 bg-zinc-50 px-2 py-0.5 text-[0.65rem] uppercase tracking-[0.2em] text-zinc-700">
                                            {{ $row['mode_label'] }}
                                        </span>
                                    </td>
                                    <td class="px-3 py-2">
                                        <span class="inline-flex items-center rounded-full border px-2 py-0.5 text-[0.7rem] font-semibold {{ $statusTone }}">{{ $row['status_label'] }}</span>
                                    </td>
                                    <td class="px-3 py-2 text-[0.7rem] text-zinc-500">
                                        {{ optional($row['sent_at'] ?? null)->format('Y-m-d H:i') ?? 'Pending' }}
                                    </td>
                                    <td class="px-3 py-2 text-[0.7rem] text-zinc-500">
                                        <div class="font-semibold text-zinc-800">{{ strtoupper((string) ($row['provider'] ?? 'unknown')) }}</div>
                                        <div class="text-[0.65rem] text-zinc-500">
                                            {{ $row['provider_resolution_source_label'] ?? 'Legacy / unavailable' }}
                                            · {{ $row['provider_readiness_status_label'] ?? 'Legacy / unavailable' }}
                                        </div>
                                        @if(($row['provider_using_fallback_config'] ?? false) === true)
                                            <div class="text-[0.65rem] text-amber-800">Using fallback config</div>
                                        @endif
                                    </td>
                                    <td class="px-3 py-2 text-[0.7rem] text-zinc-500">
                                        @if($row['provider_message_id'])
                                            <span title="{{ $row['provider_message_id'] }}">{{ $row['provider_message_id_short'] }}</span>
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td class="px-3 py-2 text-[0.7rem] text-zinc-500">
                                        @if($row['last_webhook_event'])
                                            <span class="font-semibold text-zinc-800">{{ \Illuminate\Support\Str::headline((string) $row['last_webhook_event']) }}</span>
                                            <div class="text-[0.65rem] text-zinc-500">{{ optional($row['last_webhook_at'] ?? null)->format('Y-m-d H:i') ?? '—' }}</div>
                                        @else
                                            none
                                        @endif
                                    </td>
                                </tr>
                                <tr>
                                    <td colspan="7" class="bg-zinc-50 px-3 py-2 text-[0.65rem] text-zinc-500">
                                        <details>
                                            <summary class="cursor-pointer text-zinc-600">Details</summary>
                                            <div class="mt-1 space-y-1">
                                                <div>Delivery ID: {{ $row['id'] }}</div>
                                                <div>Mode: {{ $row['mode_label'] }}</div>
                                                <div>Provider path: {{ $row['provider_runtime_path_label'] ?? 'Legacy / unavailable' }}</div>
                                                <div>Provider accepted: {{ $row['provider_accepted'] ? 'Yes' : 'No' }}</div>
                                                <div>Provider message ID: {{ $row['provider_message_id'] ?: ($row['sendgrid_message_id'] ?: 'none') }}</div>
                                                <div>Webhook events stored: {{ (int) ($row['webhook_event_count'] ?? 0) }}</div>
                                                <div>Last webhook event: {{ $row['last_webhook_event'] ? \Illuminate\Support\Str::headline((string) $row['last_webhook_event']) : 'none' }}</div>
                                                <div>Engagement: delivered {{ $row['delivered'] ? 'yes' : 'no' }}, opened {{ $row['opened'] ? 'yes' : 'no' }}, clicked {{ $row['clicked'] ? 'yes' : 'no' }}</div>
                                                @if($row['hint'])
                                                    <div class="text-amber-800">{{ $row['hint'] }}</div>
                                                @endif
                                            </div>
                                        </details>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </section>
@endif
