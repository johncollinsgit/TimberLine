@php
  $prefs = is_array(auth()->user()?->ui_preferences ?? null) ? auth()->user()->ui_preferences : [];
  $marketingDeskSurface = request()->routeIs('marketing.desk.*');
  $wideLayout = !empty($prefs['wide_layout']) || $marketingDeskSurface;
  $compactTables = !empty($prefs['compact_tables']);
@endphp
@php
  $user = auth()->user();
  $isAdmin = $user?->isAdmin() ?? true;
  $isManager = $user?->isManager() ?? false;
  $isPouring = $user?->isPouring() ?? false;
  $canAccessOps = $isAdmin || $isManager;
  $canAccessMarketing = $user?->canAccessMarketing() ?? false;
  $navigationShell = app(\App\Services\Navigation\UnifiedAppNavigationService::class)->build(request(), $user);
  $experienceProfile = is_array($navigationShell['experience_profile'] ?? null) ? $navigationShell['experience_profile'] : [];
  $workspace = is_array($experienceProfile['workspace'] ?? null) ? $experienceProfile['workspace'] : [];
  $orderedSidebarItems = collect((array) ($navigationShell['items'] ?? []));
  $adminSubItems = (array) ($navigationShell['admin_sub_items'] ?? []);
  $childMenuItems = [
      'administration' => $adminSubItems,
  ];
  $wikiSectionItems = (array) ($navigationShell['wiki_sections'] ?? []);
  $wikiSectionsActive = collect($wikiSectionItems)->contains(fn (array $item): bool => (bool) ($item['current'] ?? false));
  $opsAttention = is_array($navigationShell['ops_attention'] ?? null) ? $navigationShell['ops_attention'] : [];
  $unresolvedExceptions = (int) ($opsAttention['unresolved_exceptions'] ?? 0);
  $latestRun = $opsAttention['latest_run'] ?? null;
  $shellContext = (string) ($navigationShell['shell_context'] ?? 'tenant');
  $isLandlordShell = $shellContext === 'landlord';
  $employeePreview = ! $isLandlordShell && $isAdmin && request()->boolean('employee_view');
  $employeePreviewHref = request()->fullUrlWithQuery(['employee_view' => $employeePreview ? null : 1]);
  if ($employeePreview) {
      $orderedSidebarItems = $orderedSidebarItems->reject(
          fn (array $item): bool => (string) ($item['key'] ?? '') === 'administration'
      )->values();
  }
  $productionSidebar = ! $isLandlordShell && $orderedSidebarItems->contains('key', 'production');
  if ($productionSidebar) {
      $orderedSidebarItems = app(\App\Services\Navigation\ProductionSidebar::class)
          ->arrange($orderedSidebarItems, $adminSubItems, $wikiSectionItems);
  }
  $commandSearchEndpoint = $isLandlordShell ? route('landlord.search') : route('app.search');
  $commandSearchDescription = $isLandlordShell
      ? 'Search workspaces, setup, plans, modules, requests, and Everbranch Admin destinations.'
      : 'Search authorized records, modules, actions, and destinations in this workspace.';
  $isNeutralTenantSurface = request()->routeIs('proposals.*', 'billing.*', 'payments.*', 'invoices.*')
      || request()->is('proposals*', 'billing*', 'payments*', 'invoices*');
  $activeTenant = $navigationShell['tenant'] ?? null;
  $isTenantWorkspace = ! $isLandlordShell && ! $isNeutralTenantSurface && $activeTenant instanceof \App\Models\Tenant;
  $contextBackHref = match (true) {
      request()->routeIs('field-service.jobs.show') => route('field-service.index', ['tenant' => $activeTenant?->slug]),
      request()->routeIs('marketing.customers.show', 'marketing.customers.create', 'marketing.customers.edit') => route('marketing.customers', ['tenant' => $activeTenant?->slug]),
      default => null,
  };
  $isCollinsWorkspace = ! $isLandlordShell
      && ! $isNeutralTenantSurface
      && $activeTenant instanceof \App\Models\Tenant
      && in_array(strtolower(trim((string) $activeTenant->slug)), ['collins-electric', 'collins-upstate-electric'], true);
  $tenantBrand = app(\App\Services\Tenancy\TenantBrandProfileService::class)->presentationFor(
      ($isLandlordShell || $isNeutralTenantSurface) ? null : ($activeTenant instanceof \App\Models\Tenant ? $activeTenant : null)
  );
  $showDataTools = $canAccessOps && ! $isLandlordShell;
  $hrefDashboard = $isLandlordShell ? route('landlord.dashboard') : route('dashboard');
  $workspaceLabel = $productionSidebar ? ($activeTenant?->name ?? 'Production') : (string) ($workspace['label'] ?? 'Workspace');
  $workspaceSubtitle = (string) ($workspace['subtitle'] ?? 'One product surface that adapts to the tenant in front of it.');
  $commandPlaceholder = (string) ($workspace['command_placeholder'] ?? 'Search or ask what you want to do...');
  $consoleSwitches = collect((array) ($navigationShell['console_switches'] ?? []))
      ->filter(fn (mixed $switch): bool => is_array($switch) && trim((string) ($switch['href'] ?? '')) !== '')
      ->values();
  $workspaceDirectory = $consoleSwitches->firstWhere('key', 'workspace-directory');
  $memberWorkspaces = collect($navigationShell['member_workspaces'] ?? []);
  $canAddStore = $navigationShell['can_add_store'] ?? false;
  $showStorePicker = $isTenantWorkspace && ! $workspaceDirectory && ($memberWorkspaces->count() > 1 || $canAddStore);
  $workspaceShortcuts = $consoleSwitches->whereIn('group', ['Pinned', 'Recent']);
  $brandMarkSrc = (string) $tenantBrand['icon_url'];
  $brandLightLogoSrc = (string) $tenantBrand['light_logo_url'];
  $brandDarkLogoSrc = (string) $tenantBrand['dark_logo_url'];
  $brandHasFullLogo = ! $isLandlordShell && ! $isNeutralTenantSurface && (bool) ($tenantBrand['has_light_logo'] ?? false);
  $workspaceName = $navigationShell['workspace_name'] ?? null;
  $workspaceHome = $navigationShell['workspace_home'] ?? ($isTenantWorkspace ? route('dashboard', ['tenant' => $activeTenant->slug]) : $hrefDashboard);
  $workspaceNavPhoto = $isTenantWorkspace ? asset(app(\App\Services\Tenancy\WorkspacePresentationService::class)->headerPhoto($activeTenant, experience: $experienceProfile)) : null;
  $brandWordmark = $workspaceName ?? trim((string) $tenantBrand['display_name']);
  $brandHasFullLogo = $workspaceName === null && $brandHasFullLogo;
  $assistantHref = ($navigationShell['can_use_account_help'] ?? false) && $activeTenant
      ? route('account-help.index', ['tenant' => $activeTenant->id], absolute: false)
      : null;
  $footerUserName = trim((string) ($user?->name ?? '')) !== ''
      ? trim((string) $user?->name)
      : trim((string) ($user?->email ?? 'User'));
  $accountMode = strtolower(trim((string) ($experienceProfile['account_mode'] ?? 'production')));
  $accessLaneBanner = match ($accountMode) {
      'demo' => [
          'label' => 'Viewing Demo Tenant',
          'copy' => 'Sample workspace for evaluation. Keep production decisions in landlord review.',
          'classes' => 'border-sky-200 bg-sky-50 text-sky-900',
      ],
      'sandbox', 'test' => [
          'label' => 'Viewing Sandbox Test Tenant',
          'copy' => 'Safe workspace for testing. Data and workflows here are allowed to be disposable.',
          'classes' => 'border-amber-200 bg-amber-50 text-amber-950',
      ],
      default => null,
  };
  $marketingActive = (request()->routeIs('marketing.*') || request()->is('marketing*'))
      && ! request()->routeIs('marketing.modules*');
  $adminActive = request()->routeIs('admin.*', 'tenant.brand.*') || request()->is('admin*');
  $childMenuOpenState = [
      'administration' => $adminActive,
      'marketing' => $marketingActive,
  ];
  $onDirectory = request()->routeIs('landlord.tenants.index');
  $activeSection = $orderedSidebarItems->first(fn ($item) => !empty($item['current']) || collect($item['children'] ?? [])->contains('current', true));
  $locationLabel = $onDirectory ? 'Clients' : ($activeSection['label'] ?? $title ?? ($isLandlordShell ? 'Admin' : 'Home'));
  $railLinks = $orderedSidebarItems->filter(fn ($item) => filled($item['label'] ?? null))->values();
  if ($workspaceDirectory && $isLandlordShell) {
      $railLinks->splice(1, 0, [[
          'key' => 'workspace-directory', 'label' => 'Workspaces', 'href' => $workspaceDirectory['href'],
          'icon' => 'squares-2x2', 'current' => $onDirectory, 'standalone_app' => true,
      ]]);
  }
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-workspace-light data-eb-design="{{ \App\Services\Tenancy\WorkspaceAppearance::theme($user) }}">
<head>
  @include('partials.head')
