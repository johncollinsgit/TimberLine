<x-layouts::app :title="$mode === 'create' ? 'Create Campaign' : 'Edit Campaign'">
    <div class="cm">
        @include('marketing.campaigns.navigation')
        <h1>{{ $mode === 'create' ? 'New campaign' : 'Edit campaign settings' }}</h1>
        <section class="cm-panel cm-editor cm-pad">
            <form method="POST" action="{{ $mode === 'create' ? route('marketing.campaigns.store') : route('marketing.campaigns.update', $campaign) }}" class="space-y-5">
                @csrf
                @if($mode === 'edit')
                    @method('PATCH')
                @endif

                <div class="cm-stack">
                    <label>Campaign name
                        <input type="text" required name="name" value="{{ old('name', $campaign->name) }}" maxlength="255">
                    </label>
                    <label>Channel
                        <select name="channel">
                            <option value="sms" @selected(old('channel', $campaign->channel) === 'sms')>Text (SMS)</option>
                            <option value="email" @selected(old('channel', $campaign->channel) === 'email')>Email</option>
                        </select>
                    </label>
                    <div class="cm-between">
                        <h2>Audience groups</h2>
                        <a class="cm-link" href="{{ route('marketing.groups.create') }}">+ New group</a>
                    </div>
                    <p class="cm-muted">{{ ($groupRequired ?? false) ? 'Select at least one group.' : 'Choose the groups to include.' }} You’ll review eligible recipients before sending.</p>
                    <div class="cm-checks">
                        @php($checked = old('group_ids', $selectedGroupIds))
                        @forelse($groups as $group)
                            <label>
                                <input type="checkbox" name="group_ids[]" value="{{ $group->id }}" @checked(in_array($group->id, (array) $checked))>
                                {{ $group->name }}{{ $group->is_internal ? ' · Internal' : '' }}
                            </label>
                        @empty
                            <p>Create a group and add members to get started.</p>
                        @endforelse
                    </div>
                    <div>
                        <label class="text-xs uppercase tracking-[0.2em] text-zinc-500">Include a segment (optional)</label>
                        <select name="segment_id" class="mt-1 w-full rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-950">
                            <option value="">No additional segment</option>
                            @foreach($segments as $segment)
                                <option value="{{ $segment->id }}" @selected((int) old('segment_id', $campaign->segment_id) === (int) $segment->id)>{{ $segment->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <details class="cm-detail" @if($errors->any()) open @endif>
                        <summary>More settings</summary>
                        <div class="cm-stack">
                    <div>
                        <label class="text-xs uppercase tracking-[0.2em] text-zinc-500">Status</label>
                        <select name="status" class="mt-1 w-full rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-950">
                            @foreach(['draft', 'ready_for_review', 'active', 'paused', 'completed', 'archived'] as $status)
                                <option value="{{ $status }}" @selected(old('status', $campaign->status) === $status)>{{ Str::headline($status) }}</option>
                            @endforeach
                        </select>
                    </div>
                <div>
                    <label class="text-xs uppercase tracking-[0.2em] text-zinc-500">Description</label>
                    <textarea name="description" rows="2" class="mt-1 w-full rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-950">{{ old('description', $campaign->description) }}</textarea>
                </div>
                    <div>
                        <label class="text-xs uppercase tracking-[0.2em] text-zinc-500">Objective</label>
                        <select name="objective" class="mt-1 w-full rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-950">
                            <option value="">None</option>
                            @foreach(['welcome', 'winback', 'repeat_purchase', 'post_purchase_cross_sell', 'wishlist_triggered_offer', 'cart_abandonment', 'checkout_abandonment', 'event_followup', 'consent_capture', 'review_request', 'retention', 'reward_issuance'] as $objective)
                                <option value="{{ $objective }}" @selected(old('objective', $campaign->objective) === $objective)>{{ $objective }}</option>
                            @endforeach
                        </select>
                    </div>
                <div class="grid gap-4 md:grid-cols-3">
                    <div>
                        <label class="text-xs uppercase tracking-[0.2em] text-zinc-500">Attribution Window (days)</label>
                        <input type="number" name="attribution_window_days" min="1" max="60" value="{{ old('attribution_window_days', $campaign->attribution_window_days ?: 7) }}" class="mt-1 w-full rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-950" />
                    </div>
                    <div>
                        <label class="text-xs uppercase tracking-[0.2em] text-zinc-500">Coupon Code</label>
                        <input type="text" name="coupon_code" value="{{ old('coupon_code', $campaign->coupon_code) }}" class="mt-1 w-full rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-950" />
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <div class="text-xs uppercase tracking-[0.2em] text-zinc-500">Send Window</div>
                        <div class="mt-2 grid grid-cols-2 gap-2">
                            <input type="time" name="send_window_start" value="{{ old('send_window_start', data_get($campaign->send_window_json, 'start')) }}" class="rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-950" />
                            <input type="time" name="send_window_end" value="{{ old('send_window_end', data_get($campaign->send_window_json, 'end')) }}" class="rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-950" />
                        </div>
                    </div>
                    <div>
                        <div class="text-xs uppercase tracking-[0.2em] text-zinc-500">Quiet Hours Override</div>
                        <div class="mt-2 grid grid-cols-2 gap-2">
                            <input type="time" name="quiet_hours_start" value="{{ old('quiet_hours_start', data_get($campaign->quiet_hours_override_json, 'start')) }}" class="rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-950" />
                            <input type="time" name="quiet_hours_end" value="{{ old('quiet_hours_end', data_get($campaign->quiet_hours_override_json, 'end')) }}" class="rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-950" />
                        </div>
                    </div>
                </div>

                            <p class="cm-muted">Time windows are for planning. Saving these settings won’t schedule a send.</p>
                        </div>
                    </details>
                    <div class="cm-line">
                        <button type="submit" class="cm-btn primary">{{ $mode === 'create' ? 'Continue to message' : 'Save changes' }}</button>
                        <a class="cm-link" href="{{ $mode === 'create' ? route('marketing.campaigns') : route('marketing.campaigns.show', $campaign) }}">Cancel</a>
                    </div>
                </div>
            </form>
        </section>
    </div>
</x-layouts::app>
