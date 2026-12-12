<div data-workspace-results-fragment>
<p class="ws-directory-count sr-only" role="status">{{ number_format($page->total()) }} {{ Str::plural('workspace', $page->total()) }}</p>
<ul class="ws-directory-list">
    @forelse ($tenants as $row)
        @php($manageUrl = route('landlord.tenants.show', ['tenant' => $row['id'], 'tab' => 'overview']))
        <li class="ws-directory-card">
            <a class="ws-directory-name" href="{{ $row['console_url'] ?: $manageUrl }}">
                <img src="{{ asset($row['photo']) }}" width="320" height="320" alt="" loading="lazy" decoding="async">
                <span class="ws-directory-info">
                    <strong>{{ $row['name'] }}</strong>
                    <span class="ws-directory-state" @if($row['status'] !== 'healthy' || $row['tenant_status'] !== 'active') data-attention @endif>
                        {{ $row['tenant_status'] !== 'active' ? $row['tenant_status_label'] : match ($row['status']) {
                            'users_pending' => 'Invite a user',
                            'access_profile_missing' => 'Review setup',
                            'shopify_connection_pending' => 'Connect Shopify',
                            'attention_needed' => 'Check connections',
                            default => $row['status_label'],
                        } }}
                    </span>
                </span>
            </a>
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
            <button type="button" class="ws-directory-more" aria-label="Manage {{ $row['name'] }}" popovertarget="workspace-details-{{ $row['id'] }}">
                <flux:icon.ellipsis-horizontal class="size-5" />
            </button>
            <section popover id="workspace-details-{{ $row['id'] }}" class="ws-directory-details" role="dialog" aria-labelledby="workspace-title-{{ $row['id'] }}">
                <div class="ws-directory-title">
                    <h2 id="workspace-title-{{ $row['id'] }}">{{ $row['name'] }}</h2>
                    <button type="button" autofocus aria-label="Close details" popovertarget="workspace-details-{{ $row['id'] }}" popovertargetaction="hide">
                        <flux:icon.x-mark class="size-5" />
                    </button>
                </div>
                <div class="ws-directory-actions">
                    @if($row['console_url'])
                        <a class="ws-directory-open" href="{{ $row['console_url'] }}" aria-label="Open workspace for {{ $row['name'] }}">Open workspace</a>
                    @endif
                    <a href="{{ $manageUrl }}" aria-label="Client admin for {{ $row['name'] }}">Client admin</a>
                </div>
                <p>{{ $row['subdomain'] }} · {{ $row['tenant_type_label'] }} · {{ $row['tenant_role_label'] }} · {{ $row['tenant_status_label'] }}</p>
                @if($row['primary_contact_email'] ?? null)<p>{{ $row['primary_contact_email'] }}</p>@endif
                <p>{{ $row['user_count'] }} users · {{ $row['connected_shopify_stores_count'] }} connected stores · {{ $row['status_label'] }} · {{ $row['open_integration_health_events_count'] }} open issues</p>
                <h3 class="mt-4 mb-1 text-sm font-semibold">Onboarding</h3>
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
            </section>
        </li>
    @empty
        <li class="ws-directory-empty">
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
    <p class="ws-directory-summary">
        On this page · {{ $tenants->where('tenant_status', 'active')->count() }} active
        · {{ $tenants->where('connected_shopify_stores_count', '>', 0)->count() }} with Shopify connected
        · {{ $tenants->whereIn('status', ['attention_needed', 'shopify_connection_pending', 'users_pending', 'access_profile_missing'])->count() }} needing attention
    </p>
@endif
</div>
