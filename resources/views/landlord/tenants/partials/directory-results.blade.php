<div data-workspace-results-fragment>
<p class="ws-directory-count" role="status">{{ number_format($page->total()) }} {{ Str::plural('workspace', $page->total()) }}</p>
<ul class="ws-directory-list">
    @forelse ($tenants as $row)
        @php($manageUrl = route('landlord.tenants.show', ['tenant' => $row['id'], 'tab' => 'overview']))
        <li class="ws-directory-card">
            <div class="ws-directory-line">
                <a class="ws-directory-name" href="{{ $row['console_url'] ?: $manageUrl }}">
                    <img src="{{ asset($row['photo']) }}" width="320" height="148" alt="" loading="lazy" decoding="async">
                    <span>{{ $row['name'] }}</span>
                </a>
                <div class="ws-directory-state" @if($row['status'] !== 'healthy' || $row['tenant_status'] !== 'active') data-attention @endif>
                    {{ $row['tenant_status'] === 'active' ? $row['status_label'] : $row['tenant_status_label'] }}
                    @if($row['open_integration_health_events_count']) · {{ $row['open_integration_health_events_count'] }} open @endif
                </div>
                <div class="ws-directory-actions">
                    @if($row['console_url'])
                        <a class="ws-directory-open" href="{{ $row['console_url'] }}" aria-label="Open workspace for {{ $row['name'] }}">Open workspace</a>
                    @endif
                    <a href="{{ $manageUrl }}" aria-label="Client admin for {{ $row['name'] }}">Client admin</a>
                </div>
                @if($row['console_url'])
                    <form class="ws-directory-pin" method="POST" action="{{ route('landlord.tenants.pin', $row['id']) }}">
                        @csrf
                        @method($row['pinned'] ? 'DELETE' : 'PUT')
                        <button type="submit" aria-label="{{ $row['pinned'] ? 'Unpin' : 'Pin' }} {{ $row['name'] }}"
                            title="{{ $row['pinned'] ? 'Unpin workspace' : 'Pin workspace' }}" @if($row['pinned']) data-pinned @endif>
                            <flux:icon.star :variant="$row['pinned'] ? 'solid' : 'outline'" class="size-5" />
                        </button>
                    </form>
                @endif
            </div>
            <details class="ws-directory-details">
                <summary>Details<span class="sr-only"> for {{ $row['name'] }}</span></summary>
                <p>{{ $row['subdomain'] }} · {{ $row['tenant_type_label'] }} · {{ $row['tenant_role_label'] }} · {{ $row['tenant_status_label'] }}</p>
                @if($row['primary_contact_email'] ?? null)<p>{{ $row['primary_contact_email'] }}</p>@endif
                <p>{{ $row['user_count'] }} users · {{ $row['connected_shopify_stores_count'] }} connected stores · {{ $row['status_label'] }} · {{ $row['open_integration_health_events_count'] }} open issues</p>
                <p>{{ data_get($row, 'onboarding.status_sentence') ?: 'No onboarding telemetry yet' }}</p>
                @if($phase = data_get($row, 'onboarding.latest_phase'))
                    <p>Phase · {{ str_replace('_', ' ', $phase) }}</p>
                @endif
                @if($stuck = data_get($row, 'onboarding.stuck_point'))
                    <p>Stuck point · {{ str_replace('_', ' ', $stuck) }}</p>
                @endif
                @if($blueprint = data_get($row, 'onboarding.selected_blueprint_id'))
                    <p>Blueprint #{{ $blueprint }}</p>
                @endif
                <div class="ws-directory-links">
                    @foreach(['applications' => 'Applications', 'activity' => 'Activity', 'performance' => 'Performance'] as $tab => $label)
                        <a href="{{ route('landlord.tenants.show', ['tenant' => $row['id'], 'tab' => $tab]) }}">{{ $label }}</a>
                    @endforeach
                    @if(data_get($row, 'onboarding.has_telemetry'))
                        <a href="{{ route('landlord.tenants.show', array_filter(['tenant' => $row['id'], 'tab' => 'onboarding_journey', 'final_blueprint_id' => data_get($row, 'onboarding.selected_blueprint_id')])) }}">Open onboarding</a>
                    @endif
                    <form method="POST" action="{{ route('landlord.tenants.select') }}">
                        @csrf
                        <input type="hidden" name="tenant" value="{{ $row['id'] }}">
                        <button type="submit">Open legacy operations</button>
                    </form>
                </div>
            </details>
        </li>
    @empty
        <li class="col-span-full py-4 text-sm text-zinc-600">
            @if ($search !== '' || $activeOnboardingFilter !== 'all')
                No workspaces match your search or filters.
            @elseif ($page->total() > 0)
                No workspaces on this page.
            @else
                No workspaces yet.
            @endif
        </li>
    @endforelse
</ul>
{{ $page->links() }}
@if ($tenants->isNotEmpty())
    <p class="mt-3 text-xs text-zinc-600">
        On this page · {{ $tenants->where('tenant_status', 'active')->count() }} active
        · {{ $tenants->where('connected_shopify_stores_count', '>', 0)->count() }} with Shopify connected
        · {{ $tenants->whereIn('status', ['attention_needed', 'shopify_connection_pending', 'users_pending', 'access_profile_missing'])->count() }} needing attention
    </p>
@endif
</div>
