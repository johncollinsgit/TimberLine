<div data-workspace-results-fragment>
<p class="mt-4 text-sm text-zinc-600" role="status">{{ number_format($page->total()) }} {{ Str::plural('workspace', $page->total()) }}</p>
<ul class="ws-directory-list">
    @forelse ($tenants as $row)
        <li>
            <div class="ws-directory-line">
                <a class="ws-directory-name" href="{{ route('landlord.tenants.show', $row['id']) }}">{{ $row['name'] }}</a>
                <div class="ws-directory-actions">
                    @if($row['console_url'])
                        <a class="ws-directory-open" href="{{ $row['console_url'] }}" aria-label="Open console for {{ $row['name'] }}">Open console</a>
                    @endif
                    <a href="{{ route('landlord.tenants.show', ['tenant' => $row['id'], 'tab' => 'overview']) }}" aria-label="Manage {{ $row['name'] }}">Manage</a>
                    @if($row['console_url'])
                        <form method="POST" action="{{ route('landlord.tenants.pin', $row['id']) }}">
                            @csrf
                            @method($row['pinned'] ? 'DELETE' : 'PUT')
                            <button type="submit" aria-label="{{ $row['pinned'] ? 'Unpin' : 'Pin' }} {{ $row['name'] }}">{{ $row['pinned'] ? 'Unpin' : 'Pin' }}</button>
                        </form>
                    @endif
                </div>
            </div>
            <details class="ws-directory-details">
                <summary>Details</summary>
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
        <li class="py-4 text-sm text-zinc-600">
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
