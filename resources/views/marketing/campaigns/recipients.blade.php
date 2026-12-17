<section aria-label="Recipient list" x-data="{ selected: [] }">
    <div class="cm-between cm-pad">
        <span class="cm-muted">Showing {{ $approvalQueue->firstItem() ?? 0 }}–{{ $approvalQueue->lastItem() ?? 0 }} of {{ number_format($approvalQueue->total()) }}</span>
        <a href="#campaign-top" class="cm-link">Back to message ↑</a>
    </div>
    <form class="cm-filter" action="{{ route('marketing.campaigns.show', $campaign) }}#audience">
        <input type="search" name="recipient" aria-label="Find a recipient" placeholder="Find by name, email or phone" value="{{ request()->string('recipient') }}">
        <select name="recipient_status" aria-label="Recipient status">
            <option value="">All statuses</option>
            @foreach($recipientSummary as $status => $count)
                <option value="{{ $status }}" @selected(request('recipient_status') === $status)>{{ $status === 'queued_for_approval' ? 'Needs approval' : Str::headline($status) }} ({{ number_format($count) }})</option>
            @endforeach
        </select>
        <button class="cm-btn">Search</button>
        @if(request()->anyFilled(['recipient','recipient_status']))
            <a class="cm-link" href="{{ route('marketing.campaigns.show', $campaign) }}#audience">Reset</a>
        @endif
    </form>
    @if($approved && $canSend)
        <div class="cm-pad" x-show="selected.length" x-cloak>
            <button type="button" class="cm-btn" @click="$refs.selection.showModal()">Review selected (<span x-text="selected.length"></span>)</button>
            <dialog @close="$el.querySelector('[required]').checked = false" x-ref="selection" aria-labelledby="selection-title">
                <form id="send-selection" class="cm-stack cm-pad" method="POST" action="{{ route('marketing.campaigns.send-selected-'.$campaign->channel, $campaign) }}" x-data="{ simulate: @js((bool) $isDryRun) }">
                    @csrf
                    <h2 id="selection-title">{{ $channel }} · <span x-text="selected.length"></span> selected recipients</h2>
                    <p>{{ $campaign->name }}</p>
                    @if($isDryRun)
                        <input type="hidden" name="dry_run" value="1">
                    @else
                        <label><input type="checkbox" name="dry_run" value="1" x-model="simulate" @change="$refs.selectedConfirm.checked = false"> Dry run only</label>
                    @endif
                    <label><input type="checkbox" required x-ref="selectedConfirm"> I reviewed these recipients.</label>
                    <div class="cm-line">
                        <button type="button" class="cm-btn" @click="$refs.selection.close()">Cancel</button>
                        <button class="cm-btn primary" :disabled="!selected.length" x-text="simulate ? 'Run checks' : 'Send selected now'"></button>
                    </div>
                </form>
            </dialog>
        </div>
    @endif
    <div class="cm-table recipients">
        <div class="cm-row cm-columns"><span>Recipient</span><span>Status</span><span>Message and activity</span><span></span></div>
        @forelse($approvalQueue as $recipient)
            @php
                $name = trim($recipient->profile?->first_name.' '.$recipient->profile?->last_name) ?: 'Profile #'.$recipient->marketing_profile_id;
                $delivery = $email ? $recipient->latestEmailDelivery : $recipient->latestDelivery;
            @endphp
            <div class="cm-row">
                <div class="cm-line">
                    @if($canSend && $recipient->status === 'approved' && $recipient->channel === $campaign->channel)
                        <input type="checkbox" aria-label="Select {{ $name }}" form="send-selection" name="recipient_ids[]" value="{{ $recipient->id }}" x-model="selected">
                    @endif
                    <div>
                        @if($recipient->profile)
                            <a class="cm-name" href="{{ route('marketing.customers.show', $recipient->profile) }}">{{ $name }}</a>
                            <p class="cm-muted">{{ $email ? $recipient->profile->email : $recipient->profile->phone }}</p>
                        @else
                            {{ $name }}
                        @endif
                    </div>
                </div>
                <span>{{ $recipient->status === 'queued_for_approval' ? 'Needs approval' : Str::headline($recipient->status) }}</span>
                <details>
                    <summary class="cm-link">{{ $recipient->variant?->name ?: 'Details' }}</summary>
                    <p class="whitespace-pre-line">{{ $recipient->variant?->message_text ?: data_get($recipient->recommendation_snapshot, 'suggested_message') ?: $message }}</p>
                    @if($recipient->reason_codes)<p class="cm-muted">{{ implode(', ', (array) $recipient->reason_codes) }}</p>@endif
                    @if($delivery)
                        <p>{{ $delivery->status ?? $delivery->send_status }} · {{ ($delivery->sent_at ?? $delivery->created_at)?->format('M j, Y H:i') }}</p>
                        <p class="cm-muted">{{ $delivery->provider_message_id ?: $delivery->sendgrid_message_id }}</p>
                    @endif
                </details>
                <div class="cm-line">
                    @if($recipient->status === 'queued_for_approval')
                        @foreach(['approve','reject'] as $action)
                            <form method="POST" action="{{ route('marketing.campaigns.recipients.'.$action, [$campaign, $recipient]) }}">
                                @csrf
                                <button class="cm-btn">{{ ucfirst($action) }}</button>
                            </form>
                        @endforeach
                    @elseif(in_array($recipient->status, ['failed','undelivered'], true) && $canSend)
                        <form method="POST" action="{{ route('marketing.campaigns.recipients.retry-'.$campaign->channel, [$campaign, $recipient]) }}" @submit="if (!confirm('Retry this message now?')) $event.preventDefault()">
                            @csrf
                            @if($isDryRun)<input type="hidden" name="dry_run" value="1">@endif
                            <button class="cm-btn">{{ $isDryRun ? 'Dry run' : 'Retry send' }}</button>
                        </form>
                    @endif
                </div>
            </div>
        @empty
            <p class="cm-pad cm-muted">No recipients match this search.</p>
        @endforelse
    </div>
    @if($approvalQueue->hasPages())<div class="cm-pad">{{ $approvalQueue->links() }}</div>@endif
</section>
