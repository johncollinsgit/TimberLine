<section class="rounded-3xl border border-zinc-200 bg-zinc-50 p-5 sm:p-6 space-y-4">
    <h3 class="text-sm font-semibold text-zinc-950">{{ strtoupper($campaign->channel) }} Delivery Log</h3>
    <x-admin.help-hint tone="neutral" title="Delivery state updates">
        Provider callback events can arrive after initial send. Delivery statuses are updated idempotently and retained for auditability.
    </x-admin.help-hint>

    @if($campaign->channel === 'email')
        <div class="overflow-x-auto rounded-2xl border border-zinc-200">
            <table class="min-w-full text-sm">
                <thead class="bg-zinc-50 text-zinc-600">
                    <tr>
                        <th class="px-4 py-3 text-left">Recipient</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-left">Provider ID</th>
                        <th class="px-4 py-3 text-left">Sent</th>
                        <th class="px-4 py-3 text-left">Delivered</th>
                        <th class="px-4 py-3 text-left">Opened</th>
                        <th class="px-4 py-3 text-left">Clicked</th>
                        <th class="px-4 py-3 text-left">Failed</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200">
                    @forelse($emailDeliveryLog as $delivery)
                        <tr>
                            <td class="px-4 py-3 text-zinc-700">
                                {{ trim((string) ($delivery->profile?->first_name . ' ' . $delivery->profile?->last_name)) ?: ('Profile #' . $delivery->marketing_profile_id) }}
                                <div class="text-xs text-zinc-500">{{ $delivery->email ?: ($delivery->profile?->email ?: '—') }}</div>
                            </td>
                            <td class="px-4 py-3 text-zinc-700">{{ $delivery->status }}</td>
                            <td class="px-4 py-3 text-zinc-600">{{ $delivery->provider_message_id ?: $delivery->sendgrid_message_id ?: '—' }}</td>
                            <td class="px-4 py-3 text-zinc-600">{{ optional($delivery->sent_at)->format('Y-m-d H:i') ?: '—' }}</td>
                            <td class="px-4 py-3 text-zinc-600">{{ optional($delivery->delivered_at)->format('Y-m-d H:i') ?: '—' }}</td>
                            <td class="px-4 py-3 text-zinc-600">{{ optional($delivery->opened_at)->format('Y-m-d H:i') ?: '—' }}</td>
                            <td class="px-4 py-3 text-zinc-600">{{ optional($delivery->clicked_at)->format('Y-m-d H:i') ?: '—' }}</td>
                            <td class="px-4 py-3 text-zinc-600">{{ optional($delivery->failed_at)->format('Y-m-d H:i') ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-4 py-8 text-center text-zinc-500">No email delivery attempts logged for this campaign yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @else
        <div class="overflow-x-auto rounded-2xl border border-zinc-200">
            <table class="min-w-full text-sm">
                <thead class="bg-zinc-50 text-zinc-600">
                    <tr>
                        <th class="px-4 py-3 text-left">Recipient</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-left">Attempt</th>
                        <th class="px-4 py-3 text-left">Provider SID</th>
                        <th class="px-4 py-3 text-left">Sent</th>
                        <th class="px-4 py-3 text-left">Delivered</th>
                        <th class="px-4 py-3 text-left">Failure</th>
                        <th class="px-4 py-3 text-left">Message</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200">
                    @forelse($deliveryLog as $delivery)
                        <tr>
                            <td class="px-4 py-3 text-zinc-700">
                                {{ trim((string) ($delivery->profile?->first_name . ' ' . $delivery->profile?->last_name)) ?: ('Profile #' . $delivery->marketing_profile_id) }}
                                <div class="text-xs text-zinc-500">{{ $delivery->to_phone ?: ($delivery->profile?->phone ?: '—') }}</div>
                            </td>
                            <td class="px-4 py-3 text-zinc-700">{{ $delivery->send_status }}</td>
                            <td class="px-4 py-3 text-zinc-700">#{{ (int) $delivery->attempt_number }}</td>
                            <td class="px-4 py-3 text-zinc-600">{{ $delivery->provider_message_id ?: '—' }}</td>
                            <td class="px-4 py-3 text-zinc-600">{{ optional($delivery->sent_at)->format('Y-m-d H:i') ?: '—' }}</td>
                            <td class="px-4 py-3 text-zinc-600">{{ optional($delivery->delivered_at)->format('Y-m-d H:i') ?: '—' }}</td>
                            <td class="px-4 py-3 text-zinc-600">
                                @if($delivery->error_code || $delivery->error_message)
                                    <div>{{ $delivery->error_code ?: 'error' }}</div>
                                    <div class="text-xs text-zinc-500">{{ \Illuminate\Support\Str::limit((string) $delivery->error_message, 80) }}</div>
                                @else
                                    —
                                @endif
                            </td>
                            <td class="px-4 py-3 text-zinc-600">{{ \Illuminate\Support\Str::limit((string) $delivery->rendered_message, 95) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-4 py-8 text-center text-zinc-500">No delivery attempts logged for this campaign yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif
</section>
