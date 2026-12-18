@if(!$canSend)
    <a href="#diagnostics" @click="$refs.diagnostics.open = true" class="cm-link">Check email setup before sending</a>
@elseif($isDryRun)
    <p class="cm-muted">Dry run mode is on. Customers won’t receive messages.</p>
@endif
@if($pending)
    <button type="button" class="cm-btn primary" @click="$refs.approve.showModal()">Review &amp; approve</button>
    <p class="cm-muted">Approve recipients, then choose Review &amp; send.</p>
    <dialog @close="$el.querySelector('form').reset()" x-ref="approve" aria-labelledby="approval-title">
        <form method="POST" action="{{ route('marketing.campaigns.approve-batch', $campaign) }}" class="cm-pad cm-stack">
            @csrf
            <input type="hidden" name="review" value="{{ $pendingBatch['signature'] }}">
            <h2 id="approval-title">Approve {{ number_format($pending) }} {{ Str::plural('recipient', $pending) }}?</h2>
            <p>{{ $channel }} · {{ $campaign->name }}</p>
            <p>This covers {{ $pending < $recipientSummary['queued_for_approval'] ? 'the next '.number_format($pending) : 'all pending recipients' }} across the campaign, including people outside the current search. Approval sends no messages.</p>
            <a href="#audience" class="cm-link" @click="$refs.people.open = true; $refs.approve.close()">Check individual recipients</a>
            <label><input type="checkbox" required value="1" name="confirm"> I reviewed the message and audience.</label>
            <div class="cm-line">
                <button type="button" class="cm-btn" @click="$refs.approve.close()">Cancel</button>
                <button class="cm-btn primary">Approve {{ number_format($pending) }} {{ Str::plural('recipient', $pending) }}</button>
            </div>
        </form>
    </dialog>
@endif
@if($approved && $canSend)
    <button type="button" class="cm-btn {{ $pending ? '' : 'primary' }}" @click="$refs.send.showModal()">{{ $isDryRun ? 'Review dry run' : 'Review & send' }} · {{ number_format($approved) }}</button>
    @if($approved < $recipientSummary['approved'])
        <p class="cm-muted">Send up to 500 approved recipients at a time. Review each batch separately.</p>
    @endif
    <dialog @close="$el.querySelector('[name=confirm]').checked = false" x-ref="send" aria-labelledby="send-title">
        <form method="POST" action="{{ route('marketing.campaigns.send-approved-'.$campaign->channel, $campaign) }}" class="cm-pad cm-stack" x-data="{ simulate: @js((bool) $isDryRun), busy: false }" @submit="busy = true">
            @csrf
            <input type="hidden" name="review" value="{{ $approvedBatch['signature'] }}">
            <h2 id="send-title">{{ $channel }} · {{ number_format($approved) }} approved {{ Str::plural('recipient', $approved) }}</h2>
            <p>{{ $campaign->message_subject ?: $campaign->name }}</p>
            <p>Includes {{ $approved < $recipientSummary['approved'] ? 'the next '.number_format($approved) : 'all approved recipients' }} across the campaign. Pending and scheduled recipients are excluded.</p>
            @if($isDryRun)
                <input type="hidden" name="dry_run" value="1">
            @else
                <label><input type="checkbox" name="dry_run" value="1" x-model="simulate" @change="$refs.confirmSend.checked = false"> Dry run only</label>
            @endif
            <label><input type="checkbox" name="confirm" x-ref="confirmSend" required value="1">
                <span x-text="simulate ? 'Run checks without sending.' : 'Send these messages now. This cannot be undone.'"></span>
            </label>
            <div class="cm-line">
                <button type="button" class="cm-btn" @click="$refs.send.close()" :disabled="busy">Cancel</button>
                <button class="cm-btn primary" :disabled="busy" x-text="busy ? 'Processing…' : (simulate ? 'Run checks' : 'Send {{ number_format($approved) }} now')"></button>
            </div>
        </form>
    </dialog>
@endif