</head>
<body
  data-eb-workspace="showcase"
  @if($isLandlordShell) data-eb-landlord="showcase" @endif
  data-mf-theme="{{ ($isLandlordShell || $isNeutralTenantSurface) ? 'everbranch' : $tenantBrand['theme_key'] }}"
  data-tenant-theme="{{ ($isLandlordShell || $isNeutralTenantSurface) ? 'everbranch' : $tenantBrand['theme_key'] }}"
  class="min-h-screen antialiased mf-app-shell {{ $wideLayout ? 'mf-wide' : '' }} {{ $marketingDeskSurface ? 'mf-marketing-desk' : '' }} {{ $compactTables ? 'mf-compact' : '' }} {{ $isLandlordShell ? 'mf-landlord-shell' : '' }} {{ $isCollinsWorkspace ? 'mf-collins-full-canvas' : '' }}"
>

<a href="#app-main" class="eb-workspace-skip">Skip to workspace</a>

<header class="mf-global-bar" data-app-shell-topbar>
  <div class="mf-global-brand">
    <flux:sidebar.toggle class="lg:hidden mf-global-sidebar-toggle" icon="bars-2" />
    @if($contextBackHref)
      <a href="{{ $contextBackHref }}" wire:navigate class="eb-context-back" aria-label="Back to {{ request()->routeIs('field-service.jobs.show') ? 'jobs' : 'customers' }}">
        <span class="font-semibold">Back</span>
      </a>
    @endif
    @if($showStorePicker)
      @include('layouts.app.store-picker')
    @elseif($workspaceNavPhoto)
      <a class="eb-mobile-context eb-mobile-home" href="{{ $workspaceHome }}" wire:navigate aria-label="Open {{ $activeTenant->name }} workspace home">
        <img class="eb-nav-photo" src="{{ $workspaceNavPhoto }}" width="44" height="36" alt="" decoding="async">
        <strong>{{ $title ?? 'Workspace' }}</strong>
        <span>{{ $activeTenant->name }}</span>
      </a>
    @else
      <div class="eb-mobile-context">
        <strong>{{ $title ?? ($isLandlordShell ? 'Everbranch Admin' : 'Workspace') }}</strong>
        <span>{{ $isLandlordShell ? 'Owner console' : 'Everbranch' }}</span>
      </div>
    @endif
    @unless($showStorePicker)
    <a href="{{ $hrefDashboard }}" wire:navigate class="mf-global-brand-link" aria-label="Open Everbranch home">
      <span class="mf-global-brand-mark" aria-hidden="true"><img src="{{ asset('brand/everbranch-mark.svg') }}" alt="" /></span>
      <span class="eb-carved-name"><img src="{{ asset('brand/everbranch-wordmark.svg') }}" width="125" height="21" alt="Everbranch"></span>
    </a>
    <div class="eb-location">
      <a href="{{ $workspaceHome }}" wire:navigate>{{ $isLandlordShell ? 'Organizer' : ($workspaceName ?: $activeTenant?->name ?: 'Workspace') }}</a>
      <flux:icon.chevron-right class="size-3.5" aria-hidden="true" />
      <strong>{{ $locationLabel }}</strong>
    </div>
    @endunless
  </div>
  @include('layouts.app.workspace-navigation')

  <button
    type="button"
    data-command-trigger
    class="mf-global-search"
    aria-label="Search or ask what you want to do..." title="Search commands (⌘ K)"
  >
    <flux:icon.magnifying-glass class="size-4" aria-hidden="true" />
    <span class="mf-global-search-placeholder">Search</span>
    <span class="mf-global-search-shortcut">⌘ K</span>
  </button>

  <div class="mf-global-actions">
    <button type="button" data-command-voice-trigger class="mf-global-employee-preview" aria-label="Find a page by voice" title="Find a page by voice">
      <flux:icon.microphone class="size-4" aria-hidden="true" />
      <span>Speak</span>
    </button>
    @include('partials.workspace-theme-picker')
    @if(! $isLandlordShell && $isAdmin)
      <a href="{{ $employeePreviewHref }}" wire:navigate class="mf-global-employee-preview" title="{{ $employeePreview ? 'Return to the administrator workspace' : 'Preview the employee workspace' }}">
        <flux:icon :icon="$employeePreview ? 'arrow-uturn-left' : 'eye'" class="size-4" aria-hidden="true" />
        <span>{{ $employeePreview ? 'Exit employee view' : 'Employee view' }}</span>
      </a>
    @endif
    @if($isLandlordShell)
      <button type="button" class="mf-global-bud" data-assistant-entry popovertarget="eb-bud-workspaces" aria-label="Ask Bud" title="Ask Bud">
        <flux:icon.sparkles class="size-4" aria-hidden="true" />
        <span>Ask Bud</span>
      </button>
      <section popover id="eb-bud-workspaces" aria-labelledby="eb-bud-context">
        <h2 id="eb-bud-context">Ask Bud</h2>
        <p>Choose a workspace to get help with its setup, website or connections.</p>
        @foreach($workspaceShortcuts->whereNotNull('help') as $option)
          <a href="{{ $option['help'] }}">
            <img src="{{ asset($option['photo']) }}" width="28" height="28" alt="">
            <span>{{ $option['label'] }}</span>
          </a>
        @endforeach
        @if($workspaceDirectory)
          <a href="{{ $workspaceDirectory['href'] }}"><flux:icon.squares-2x2 class="size-5" /> Browse workspaces</a>
          <p>Open any workspace you manage, then choose Ask Bud.</p>
        @endif
      </section>
      <a class="eb-person-help" href="{{ route('landlord.support-tickets.index') }}" aria-label="Support inbox" title="Support inbox">
        <flux:icon.inbox class="size-5" aria-hidden="true" />
        <span>Support inbox</span>
      </a>
    @elseif($assistantHref)
      <a href="{{ $assistantHref }}" class="mf-global-bud" data-assistant-entry aria-label="Ask Bud" title="Ask Bud">
        <flux:icon.sparkles class="size-4" aria-hidden="true" />
        <span>Ask Bud</span>
      </a>
      <a class="eb-person-help" href="{{ $assistantHref }}#setup-support" aria-label="Talk to a person" title="Talk to a person">
        <flux:icon.lifebuoy class="size-5" aria-hidden="true" />
        <span>Talk to a person</span>
      </a>
    @endif
  </div>
