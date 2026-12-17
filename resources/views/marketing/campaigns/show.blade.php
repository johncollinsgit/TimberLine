<x-layouts::app :title="$campaign->name">
    @php
        $email = $campaign->channel === 'email';
        $channel = $email ? 'Email' : 'Text (SMS)';
        $total = array_sum($recipientSummary);
        $pending = count($pendingBatch['ids']);
        $approved = count($approvedBatch['ids']);
        $control = $campaign->variants->whereIn('status', ['active', 'draft'])
            ->sortBy([['is_control', 'desc'], ['weight', 'desc'], ['id', 'asc']])->first();
        $message = $control?->message_text ?: $campaign->message_body;
        $hasDesign = $email && filled($campaign->message_html);
        $isDryRun = $email ? ($emailReadiness['dry_run'] ?? false) : config('marketing.sms.dry_run', false);
        $canSend = !$email || ($emailReadiness['can_send'] ?? false);
        $completed = ($recipientSummary['sent'] ?? 0) + ($recipientSummary['delivered'] ?? 0) + ($recipientSummary['converted'] ?? 0);
        $failed = ($recipientSummary['failed'] ?? 0) + ($recipientSummary['undelivered'] ?? 0);
        $editUrl = route('marketing.campaigns.edit', $campaign);
    @endphp
    <div class="cm" x-data id="campaign-top">
        @include('marketing.campaigns.navigation')
        <header class="cm-between">
            <div>
                <div class="cm-line"><span class="cm-status">{{ Str::headline($campaign->status) }}</span> {{ $channel }}</div>
                <h1 class="mt-2">{{ $campaign->name }}</h1>
                @if($campaign->description)<p class="cm-muted">{{ $campaign->description }}</p>@endif
            </div>
            <a class="cm-btn" href="{{ $editUrl }}">Edit settings</a>
        </header>
        <div class="cm-split">
            <section class="cm-panel cm-message">
                <header class="cm-pad">
                    <div class="cm-between">
                        <h2>Message preview</h2>
                        @if($campaign->variants->count() > 1)<a class="cm-link" href="#versions" @click="$refs.versions.open = true">{{ $campaign->variants->count() }} versions</a>@endif
                    </div>
                    @if($email)
                        <h3>{{ $campaign->message_subject ?: $campaign->name }}</h3>
                        @if($from = data_get($campaign->target_snapshot, 'from_email'))<p class="cm-muted">From {{ $from }}</p>@endif
                    @endif
                </header>
                @if($hasDesign)
                    <iframe sandbox="" referrerpolicy="no-referrer" title="Email preview" class="cm-preview"
                        srcdoc="&lt;!doctype html&gt;&lt;meta http-equiv=&quot;Content-Security-Policy&quot; content=&quot;default-src 'none'; img-src https: data:; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'&quot;&gt;{{ $campaign->message_html }}"></iframe>
                    @if($message)
                        <details class="cm-detail"><summary>Plain text version</summary><div class="cm-text">{{ $message }}</div></details>
                    @endif
                @elseif($message)
                    <div class="cm-text {{ $email ? '' : 'cm-bubble' }}">{{ $message }}</div>
                @else
                    <form method="POST" action="{{ route('marketing.campaigns.variants.store', $campaign) }}" class="cm-pad cm-stack">
                        @csrf
                        <input type="hidden" name="name" value="Main message">
                        <input type="hidden" name="is_control" value="1">
                        <input type="hidden" name="status" value="active">
                        <label for="message">Write your {{ $email ? 'email' : 'text message' }}</label>
                        <textarea name="message_text" id="message" rows="6" maxlength="5000" required>{{ old('message_text') }}</textarea>
                        <div><button class="cm-btn primary">Save message</button></div>
                    </form>
                @endif
                @if($control)
                    <div class="cm-pad cm-between">
                        <span class="cm-muted">{{ $control->name }}{{ $campaign->variants->count() > 1 ? ' · Assignments vary by recipient' : '' }}</span>
                        <a class="cm-link" href="#versions" @click="$refs.versions.open = true">{{ $hasDesign ? 'Edit text version' : 'Edit message' }}</a>
                    </div>
                @endif
            </section>
            <aside class="cm-panel cm-stack cm-pad">
                <div class="cm-between">
                    <h2>Audience</h2>
                    @if($total)<a class="cm-link" href="#audience" @click="$refs.people.open = true">View recipients</a>@endif
                </div>
                <div><strong class="cm-count">{{ number_format($total) }}</strong> {{ Str::plural('recipient', $total) }}</div>
                <div>@include('marketing.campaigns.groups')</div>
                <dl class="cm-stats">
                    @foreach(['queued_for_approval' => 'Needs approval', 'approved' => 'Approved', 'scheduled' => 'Scheduled', 'sending' => 'Sending', 'sent' => 'Sent', 'delivered' => 'Delivered', 'converted' => 'Converted', 'failed' => 'Failed', 'undelivered' => 'Undelivered', 'skipped' => 'Skipped', 'rejected' => 'Rejected'] as $key => $label)
                        @if($recipientSummary[$key] ?? 0)
                            <div class="cm-between"><dt>{{ $label }}</dt><dd><a class="cm-link" href="{{ route('marketing.campaigns.show', [$campaign, 'recipient_status' => $key]) }}#audience">{{ number_format($recipientSummary[$key]) }}</a></dd></div>
                        @endif
                    @endforeach
                </dl>
                @if($campaign->scheduled_for)<p>Scheduled for {{ $campaign->scheduled_for->format('M j, Y g:i A T') }}</p>@endif
                @if(!$message && !$hasDesign && !$total)
                    <p class="cm-muted">Save your message before preparing recipients.</p>
                @elseif(!$total)
                    @if($campaign->groups->isEmpty() && !$campaign->segment)
                        <a class="cm-btn primary" href="{{ $editUrl }}">Choose audience</a>
                    @else
                        <form method="POST" action="{{ route('marketing.campaigns.prepare-recipients', $campaign) }}">
                            @csrf
                            <button class="cm-btn primary w-full">Prepare recipients</button>
                        </form>
                        <p class="cm-muted">Check who can receive this message. You’ll approve recipients before sending.</p>
                    @endif
                @elseif($pending || $approved)
                    @include('marketing.campaigns.review')
                @elseif($completed || $failed)
                    <a class="cm-btn primary" href="#results" @click="$refs.results.open = true">View results</a>
                @endif
            </aside>
        </div>
        <div class="cm-panel">
            @if($total)
                <details class="cm-detail" id="audience" x-ref="people" @if(request()->hasAny(['recipient','recipient_status','recipients_page','audience'])) open @endif>
                    <summary>Recipients · {{ number_format($approvalQueue->total()) }}</summary>
                    @include('marketing.campaigns.recipients')
                </details>
            @endif
            <details class="cm-detail" id="results" x-ref="results">
                <summary>Results and delivery history</summary>
                <div class="cm-pad space-y-4">
                    <div class="cm-line">
                        <b>{{ number_format($completed) }} sent</b> · {{ number_format($recipientSummary['delivered'] ?? 0) }} delivered · {{ number_format($failed) }} failed
                        · {{ number_format($conversionSummary['count'] ?? 0) }} conversions · ${{ number_format($conversionSummary['revenue'] ?? 0, 2) }} revenue
                    </div>
                    @if(!$email && isset($purchaseResults)) @include('marketing.campaigns.purchase-results', ['results' => $purchaseResults]) @endif
                    <div>Campaign Rewards · {{ $rewardIssuanceSummary['issued_count'] ?? 0 }} · Source: {{ $rewardIssuanceSummary['source_id'] ?? '—' }}</div>
                    @include('marketing.campaigns.delivery-log')
                </div>
            </details>
            @if($email)
                <details class="cm-detail" id="diagnostics" x-ref="diagnostics">
                    <summary>Email setup and delivery diagnostics</summary>
                    <div class="cm-pad">@include('marketing.campaigns.diagnostics')</div>
                </details>
            @endif
            <details class="cm-detail" id="versions" x-ref="versions">
                <summary>Message versions and recommendations</summary>
                <div class="cm-pad space-y-4">@include('marketing.campaigns.versions')</div>
            </details>
            @if($total || !$email)
                <details class="cm-detail">
                    <summary>More actions</summary>
                    <div class="cm-pad cm-stack">
                        @if($total)
                            <form method="POST" action="{{ route('marketing.campaigns.prepare-recipients', $campaign) }}" class="cm-stack">
                                @csrf
                                <label><input type="checkbox" required> Recheck the current groups and segment. This may change existing approvals.</label>
                                <div><button class="cm-btn">Prepare recipients again</button></div>
                            </form>
                        @endif
                @if($campaign->channel === 'sms')
                    <form method="POST" action="{{ route('marketing.campaigns.issue-subscriber-reward', $campaign) }}" class="inline-flex items-center gap-2">
                        @csrf
                        <input type="hidden" name="amount" value="5" />
                        <button type="submit" class="inline-flex rounded-full border border-emerald-300/50 bg-emerald-100 px-4 py-2 text-sm font-semibold text-emerald-900">
                            Grant $5 Candle Cash
                        </button>
                        <label class="inline-flex items-center gap-1 text-xs text-zinc-600">
                            <input type="checkbox" name="dry_run" value="1" class="rounded border-zinc-300 bg-zinc-50" /> Dry run
                        </label>
                    </form>
                @endif
                    </div>
                </details>
            @endif
        </div>
    </div>
</x-layouts::app>
