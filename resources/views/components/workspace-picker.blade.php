@props(['directory', 'shortcuts', 'placement'])

@if(request()->routeIs('landlord.tenants.index') && $placement === 'sidebar')
    <a href="{{ $directory }}" class="ws-directory-current" data-focus-workspace-search aria-current="page">
        <flux:icon.squares-2x2 class="size-4" aria-hidden="true" />
        <span>Workspaces</span>
    </a>
@endif
<workspace-picker class="ws-picker ws-picker--{{ $placement }}" data-sidebar-key="workspaces"
    data-endpoint="{{ route('ui.workspace-search', absolute: false) }}">
    <form method="GET" action="{{ $directory }}" role="search" aria-label="Find a workspace">
        <label class="ws-picker-field">
            <flux:icon.magnifying-glass class="size-4" aria-hidden="true" />
            <input type="search" name="q" aria-label="Search workspaces" placeholder="Search workspaces"
                value="{{ request()->routeIs('landlord.tenants.index') ? request()->query('q') : '' }}" autocomplete="off" maxlength="120" enterkeyhint="search" aria-controls="ws-picker-{{ $placement }}-panel">
        </label>
        @if(request()->routeIs('landlord.tenants.index') && request()->filled('onboarding_filter'))
            <input type="hidden" name="onboarding_filter" value="{{ request()->query('onboarding_filter') }}">
        @endif
    </form>
    <div id="ws-picker-{{ $placement }}-panel" class="ws-picker-panel" popover="manual" aria-label="Workspace suggestions">
        <div data-shortcuts>
            @foreach($shortcuts->groupBy('group') as $heading => $items)
                <div class="ws-picker-heading" data-console-group="{{ $heading }}">{{ $heading }}</div>
                @foreach($items as $item)
                    <div class="ws-picker-row" data-console-key="{{ $item['key'] }}">
                        <strong>{{ $item['label'] }}</strong>
                        <div class="ws-picker-actions">
                            <a href="{{ $item['href'] }}" aria-label="Open console for {{ $item['label'] }}">Open console</a>
                            <a href="{{ $item['manage'] }}" aria-label="Manage {{ $item['label'] }}">Manage</a>
                        </div>
                    </div>
                @endforeach
            @endforeach
        </div>
        <div data-matches hidden></div>
        <span data-match-count role="status" class="sr-only"></span>
        <p data-status role="status" class="ws-picker-status"></p>
        <a class="ws-picker-directory" data-console-key="workspace-directory" href="{{ $directory }}">All workspaces</a>
    </div>
</workspace-picker>