</header>

<div class="mf-global-layout flex">

  <button class="eb-drawer-curtain" type="button" tabindex="-1" data-rail-dismiss aria-label="Close navigation"></button>
  {{-- Sidebar --}}
  <flux:sidebar
    id="app-sidebar"
    data-sidebar-workspace="{{ (! $isLandlordShell && ! $isNeutralTenantSurface) ? $activeTenant?->slug : '' }}"
    sticky
    :collapsible="true"
    class="relative overflow-hidden mf-transition border-e mf-sidebar-theme-shell"
  >
    <div class="mf-sidebar-glow absolute inset-0"></div>

    <div class="relative mf-fade-in">
      <flux:sidebar.header class="mf-transition mf-sidebar-header" data-shell-context="{{ $shellContext }}">
        <div class="mf-sidebar-brand-row">
          <a
            href="{{ $workspaceHome }}"
            wire:navigate
            class="mf-transition mf-sidebar-brand-lockup"
            aria-label="{{ $isLandlordShell ? 'Open Everbranch Admin home' : ($workspaceNavPhoto ? 'Open '.$activeTenant->name.' workspace home' : 'Open workspace home') }}"
          >
            @if($workspaceNavPhoto)
              <span class="eb-rail-home-photo" aria-hidden="true">
                <img class="eb-nav-photo" src="{{ $workspaceNavPhoto }}" width="44" height="36" alt="" decoding="async">
                <img class="eb-nav-photo-logo" src="{{ $brandMarkSrc }}" width="16" height="16" alt="" decoding="async">
              </span>
            @endif
            @if(!$workspaceNavPhoto && !$brandHasFullLogo && !$tenantBrand['themed'] && $brandWordmark === 'Everbranch')
              <img src="{{ $brandMarkSrc }}" alt="" class="mf-sidebar-brand-mark-image eb-rail-logo-tile" />
              <span class="mf-sidebar-brand-wordmark eb-carved-name"><img src="{{ asset('brand/everbranch-wordmark.svg') }}" width="125" height="21" alt="Everbranch"></span>
            @elseif($brandHasFullLogo)
              <img src="{{ $brandDarkLogoSrc }}" alt="{{ $brandWordmark }}" class="mf-sidebar-brand-mark-image mf-sidebar-brand-mark-image--full {{ $brandDarkLogoSrc === $brandLightLogoSrc ? 'eb-rail-logo-tile' : '' }}" loading="eager" decoding="async" />
            @else
              @unless($workspaceNavPhoto)
                <img src="{{ $brandMarkSrc }}" alt="" aria-hidden="true" class="mf-sidebar-brand-mark-image eb-rail-logo-tile" loading="eager" decoding="async" />
              @endunless
              <span class="mf-sidebar-brand-wordmark">{{ $brandWordmark }}</span>
            @endif
          </a>
          <button
            type="button"
            id="mf-sidebar-collapse-toggle"
            class="hidden lg:inline-flex mf-sidebar-pin-btn"
            aria-pressed="false"
            aria-label="Collapse sidebar"
            title="Collapse sidebar"
          >
            <flux:icon.chevron-left class="size-4 mf-sidebar-pin-icon" />
          </button>
        </div>
        <flux:sidebar.collapse class="lg:hidden mf-transition" />
      </flux:sidebar.header>
      @if($workspaceDirectory)
        <x-workspace-picker placement="sidebar" :directory="$workspaceDirectory['href']" :shortcuts="$workspaceShortcuts" />
      @endif

      <flux:sidebar.nav class="mf-sidebar-nav">
        <flux:sidebar.group :heading="$isLandlordShell ? 'Everbranch Admin' : 'Workspace'" class="grid mf-sidebar-group-balanced">
          <div class="space-y-1 mf-sidebar-main-list" @if($productionSidebar) data-production-sidebar @endif>
            @foreach($orderedSidebarItems as $item)
              <div
                class="mf-sidebar-entry"
                data-sidebar-key="{{ $item['key'] }}"
              >
                @php
                  $itemKey = (string) ($item['key'] ?? '');
                  $children = collect((array) ($item['children'] ?? []))
                    ->filter(fn (mixed $child): bool => is_array($child))
                    ->map(function (array $child) use ($productionSidebar, $itemKey): array {
                        if (! $productionSidebar || $itemKey !== 'marketing') {
                            unset($child['children']);
                        }

                        return $child;
                    })
                    ->values()
                    ->all();
                  if ($children === [] && is_array($childMenuItems[$itemKey] ?? null)) {
                      $children = (array) $childMenuItems[$itemKey];
                  }
                  $hasChildren = $children !== [];
                  $hasActiveChild = collect($children)->contains(
                      fn (array $child): bool => (bool) ($child['current'] ?? false)
                  );
                  $isGroupOpen = (bool) ($childMenuOpenState[$itemKey] ?? false)
                      || $hasActiveChild;
                  $groupIsCurrent = (bool) ($item['current'] ?? false)
                      || $hasActiveChild;
                @endphp

                @if($hasChildren)
                  <details class="mf-admin-group" data-sidebar-group-key="{{ $itemKey }}" @if($productionSidebar) name="production-menu" @endif {{ $isGroupOpen ? 'open' : '' }}>
                    <summary class="mf-admin-group-summary {{ $groupIsCurrent ? 'is-current-group' : '' }}" @if($productionSidebar) aria-label="{{ $item['label'] }}" title="{{ $item['label'] }}" @endif>
                      <span class="mf-admin-group-main">
                        <span class="mf-leaf-icon-badge" aria-hidden="true">
                          <flux:icon :icon="(string) ($item['icon'] ?? 'squares-2x2')" class="size-3.5" />
                        </span>
                        <span class="mf-nav-label">{{ $item['label'] }}</span>
                      </span>
                      <flux:icon.chevron-right class="mf-admin-group-chevron size-3" />
                    </summary>
                    <div class="mf-admin-subnav">
                      @include('layouts.app.sidebar-links', ['links' => $children])
                    </div>
                  </details>
                @else
                  <a
                    href="{{ $item['href'] }}"
                    @if($productionSidebar) aria-label="{{ $item['label'] }}" title="{{ $item['label'] }}" @endif
                    @if(empty($item['standalone_app'])) wire:navigate @endif
                    data-flux-sidebar-item
                    @if(! empty($item['current'])) data-current="data-current" aria-current="page" @endif
                    class="mf-transition mf-nav-item {{ ! empty($item['current']) ? 'mf-active-pill' : '' }}"
                  >
                      <span class="mf-nav-item-copy">
                        <span class="mf-leaf-icon-badge" aria-hidden="true">
                          <flux:icon :icon="(string) ($item['icon'] ?? 'squares-2x2')" class="size-3.5" />
                      </span>
                      <span class="mf-nav-label">{{ $item['label'] }}</span>
                    </span>
                  </a>
                @endif
              </div>
            @endforeach
            @unless($productionSidebar)
            <div class="mf-sidebar-entry" data-sidebar-key="wiki-sections">
              @if(! $isLandlordShell || $wikiSectionItems !== [])
              <details class="mf-admin-group" data-sidebar-group-key="wiki-sections" {{ $wikiSectionsActive ? 'open' : '' }}>
                <summary class="mf-admin-group-summary {{ $wikiSectionsActive ? 'is-current-group' : '' }}">
                  <span class="mf-admin-group-main">
                    <span class="mf-leaf-icon-badge" aria-hidden="true">
                      <flux:icon icon="book-open-text" class="size-3.5" />
                    </span>
                    <span class="mf-nav-label">Workspace Guide</span>
                  </span>
                  <flux:icon.chevron-right class="mf-admin-group-chevron size-3" />
                </summary>
                <div class="mf-admin-subnav">
                  @foreach($wikiSectionItems as $wikiSection)
                    <a
                      href="{{ $wikiSection['href'] }}"
                      wire:navigate
                      data-sidebar-child-key="{{ $wikiSection['key'] ?? 'wiki-section' }}"
                      class="mf-admin-subnav-link {{ $wikiSection['current'] ? 'mf-admin-subnav-link-active' : '' }}"
                      @if($wikiSection['current']) aria-current="page" @endif
                    >
                      <flux:icon :icon="(string) ($wikiSection['icon'] ?? 'book-open-text')" class="mf-admin-subnav-icon size-3.5" aria-hidden="true" />
                      <span>{{ $wikiSection['label'] }}</span>
                    </a>
                  @endforeach
                </div>
              </details>
              @endif
            </div>
            @endunless
          </div>
        </flux:sidebar.group>
      </flux:sidebar.nav>

      @if($workspaceDirectory && $workspaceShortcuts->isNotEmpty() && $isLandlordShell)
        <nav class="eb-rail-shortcuts" aria-label="Workspace shortcuts">
          @foreach($workspaceShortcuts->groupBy('group') as $group => $shortcuts)
            <h3>{{ $group }}</h3>
            @foreach($shortcuts as $shortcut)
              <a href="{{ $shortcut['href'] }}">
                <img width="26" height="26" alt="" loading="lazy" src="{{ asset($shortcut['photo']) }}">
                <span>{{ $shortcut['label'] }}</span>
              </a>
            @endforeach
          @endforeach
        </nav>
      @endif
      <flux:spacer />

      @auth
        <div class="mf-transition mf-sidebar-footer">
          <x-desktop-user-menu class="block" position="top" :name="$footerUserName" :email="auth()->user()->email" :console-switches="$consoleSwitches->all()" :current-console="$navigationShell['current_console'] ?? null" />
        </div>
      @endauth
    </div>
  </flux:sidebar>

  {{-- Right side --}}
  <div class="flex-1 min-w-0 flex flex-col">

    @if($workspaceDirectory)
      <x-workspace-picker placement="mobile" :directory="$workspaceDirectory['href']" :shortcuts="$workspaceShortcuts" />
    @endif
    {{-- Main content --}}
    <main id="app-main" tabindex="-1" class="mf-app-main flex-1 min-w-0 overflow-y-auto">
      @if(is_array($accessLaneBanner))
        <div
          class="mx-auto mb-4 max-w-[1180px] rounded-2xl border px-4 py-3 text-sm {{ $accessLaneBanner['classes'] }}"
          data-access-lane-banner="{{ $accountMode }}"
        >
          <div class="font-semibold">{{ $accessLaneBanner['label'] }}</div>
          <div class="mt-1 text-xs opacity-80">{{ $accessLaneBanner['copy'] }}</div>
        </div>
      @endif

      @if($employeePreview)
        <div class="mx-auto mb-4 max-w-[1180px] rounded-2xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-950">
          <div class="font-semibold">Employee view</div>
          <div class="mt-1 text-xs">This is a read-only visual preview. Your administrator permissions and the workspace data have not changed.</div>
        </div>
      @endif

      @if($showDataTools && $unresolvedExceptions > 0)
        <div class="mf-announcement mx-auto mb-4 max-w-[1180px] rounded-2xl border px-4 py-3 text-sm">
          <div class="flex flex-col gap-2 md:flex-row md:items-center md:justify-between">
            <div>
              <span class="font-semibold">Import Attention</span> ·
              {{ number_format($unresolvedExceptions) }} unmapped line {{ $unresolvedExceptions === 1 ? 'item needs' : 'items need' }} review across imports.
              @if($latestRun)
                <span class="mf-announcement-subtle ml-2">Latest import #{{ $latestRun->id }} ({{ $latestRun->store_key ?? 'store' }})</span>
              @endif
            </div>
            <div class="flex items-center gap-2">
              <a href="{{ route('admin.mapping-exceptions') }}"
                 class="mf-announcement-btn inline-flex items-center rounded-full border px-3 py-1.5 text-xs font-semibold">
                Review unmapped items
              </a>
              <a href="{{ route('admin.import-runs') }}"
                 class="mf-announcement-btn mf-announcement-btn-muted inline-flex items-center rounded-full border px-3 py-1.5 text-xs font-semibold">
                Import Runs
              </a>
            </div>
          </div>
        </div>
      @endif
      <div class="mf-shell-content mx-auto text-[var(--fb-text)]"
           @if(request()->routeIs('workflows.*', 'workspace-settings.*', '*.settings', '*.settings.*', 'profile.edit', 'user-password.edit', 'two-factor.show', 'appearance.edit')) data-workspace-page @endif>
        <div class="eb-workspace-content">
        @if(session('personal_setup_saved'))<p role="status" class="fb-state fb-state--success mb-4 px-4 py-3">{{ session('personal_setup_saved') }}</p>@endif
        {{ $slot }}
        </div>
      </div>
    </main>

  </div>
