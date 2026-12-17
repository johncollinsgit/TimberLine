<p class="fine-print">Staff alert · {{ match ($alert->status) {
    'paused' => 'Inbox only',
    'pending', 'sending' => 'Sending',
    'accepted' => 'Awaiting delivery receipt',
    'delivered' => 'Text delivered',
    'failed', 'undelivered', 'canceled' => 'Text not delivered',
    default => 'Delivery unconfirmed'
} }}@if((int) ($alert->result['error_code'] ?? 0) === 30034) · Sender registration required (30034)@endif</p>
