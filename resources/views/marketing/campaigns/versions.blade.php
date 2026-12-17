        <form method="POST" action="{{ route('marketing.campaigns.recommendations.generate', $campaign) }}">
            @csrf
            <button type="submit" class="inline-flex rounded-full border border-zinc-300 bg-zinc-50 px-4 py-2 text-sm font-semibold text-zinc-800">Generate Recommendations</button>
        </form>
<section class="grid gap-4 xl:grid-cols-2">
    <article class="rounded-3xl border border-zinc-200 bg-zinc-50 p-5 sm:p-6 space-y-4">
        <div class="flex items-center justify-between gap-2">
            <h3 class="text-sm font-semibold text-zinc-950">Campaign Variants</h3>
        </div>

        <x-admin.help-hint tone="neutral" title="Variant testing">
            Maintain at least two active variants when practical. Use control + weighted variants for staged testing and recommendation feedback.
        </x-admin.help-hint>

        <div class="space-y-3">
            @forelse($campaign->variants as $variant)
                <form method="POST" action="{{ route('marketing.campaigns.variants.update', [$campaign, $variant]) }}" class="rounded-2xl border border-zinc-200 bg-zinc-50 p-4 space-y-3">
                    @csrf
                    @method('PATCH')
                    <div class="grid gap-2 md:grid-cols-2">
                        <input type="text" name="name" value="{{ $variant->name }}" class="rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-950" />
                        <select name="template_id" class="rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-950">
                            <option value="">No Template</option>
                            @foreach($templates as $template)
                                <option value="{{ $template->id }}" @selected((int) $variant->template_id === (int) $template->id)>{{ $template->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <textarea name="message_text" rows="2" class="w-full rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-950">{{ $variant->message_text }}</textarea>
                    <div class="grid gap-2 md:grid-cols-5">
                        <input type="text" name="variant_key" value="{{ $variant->variant_key }}" placeholder="Key" class="rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-950" />
                        <input type="number" name="weight" min="1" max="1000" value="{{ $variant->weight }}" class="rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-950" />
                        <select name="status" class="rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-950">
                            @foreach(['draft', 'active', 'paused'] as $status)
                                <option value="{{ $status }}" @selected($variant->status === $status)>{{ $status }}</option>
                            @endforeach
                        </select>
                        <label class="inline-flex items-center justify-center gap-2 rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2 text-xs text-zinc-700">
                            <input type="checkbox" name="is_control" value="1" @checked($variant->is_control) class="rounded border-zinc-300 bg-zinc-50" />
                            Control
                        </label>
                        <button type="submit" class="rounded-xl border border-zinc-300 bg-zinc-100 px-3 py-2 text-xs font-semibold text-zinc-800">Save Variant</button>
                    </div>
                    <textarea name="notes" rows="1" placeholder="Notes" class="w-full rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2 text-xs text-zinc-700">{{ $variant->notes }}</textarea>
                </form>
            @empty
                <div class="rounded-2xl border border-zinc-200 bg-zinc-50 p-4 text-sm text-zinc-600">No variants yet.</div>
            @endforelse
        </div>

        <form method="POST" action="{{ route('marketing.campaigns.variants.store', $campaign) }}" class="rounded-2xl border border-dashed border-zinc-300 bg-zinc-50 p-4 space-y-3">
            @csrf
            <div class="text-sm font-semibold text-zinc-950">Add Variant</div>
            <div class="grid gap-2 md:grid-cols-2">
                <input type="text" name="name" required placeholder="Variant name" class="rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-950" />
                <select name="template_id" class="rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-950">
                    <option value="">No Template</option>
                    @foreach($templates as $template)
                        <option value="{{ $template->id }}">{{ $template->name }}</option>
                    @endforeach
                </select>
            </div>
            <textarea name="message_text" rows="2" required placeholder="Message text with variables like first_name" class="w-full rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-950"></textarea>
            <div class="grid gap-2 md:grid-cols-5">
                <input type="text" name="variant_key" placeholder="A/B key" class="rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-950" />
                <input type="number" name="weight" min="1" max="1000" value="100" class="rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-950" />
                <select name="status" class="rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-950">
                    @foreach(['draft', 'active', 'paused'] as $status)
                        <option value="{{ $status }}">{{ $status }}</option>
                    @endforeach
                </select>
                <label class="inline-flex items-center justify-center gap-2 rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2 text-xs text-zinc-700">
                    <input type="checkbox" name="is_control" value="1" class="rounded border-zinc-300 bg-zinc-50" />
                    Control
                </label>
                <button type="submit" class="rounded-xl border border-zinc-300 bg-emerald-100 px-3 py-2 text-xs font-semibold text-zinc-950">Add</button>
            </div>
            <textarea name="notes" rows="1" placeholder="Notes" class="w-full rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2 text-xs text-zinc-700"></textarea>
        </form>
    </article>

    <article class="rounded-3xl border border-zinc-200 bg-zinc-50 p-5 sm:p-6 space-y-4">
        <h3 class="text-sm font-semibold text-zinc-950">Recent Recommendations</h3>
        <div class="space-y-2">
            @forelse($campaign->recommendations as $recommendation)
                <div class="rounded-2xl border border-zinc-200 bg-zinc-50 p-3">
                    <div class="text-sm font-semibold text-zinc-950">{{ $recommendation->title }}</div>
                    <div class="mt-1 text-xs text-zinc-600">{{ $recommendation->summary }}</div>
                    <div class="mt-1 text-xs text-zinc-500">Type: {{ $recommendation->type }} · Status: {{ $recommendation->status }} · Confidence: {{ $recommendation->confidence !== null ? number_format((float) $recommendation->confidence, 2) : '—' }}</div>
                </div>
            @empty
                <div class="rounded-2xl border border-zinc-200 bg-zinc-50 p-3 text-sm text-zinc-600">No recommendations generated for this campaign yet.</div>
            @endforelse
        </div>

        <article class="rounded-2xl border border-zinc-200 bg-zinc-50 p-4">
            <div class="text-sm font-semibold text-zinc-950">Conversion Summary</div>
            <x-admin.help-hint tone="neutral" title="Attribution types">
                `code_based` uses coupon matches, `last_touch` uses most recent eligible message in-window, and `assisted` records additional recent touches.
            </x-admin.help-hint>
            <div class="mt-2 text-xs text-zinc-600">
                Conversions: {{ (int) ($conversionSummary['count'] ?? 0) }} · Revenue: ${{ number_format((float) ($conversionSummary['revenue'] ?? 0), 2) }}
            </div>
            <div class="mt-2 flex flex-wrap gap-1.5">
                @foreach((array) ($conversionSummary['types'] ?? []) as $type => $count)
                    <span class="inline-flex rounded-full border border-zinc-300 bg-zinc-50 px-2 py-0.5 text-[11px] text-zinc-600">{{ $type }}: {{ (int) $count }}</span>
                @endforeach
            </div>
            <div class="mt-2 text-xs text-zinc-600">
                Reward-assisted conversions: {{ (int) ($rewardConversionSummary['assisted_count'] ?? 0) }}
            </div>
            <div class="mt-1 flex flex-wrap gap-1.5">
                @foreach((array) ($rewardConversionSummary['by_platform'] ?? []) as $platform => $count)
                    <span class="inline-flex rounded-full border border-zinc-300 bg-zinc-50 px-2 py-0.5 text-[11px] text-zinc-600">{{ strtoupper((string) $platform) }}: {{ (int) $count }}</span>
                @endforeach
            </div>
        </article>

        <article class="rounded-2xl border border-zinc-200 bg-zinc-50 p-4">
            <div class="text-sm font-semibold text-zinc-950">Performance Snapshot</div>
            <div class="mt-2 grid grid-cols-2 gap-2 text-xs text-zinc-600">
                <div>Sent: {{ (int) ($performanceSummary['sent'] ?? 0) }}</div>
                <div>Delivered: {{ (int) ($performanceSummary['delivered'] ?? 0) }}</div>
                <div>Opened: {{ (int) ($performanceSummary['opened'] ?? 0) }}</div>
                <div>Clicked: {{ (int) ($performanceSummary['clicked'] ?? 0) }}</div>
                <div>Converted: {{ (int) ($performanceSummary['converted'] ?? 0) }}</div>
                <div>Revenue: ${{ number_format((float) ($performanceSummary['revenue'] ?? 0), 2) }}</div>
            </div>
            <div class="mt-2 text-xs text-zinc-500">
                These metrics are derived from real delivery + conversion outcomes and feed recommendation scoring.
            </div>
        </article>

        <article class="rounded-2xl border border-zinc-200 bg-zinc-50 p-4">
            <div class="text-sm font-semibold text-zinc-950">Timing Insight</div>
            <x-admin.help-hint tone="neutral" title="Send-time optimization">
                Timing suggestions are rule-based and advisory. Applying them still requires explicit admin choice and does not auto-send.
            </x-admin.help-hint>
            @if($timingInsight)
                <div class="mt-2 text-sm text-zinc-700">
                    Suggested hour: <span class="font-semibold text-zinc-950">{{ str_pad((string) (int) ($timingInsight->recommended_hour ?? 13), 2, '0', STR_PAD_LEFT) }}:00</span>
                    · {{ $timingInsight->recommended_daypart ?: 'daypart n/a' }}
                </div>
                <div class="mt-1 text-xs text-zinc-500">Confidence: {{ number_format((float) ($timingInsight->confidence ?? 0), 2) }}</div>
            @else
                <div class="mt-2 text-xs text-zinc-500">No timing insight available yet for this campaign context.</div>
            @endif
        </article>
    </article>
</section>

<section class="rounded-3xl border border-zinc-200 bg-zinc-50 p-5 sm:p-6 space-y-4">
    <h3 class="text-sm font-semibold text-zinc-950">Variant Performance Comparison</h3>
    <x-admin.help-hint tone="neutral" title="Learning model scope">
        Variant comparisons are computed from observed sends, engagement, and conversions. Variants are never auto-promoted or auto-paused.
    </x-admin.help-hint>
    <div class="overflow-x-auto rounded-2xl border border-zinc-200">
        <table class="min-w-full text-sm">
            <thead class="bg-zinc-50 text-zinc-600">
                <tr>
                    <th class="px-4 py-3 text-left">Variant</th>
                    <th class="px-4 py-3 text-left">Channel</th>
                    <th class="px-4 py-3 text-left">Sent</th>
                    <th class="px-4 py-3 text-left">Delivered</th>
                    <th class="px-4 py-3 text-left">Opened</th>
                    <th class="px-4 py-3 text-left">Clicked</th>
                    <th class="px-4 py-3 text-left">Converted</th>
                    <th class="px-4 py-3 text-left">Conversion Rate</th>
                    <th class="px-4 py-3 text-left">Revenue</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-200">
                @forelse((array) ($performanceSummary['variant_rows'] ?? []) as $row)
                    @php
                        $variantName = 'No variant';
                        if (!empty($row['variant_id'])) {
                            $found = $campaign->variants->firstWhere('id', (int) $row['variant_id']);
                            $variantName = $found?->name ?: ('Variant #' . (int) $row['variant_id']);
                        }
                    @endphp
                    <tr>
                        <td class="px-4 py-3 text-zinc-700">{{ $variantName }}</td>
                        <td class="px-4 py-3 text-zinc-700">{{ strtoupper((string) ($row['channel'] ?? $campaign->channel)) }}</td>
                        <td class="px-4 py-3 text-zinc-600">{{ (int) ($row['sent_count'] ?? 0) }}</td>
                        <td class="px-4 py-3 text-zinc-600">{{ (int) ($row['delivered_count'] ?? 0) }}</td>
                        <td class="px-4 py-3 text-zinc-600">{{ (int) ($row['opened_count'] ?? 0) }}</td>
                        <td class="px-4 py-3 text-zinc-600">{{ (int) ($row['clicked_count'] ?? 0) }}</td>
                        <td class="px-4 py-3 text-zinc-600">{{ (int) ($row['converted_count'] ?? 0) }}</td>
                        <td class="px-4 py-3 text-zinc-600">{{ number_format(((float) ($row['conversion_rate'] ?? 0)) * 100, 1) }}%</td>
                        <td class="px-4 py-3 text-zinc-600">${{ number_format((float) ($row['attributed_revenue'] ?? 0), 2) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="9" class="px-4 py-8 text-center text-zinc-500">No variant performance data available yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