</div>

<div id="mf-toast" role="status" aria-live="polite" class="pointer-events-none fixed left-1/2 top-5 z-50 hidden w-[min(92vw,48rem)] -translate-x-1/2 rounded-2xl border border-zinc-200 bg-white/95 px-5 py-4 text-base font-semibold text-zinc-950 shadow-2xl"></div>
<x-app-command-palette
  :search-endpoint="$commandSearchEndpoint"
  :placeholder="$commandPlaceholder"
  :context-label="$workspaceLabel"
  :description="$commandSearchDescription"
/>
@if(!$isLandlordShell && $activeTenant instanceof \App\Models\Tenant && $user && app(\App\Services\AiBranch\AiAssistantAccess::class)->allows($activeTenant, $user))
  <x-app-ai-assistant :tenant="$activeTenant" />
@endif
<script>
  (function () {
    let timeoutId;
    function showToast(detail) {
      const el = document.getElementById('mf-toast');
      if (!el) return;
      const payload = detail && typeof detail === 'object' && detail[0] && typeof detail[0] === 'object'
        ? detail[0]
        : detail;
      const message = payload && payload.message ? payload.message : 'Saved.';
      const style = payload && (payload.style || payload.type) ? (payload.style || payload.type) : 'success';
      el.dataset.tone = style;
      el.classList.remove('hidden');
      el.textContent = message;
      clearTimeout(timeoutId);
      timeoutId = setTimeout(() => el.classList.add('hidden'), 6000);
    }
    window.addEventListener('toast', (e) => showToast(e.detail));
    @if(session()->has('toast'))
      window.addEventListener('DOMContentLoaded', () => {
        window.dispatchEvent(new CustomEvent('toast', {
          detail: @json(session('toast'))
        }));
      });
    @endif
  })();
</script>
<script>
  (function () {
    function syncSidebarToggle(toggle, sidebar) {
      if (!toggle || !sidebar) {
        return;
      }

      const collapsed = sidebar.hasAttribute('data-flux-sidebar-collapsed-desktop');
      toggle.setAttribute('aria-pressed', collapsed ? 'true' : 'false');
      toggle.setAttribute('aria-label', collapsed ? 'Expand sidebar' : 'Collapse sidebar');
      toggle.setAttribute('title', collapsed ? 'Expand sidebar' : 'Collapse sidebar');
    }

    function bindSidebarToggle() {
      const toggle = document.getElementById('mf-sidebar-collapse-toggle');
      const sidebar = document.getElementById('app-sidebar');

      if (!sidebar) {
        return;
      }

      syncSidebarToggle(toggle, sidebar);

      const menu = sidebar.querySelector('[data-production-sidebar]');
      if (menu && !menu.dataset.bound) {
        menu.dataset.bound = '1';
        const reveal = (row) => {
          if (!row || !row.getClientRects().length) return;
          const bounds = sidebar.getBoundingClientRect();
          const target = row.getBoundingClientRect();
          if (target.top < bounds.top || target.bottom > bounds.bottom) {
            sidebar.scrollTop += target.top - bounds.top - sidebar.clientHeight / 3;
          }
        };
        requestAnimationFrame(() => reveal(menu.querySelector('[aria-current="page"]')));
        // Closing a long sibling can move the newly opened heading above the viewport.
        menu.addEventListener('toggle', (event) => {
          if (event.target.open) reveal(event.target.querySelector('summary'));
        }, true);
      }

      if (toggle) {
        if (toggle.dataset.mfBound !== '1') {
          toggle.dataset.mfBound = '1';
          toggle.addEventListener('click', () => {
            document.dispatchEvent(new CustomEvent('flux-sidebar-toggle', { bubbles: true }));
            requestAnimationFrame(() => syncSidebarToggle(toggle, sidebar));
          });
        }
      }

      const registry = window;
      if (!registry.__mfSidebarCollapseObserverBound) {
        registry.__mfSidebarCollapseObserverBound = true;
        new MutationObserver(() => {
          syncSidebarToggle(document.getElementById('mf-sidebar-collapse-toggle'), document.getElementById('app-sidebar'));
        }).observe(sidebar, {
          attributes: true,
          attributeFilter: ['data-flux-sidebar-collapsed-desktop'],
        });
      }
    }

    bindSidebarToggle();
    document.addEventListener('livewire:navigated', bindSidebarToggle);
  })();
</script>
<script>
  (function () {
    function scrollTop() {
      const main = document.getElementById('app-main');
      const doScroll = () => {
        // A phone can focus an invalid input before Livewire resets the
        // scroll position. Keep the field and its recovery message together.
        const invalid = main?.querySelector('[autofocus][aria-invalid="true"], [role="alert"][autofocus]');
        if (invalid?.getClientRects().length) {
          invalid.scrollIntoView({ block: 'center', behavior: 'instant' });
          return;
        }
        // Preserve native anchor navigation, including the ticket form below Bud on phones.
        if (window.location.hash && document.getElementById(window.location.hash.slice(1))) return;
        if (main) {
          main.scrollTop = 0;
        }
        window.scrollTo({ top: 0, left: 0, behavior: 'instant' in window ? 'instant' : 'auto' });
      };
      doScroll();
      requestAnimationFrame(doScroll);
      setTimeout(doScroll, 50);
    }
    document.addEventListener('livewire:navigated', scrollTop);
    document.addEventListener('livewire:navigation', scrollTop);
  })();
</script>

@fluxScripts
@livewireScripts
@livewireScriptConfig
@stack('scripts')
@php($invitationTenant = request()->attributes->get('current_tenant'))
@if(request()->routeIs('app.start', 'dashboard', 'marketing.overview', 'field-service.index', 'account-help.index', 'pouring.index', 'workspace.guide', 'client.projects.index', 'soccer.workspace', 'watershed.fellowship')
    || (request()->routeIs('workspace-settings.index') && $user && $invitationTenant instanceof \App\Models\Tenant && \App\Support\Auth\HomeRedirect::needsPersonalSetupLanding($user, $invitationTenant)))
    @if($invitationTenant instanceof \App\Models\Tenant && $user && !\App\Support\Auth\HomeRedirect::isPlatformOperator($user)
        && session('switched_workspace_id') !== $invitationTenant->id
        && data_get($invitationTenant->accessProfile?->metadata, 'self_service_offer') !== 'store'
        && app(\App\Services\Onboarding\WorkspaceSetupInvitation::class)->pending($invitationTenant, $user))
        @include('onboarding.partials.workspace-invitation', ['tenant' => $invitationTenant])
    @endif
@endif
</body>
</html>
