{{-- resources/views/livewire/shipping/orders.blade.php --}}
@php
  use Illuminate\Support\Carbon;
  use Carbon\CarbonPeriod;

  $pills = [
    'all' => 'All',
    'new' => 'New',
    'reviewed' => 'Reviewed',
    'submitted_to_pouring' => 'Submitted',
    'pouring' => 'Pouring',
    'brought_down' => 'Brought Down',
    'verified' => 'Verified',
    'complete' => 'Complete',
  ];

  $channels = [
    'all' => 'All',
    'wholesale' => 'Wholesale',
    'retail' => 'Retail',
    'event' => 'Event',
  ];

  $sources = [
    'all' => 'All',
    'shopify_retail' => 'Retail Shopify',
    'shopify_wholesale' => 'Wholesale Shopify',
    'manual' => 'Manual',
  ];

  $views = [
    'table' => ['label' => 'Table', 'icon' => '▦'],
    'list' => ['label' => 'List', 'icon' => '≡'],
    'timeline' => ['label' => 'Calendar', 'icon' => '🗓'],
    'gantt' => ['label' => 'Gantt', 'icon' => '▤'],
  ];

  // Blue-forward palette helpers
  $cardBg     = 'linear-gradient(180deg, rgba(96,165,250,.14), rgba(255,255,255,.02))';
  $cardBgOpen = 'linear-gradient(180deg, rgba(96,165,250,.22), rgba(255,255,255,.04))';

  $fmtDate = function ($date) {
    if (blank($date)) return '—';
    try { return Carbon::parse($date)->format('M j, Y'); }
    catch (\Throwable $e) { return (string) $date; }
  };

  $fmtStatus = function ($status) {
    return $status ? ucwords(str_replace('_', ' ', $status)) : '—';
  };

  $typeBadge = function ($type) {
    $type = strtolower((string) $type);
    return match ($type) {
      'wholesale' => 'border-amber-300/35 bg-amber-100 text-amber-900',
      'event', 'market' => 'border-purple-300/35 bg-purple-400/20 text-purple-50',
      default => 'border-sky-300/35 bg-sky-100 text-sky-900',
    };
  };

  $typeAccent = function ($type) {
    $type = strtolower((string) $type);
    return match ($type) {
      'wholesale' => 'border-amber-300/30 bg-amber-100',
      'event', 'market' => 'border-purple-300/30 bg-purple-500/10',
      default => 'border-sky-300/30 bg-sky-100',
    };
  };

  // TIMELINE GRID (Month view)
  $month = ($timelineMonth instanceof Carbon)
    ? $timelineMonth->copy()
    : now()->startOfMonth();

  $timelineOrders = $timelineOrders ?? collect();

  $startOfGrid = $month->copy()->startOfMonth()->startOfWeek(); // Sunday start
  $endOfGrid   = $month->copy()->endOfMonth()->endOfWeek();     // Saturday end
  $gridDays    = CarbonPeriod::create($startOfGrid, $endOfGrid);

  $byDay = $timelineOrders->groupBy(function ($o) {
    try {
      $effective = $o->effective_ship_by_at ?? $o->ship_by_at ?? null;
      if (blank($effective)) return '__none__';
      return Carbon::parse($effective)->toDateString();
    } catch (\Throwable $e) {
      return '__none__';
    }
  });

  $daysOfWeek = ['Sun','Mon','Tue','Wed','Thu','Fri','Sat'];

  // Permissions placeholder
  $canEditOrders = true;
  $orderDeskUrl = static fn ($row) =>
    in_array((int) $row->tenant_id, $orderDeskTenantIds ?? [], true)
    && in_array($row->source, ['shopify_retail', 'shopify_wholesale', 'shopify'], true)
    && filled($row->shopify_order_id)
      ? route('operations-orders.show', ['source' => 'shopify', 'order' => $row->id, 'tenant' => $row->tenant_id]) : null;

  // safe defaults (helps prevent "undefined" noise in blade)
  $lineDirty   = $lineDirty   ?? [];
  $lineOrder   = $lineOrder   ?? [];
  $orderNotice = $orderNotice ?? [];

  // Optional: if you pass $wicks from Livewire later, Blade won't complain
  $wicks = $wicks ?? [];
@endphp

<div class="min-h-[calc(100vh-4rem)] min-w-0" x-data
     @shipping-order-opened.window="$nextTick(() => document.getElementById('queue-detail-' + $event.detail.orderId)?.focus())"
     @line-added.window="$nextTick(() => { const input = document.getElementById('new-line-scent-' + $event.detail.orderId); if (input) { input.focus(); input.select(); } })">
<style>
  .mf-queue-lookup { max-width: 58rem; color: #233b30; }
  .mf-queue-lookup label { display:block; margin-bottom:5px; color:#284638; font-weight:650; font-size:14px; }
  .mf-queue-field { position:relative; display:flex; align-items:center; }
  .mf-queue-field svg,.mf-queue-field kbd { position:absolute; pointer-events:none; }
  .mf-queue-field svg { left:13px; color:#54705c; }
  .mf-queue-field kbd { right:12px; font-size:12px; border:1px solid #bac7b9; border-radius:4px; padding:0 5px; color:#475e4c; }
  .mf-queue-field input { width:100%; min-height:45px; background:#f8f9f3; border:1px solid #a7b8a8; border-radius:8px; padding:8px 38px; color:#233b30; font-size:16px; }
  .mf-queue-field #shipping-queue-search { padding-inline:38px !important; }
  .mf-queue-field input:focus-visible,.mf-queue-results :is(a,button):focus-visible { outline:3px solid #8b622e; outline-offset:1px; }
  .mf-queue-hint { margin:8px 0 4px; font-size:13px; color:#4b6052; }
  .mf-queue-results { margin:0; padding:0; list-style:none; border-top:1px solid #d9dfd3; }
  .mf-queue-results :is(a,button) { display:flex; align-items:center; justify-content:space-between; gap:8px; width:100%; min-height:44px; padding:5px 8px; border-bottom:1px solid #d9dfd3; text-align:left; color:#243f31; }
  .mf-queue-results :is(a,button):hover,.mf-queue-results :is(a,button):focus-visible { background:#edf2e8; }
  .mf-queue-identity { min-width:0; display:flex; align-items:baseline; gap:9px; font-size:14px; }
  .mf-queue-identity > span { color:#4e5f52; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
  .mf-queue-identity strong { overflow-wrap:anywhere; }
  .mf-queue-action { flex:none; font-size:12px; font-weight:650; }
  @media(max-width:640px) { .mf-queue-identity { display:grid; gap:0; } .mf-queue-identity > span { font-size:12px; } }
  .mf-orders-banner { display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; min-height:86px; padding:13px clamp(14px,3vw,28px); border-bottom:1px solid #c3cdb9; color:#203e33; background-color:#f4f1e2; background-size:cover; background-position:center 50%; }
  .mf-orders-banner h1 { font:550 clamp(27px,3.4vw,40px)/1 "Iowan Old Style", Georgia,serif; letter-spacing:-.045em; }
  .mf-orders-banner p { margin-top:4px; font-size:13px; color:#415648; }
  .mf-orders-nav { display:flex; gap:7px; flex-wrap:wrap; }
  .mf-orders-nav a { display:inline-flex; align-items:center; min-height:38px; padding:6px 11px; font-size:13px; font-weight:650; text-decoration:none; color:#203e33; background:#fbf9ed; border:1px solid #b2bea8; border-radius:6px; }
  .mf-orders-nav .mf-create { background:#224739; color:#fffef5; border-color:#224739; }
  .mf-orders-nav a:focus-visible { outline:3px solid #a16931; outline-offset:2px; }
  @media(max-width:767px) {
    .mf-orders-banner { gap:7px; padding:11px 13px; min-height:68px; }
    .mf-orders-nav a { min-height:34px; padding:5px 9px; font-size:12px; }
    .mf-orders-filter-grid { grid-template-columns:repeat(3,minmax(0,1fr))!important; gap:5px!important; }
    .mf-orders-filter-grid select { padding-inline:4px; }
  }
  .mf-shipping-table-wrap {
    overflow-x: auto;
    overflow-y: hidden;
    -webkit-overflow-scrolling: touch;
    overscroll-behavior-x: contain;
  }
  .mf-shipping-table {
    width: 100%;
    min-width: 1280px;
    table-layout: fixed;
    border-collapse: separate;
    border-spacing: 0;
  }
  .mf-shipping-table thead th {
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    vertical-align: middle;
  }
  .mf-shipping-table tbody td {
    vertical-align: middle;
  }
  .mf-shipping-table .mf-row-main > td {
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    height: 52px;
  }
  .mf-shipping-table .mf-row-main > td.mf-cell-wrap {
    white-space: normal;
    overflow: visible;
    text-overflow: clip;
    height: auto;
  }
  .mf-shipping-table .mf-cell-clip {
    display: block;
    min-width: 0;
    max-width: 100%;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }
  .mf-shipping-view-tabs {
    position: relative;
    z-index: 2;
    isolation: isolate;
    pointer-events: auto;
  }
  .mf-shipping-view-tab {
    position: relative;
    z-index: 1;
    pointer-events: auto;
  }
  .mf-sort-btn {
    display: inline-flex;
    align-items: center;
    gap: .35rem;
    min-width: 0;
    max-width: 100%;
    color: inherit;
    white-space: nowrap;
  }
  .mf-sort-btn-label {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }
  .mf-sort-btn-icon {
    width: .85rem;
    text-align: center;
    opacity: .7;
    font-size: .75rem;
    line-height: 1;
  }
  .mf-sort-btn[data-active="true"] .mf-sort-btn-icon {
    opacity: 1;
  }
  .mf-sort-btn[data-active="true"] .mf-sort-btn-label {
    color: rgba(255,255,255,.95);
    text-decoration: underline;
    text-decoration-color: rgba(52,211,153,.4);
    text-underline-offset: 3px;
  }
  .mf-sort-btn:hover .mf-sort-btn-label {
    color: rgba(255,255,255,.9);
  }
</style>


  <div class="space-y-4 sm:space-y-6 min-w-0">

    {{-- TOP TOOLBAR --}}
    <section class="{{ trim($search) === '' ? 'lg:sticky lg:top-4' : '' }} z-30 min-w-0">
      <div
        class="rounded-xl border border-emerald-500/15 bg-white
               shadow-[0_18px_60px_-40px_rgba(0,0,0,1)] overflow-hidden min-w-0"
      >
        <header class="mf-orders-banner" style="background-image:linear-gradient(90deg,rgba(250,247,232,.98),rgba(250,247,232,.83) 36%,rgba(250,247,232,.1) 86%),url('{{ asset('images/operations-display/mountains.webp') }}')">
          <div><h1>Shipping orders</h1><p>{{ $orders->total() }} {{ $orders->total() === 1 ? 'order' : 'orders' }}</p></div>
          <nav class="mf-orders-nav" aria-label="Shipping orders navigation">
            <a href="{{ route('retail.plan') }}">Retail pour list</a>
            @if($nativeOrdersUrl ?? null)<a href="{{ $nativeOrdersUrl }}">Website orders</a>@endif
            @if($shopifyDraftUrl ?? null)<a class="mf-create" href="{{ $shopifyDraftUrl }}" target="_blank" rel="noopener noreferrer">Create Shopify draft</a>@endif
            @if($createNativeUrl ?? null)<a class="mf-create" href="{{ $createNativeUrl }}">Create website draft</a>@endif
          </nav>
        </header>
        <div class="p-3 sm:p-4">
          <div class="space-y-4 min-w-0">
            @include('livewire.shipping.order-search')

            <div class="flex min-w-0 flex-wrap items-center justify-between gap-2">
              <div class="mf-shipping-view-tabs flex max-w-full overflow-x-auto rounded-2xl border border-emerald-400/20 bg-emerald-50 p-1">
                @foreach($views as $key => $meta)
                  @php $active = (($view ?? 'list') === $key); @endphp
                  @php
                    $tabHref = request()->fullUrlWithQuery([
                      'view' => $key,
                      'page' => 1,
                    ]);
                  @endphp
                  <a href="{{ $tabHref }}"
                    wire:click.prevent="setViewMode('{{ $key }}')"
                    class="mf-shipping-view-tab h-9 px-4 rounded-2xl text-xs font-semibold transition inline-flex items-center gap-2
                      {{ $active ? 'bg-emerald-400/25 text-emerald-900' : 'text-zinc-600 hover:bg-emerald-100' }}">
                    <span class="{{ $key === 'timeline' ? 'text-zinc-500' : 'text-zinc-600' }}">{{ $meta['icon'] }}</span>
                    <span>{{ $meta['label'] }}</span>
                  </a>
                @endforeach
              </div>

              <div class="flex items-center gap-2">
                <button type="button" wire:click="expandAll" class="h-9 px-3 rounded-xl text-xs border border-emerald-400/20 bg-emerald-100 text-zinc-700">Expand</button>
                <button type="button" wire:click="collapseAll" class="h-9 px-3 rounded-xl text-xs border border-emerald-400/20 bg-emerald-100 text-zinc-700">Collapse</button>
              </div>
            </div>

            {{-- Row C: Filters + active chips --}}
            <div class="grid grid-cols-1 xl:grid-cols-12 gap-3 items-start min-w-0">
              <div class="mf-orders-filter-grid lg:col-span-7 grid grid-cols-1 md:grid-cols-3 gap-3">
                <div>
                  <label class="block text-[11px] uppercase tracking-[0.2em] text-zinc-500 mb-2">Status</label>
                  <select wire:model.live="status"
                    class="h-10 w-full rounded-2xl border border-emerald-400/15 bg-emerald-50 px-3 text-zinc-900">
                    @foreach($pills as $key => $label)
                      <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                  </select>
                </div>
                <div>
                  <label class="block text-[11px] uppercase tracking-[0.2em] text-zinc-500 mb-2">Channel</label>
                  <select wire:model.live="channel"
                    class="h-10 w-full rounded-2xl border border-emerald-400/15 bg-emerald-50 px-3 text-zinc-900">
                    @foreach($channels as $key => $label)
                      <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                  </select>
                </div>
                <div>
                  <label class="block text-[11px] uppercase tracking-[0.2em] text-zinc-500 mb-2">Source</label>
                  <select wire:model.live="source"
                    class="h-10 w-full rounded-2xl border border-emerald-400/15 bg-emerald-50 px-3 text-zinc-900">
                    @foreach($sources as $key => $label)
                      <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                  </select>
                </div>
              </div>

              <div class="lg:col-span-5 min-w-0">
                <div class="flex flex-wrap items-center gap-2 min-w-0">
                  @if(($status ?? 'all') !== 'all')
                    <button type="button" wire:click="$set('status','all')"
                      class="h-8 px-3 rounded-full text-xs border border-emerald-300/25 bg-emerald-100 text-emerald-900">
                      Status: {{ $pills[$status] ?? ucfirst($status) }} ✕
                    </button>
                  @endif
                  @if(($channel ?? 'all') !== 'all')
                    <button type="button" wire:click="$set('channel','all')"
                      class="h-8 px-3 rounded-full text-xs border border-emerald-300/25 bg-emerald-100 text-emerald-900">
                      Channel: {{ ucfirst($channel) }} ✕
                    </button>
                  @endif
                  @if(($source ?? 'all') !== 'all')
                    <button type="button" wire:click="$set('source','all')"
                      class="h-8 px-3 rounded-full text-xs border border-emerald-300/25 bg-emerald-100 text-emerald-900">
                      Source: {{ $sources[$source] ?? ucfirst($source) }} ✕
                    </button>
                  @endif
                  @if(($search ?? '') !== '')
                    <button type="button" wire:click="$set('search','')"
                      class="h-8 px-3 rounded-full text-xs border border-emerald-300/25 bg-emerald-100 text-emerald-900">
                      Search: "{{ \Illuminate\Support\Str::limit($search, 20) }}" ✕
                    </button>
                  @endif

                  @if(($status ?? 'all') !== 'all' || ($channel ?? 'all') !== 'all' || ($source ?? 'all') !== 'all' || ($search ?? '') !== '')
                    <button type="button" wire:click="clearFilters"
                      class="h-8 px-3 rounded-full text-xs border border-zinc-200 bg-zinc-50 text-zinc-600 hover:bg-zinc-100 transition">
                      Clear filters
                    </button>
                  @endif
                </div>

                @if(($view ?? 'list') === 'timeline')
                  <div class="mt-3 flex flex-wrap items-center gap-2">
                    <button type="button" wire:click="timelinePrevMonth"
                      class="h-9 px-3 rounded-xl text-xs border border-emerald-400/20 bg-emerald-100 hover:bg-emerald-100 text-zinc-700 transition"
                      title="Previous month">←</button>
                    <button type="button" wire:click="timelineToday"
                      class="h-9 px-3 rounded-xl text-xs border border-emerald-400/20 bg-emerald-100 hover:bg-emerald-100 text-zinc-700 transition"
                      title="Jump to current month">Today</button>
                    <button type="button" wire:click="timelineNextMonth"
                      class="h-9 px-3 rounded-xl text-xs border border-emerald-400/20 bg-emerald-100 hover:bg-emerald-100 text-zinc-700 transition"
                      title="Next month">→</button>
                    <div class="ml-2 text-xs text-zinc-500">
                      <span class="text-zinc-800 font-semibold">{{ $month->format('F Y') }}</span>
                    </div>
                  </div>
                @endif
              </div>
            </div>
          </div>
        </div>
      </div>
    </section>

    {{-- CONTENT --}}
    <main>

      {{-- LIST VIEW (unchanged, display only) --}}
      @if(($view ?? 'list') === 'list')
        <div class="space-y-4">
          @forelse($orders as $order)
            @php
              $isOpen = $expanded[$order->id] ?? false;

              $rail = match($order->status) {
                'new' => 'linear-gradient(180deg, rgba(147,197,253,1), rgba(59,130,246,.25), rgba(0,0,0,0))',
                'reviewed' => 'linear-gradient(180deg, rgba(56,189,248,1), rgba(56,189,248,.22), rgba(0,0,0,0))',
                'submitted_to_pouring' => 'linear-gradient(180deg, rgba(99,102,241,1), rgba(59,130,246,.22), rgba(0,0,0,0))',
                'pouring' => 'linear-gradient(180deg, rgba(59,130,246,1), rgba(14,165,233,.22), rgba(0,0,0,0))',
                'brought_down' => 'linear-gradient(180deg, rgba(56,189,248,1), rgba(59,130,246,.18), rgba(0,0,0,0))',
                'verified' => 'linear-gradient(180deg, rgba(96,165,250,1), rgba(59,130,246,.20), rgba(0,0,0,0))',
                'complete' => 'linear-gradient(180deg, rgba(186,230,253,1), rgba(59,130,246,.14), rgba(0,0,0,0))',
                default => 'linear-gradient(180deg, rgba(147,197,253,.8), rgba(59,130,246,.12), rgba(0,0,0,0))',
              };

              $surface = $isOpen ? $cardBgOpen : $cardBg;
              $shadow  = $isOpen ? '0 22px 60px -40px rgba(0,0,0,1)' : '0 14px 46px -38px rgba(0,0,0,.95)';

              $lines = $order->lines ?? collect();

              $orderNumber = $order->order_number ?? '—';
              $type        = $order->order_type ?? $order->channel ?? 'retail';
              $label       = $order->display_name ?? $order->order_label ?? $order->container_name ?? $order->customer_name ?? '—';
              $customer    = $order->customer_name ?? $order->display_name ?? '—';
              $due         = $fmtDate($order->due_at ?? null);
              $shipBy      = $fmtDate($order->ship_by_at ?? null);

              $linesCount  = $lines->count();
              $qtyTotal    = $lines->sum(fn ($l) => (int)(($l->ordered_qty ?? $l->quantity) ?? 0));
              $statusLabel = $fmtStatus($order->status ?? null);
            @endphp

            <div style="background: {{ $surface }}; box-shadow: {{ $shadow }};"
                 class="group relative rounded-3xl overflow-hidden transition">
              <div class="absolute inset-0 rounded-3xl border border-emerald-500/14 pointer-events-none"></div>
              <div class="absolute -inset-8 bg-emerald-50 blur-3xl pointer-events-none"></div>
              <div style="background: {{ $rail }};" class="absolute left-0 top-4 bottom-4 w-[6px] rounded-full opacity-95"></div>

              <button type="button" id="queue-detail-{{ $order->id }}" wire:click="toggle({{ $order->id }})"
                      class="relative w-full px-6 py-5 text-left hover:bg-emerald-50 transition">
                <div class="flex items-start justify-between gap-4">
                  <div class="min-w-0 pl-1">
                    <div class="min-w-0 flex items-center gap-2">
                      <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] border {{ $typeBadge($type) }}">
                        {{ ucfirst($type) }}
                      </span>
                      <div class="font-semibold text-zinc-950/95 truncate">{{ $label }}</div>
                      <span class="text-zinc-500">·</span>
                      <div class="text-zinc-700 truncate">{{ $customer }}</div>
                    </div>
                    @include('partials.manual-custom-labels', ['order' => $order])

                    <div class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-zinc-500">
                      <span class="text-emerald-800">{{ $orderNumber }}</span>
                      <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] border border-zinc-200 bg-zinc-50 text-zinc-500">
                        Source: {{ $order->source ? str_replace('_', ' ', ucfirst($order->source)) : 'manual' }}
                      </span>
                      <span class="inline-flex items-center gap-1"><span class="text-zinc-500">•</span><span>{{ $linesCount }} lines</span></span>
                      <span class="inline-flex items-center gap-1"><span class="text-zinc-500">•</span><span>{{ $qtyTotal }} qty</span></span>
                      <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] border border-zinc-200 bg-zinc-50 text-zinc-600">
                        {{ $statusLabel }}
                      </span>
                      @if(($order->open_mapping_exceptions_count ?? 0) > 0)
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] border border-amber-300/35 bg-amber-100 text-amber-900">
                          Blocked: needs mapping
                        </span>
                        <a href="{{ route('admin.mapping-exceptions') }}" class="text-[11px] text-emerald-800 hover:text-emerald-900 underline">
                          Fix mappings
                        </a>
                      @endif
                    </div>
                  </div>

                  <div class="flex items-center gap-3 shrink-0">
                    <div class="text-sm text-zinc-500">
                      Ship By: <span class="text-zinc-600">{{ $shipBy }}</span>
                    </div>

                    <div class="text-xs px-3 py-1.5 rounded-full border
                      {{ $isOpen ? 'border-emerald-300/30 bg-emerald-100 text-emerald-900' : 'border-emerald-400/15 bg-emerald-100 text-zinc-600' }}">
                      {{ $isOpen ? 'Open' : 'Closed' }}
                    </div>

                    <div class="text-emerald-800 group-hover:text-emerald-800 transition">
                      <span class="inline-block transition-transform duration-300 {{ $isOpen ? 'rotate-90' : '' }}">▸</span>
                    </div>
                  </div>
                </div>
              </button>

              @if($packingUrl = $orderDeskUrl($order))
                <a href="{{ $packingUrl }}" class="relative mx-6 mb-3 inline-block text-sm font-semibold text-emerald-800 underline">Packing &amp; shipping</a>
              @endif
              <div
                class="relative overflow-hidden transition-all duration-300 ease-out"
                style="max-height: {{ $isOpen ? '1600px' : '0px' }}; opacity: {{ $isOpen ? '1' : '0' }}; transform: {{ $isOpen ? 'translateY(0)' : 'translateY(-6px)' }};"
                aria-hidden="{{ $isOpen ? 'false' : 'true' }}"
              >
                <div class="px-6 pb-6 pt-4 {{ $isOpen ? '' : 'pointer-events-none' }}">
                  @if($lines->isEmpty())
                    <div class="rounded-2xl border border-emerald-400/12 bg-emerald-50 p-3 text-sm text-zinc-600">
                      No line items.
                    </div>
                  @else
                    <div class="rounded-2xl border border-emerald-400/12 bg-emerald-50 overflow-hidden">
                      <div class="flex items-center justify-between px-4 py-2 text-xs text-zinc-500 border-b border-emerald-400/10">
                        <div>Line items</div>
                        <div class="text-zinc-500">{{ $lines->count() }} items · Total qty {{ $lines->sum(fn ($l) => (int)(($l->ordered_qty ?? $l->quantity) ?? 0))}}</div>
                      </div>

                      <div class="divide-y divide-emerald-400/10">
                        @foreach($lines as $line)
                        @php
                          $title   = $line->raw_title ?? $line->product_title ?? $line->title ?? $line->name ?? $line->scent_name ?? 'Item';
                          $sizeLabel = $line->size?->label
                            ?? $line->size?->code
                            ?? $line->size_code
                            ?? null;
                          $variant = $line->raw_variant ?? $line->variant_title ?? $line->variant_name ?? $line->size ?? $line->sku ?? null;

                          // show ordered_qty if present; fallback to legacy quantity
                          $qty = (int) (($line->ordered_qty ?? $line->quantity) ?? 0);

                          $pour = $line->pour_status ?? null;
                          $img = $line->image_url ?? $line->image ?? $line->image_src ?? null;
                        @endphp

                          <div class="px-4 py-2">
                            <div class="flex items-start gap-3">
                              <div class="shrink-0">
                                @if($img)
                                  <img src="{{ $img }}" alt=""
                                       class="h-10 w-10 rounded-lg object-cover border border-zinc-200 bg-zinc-50"
                                       loading="lazy" />
                                @else
                                  <div class="h-10 w-10 rounded-lg border border-zinc-200 bg-zinc-50 flex items-center justify-center text-zinc-500 text-[10px]">—</div>
                                @endif
                              </div>

                              <div class="min-w-0 flex-1">
                                <div class="min-w-0 flex flex-wrap items-center gap-1.5 text-sm leading-tight">
                                  <span class="font-semibold text-zinc-900 truncate">{{ $title }}</span>

                                  @if($sizeLabel)
                                    <span class="text-zinc-500">·</span>
                                    <span class="text-zinc-500 truncate">{{ $sizeLabel }}</span>
                                  @elseif($variant)
                                    <span class="text-zinc-500">·</span>
                                    <span class="text-zinc-500 truncate">{{ $variant }}</span>
                                  @endif

                                  <span class="text-zinc-500">·</span>

                                  <span class="inline-flex items-center gap-1 text-zinc-600 shrink-0">
                                    <span class="text-zinc-500">×</span>
                                    <span class="px-2 py-0.5 rounded-full text-[11px] border border-zinc-200 bg-zinc-50 text-zinc-700">{{ $qty }}</span>
                                  </span>

                                  @if($pour)
                                    <span class="text-zinc-500">·</span>
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] border border-emerald-300/20 bg-emerald-100 text-emerald-800 shrink-0">
                                      {{ $pour }}
                                    </span>
                                  @endif
                                </div>
                              </div>
                            </div>
                          </div>
                        @endforeach
                      </div>

                      <div class="flex items-center justify-between px-4 py-2 text-xs text-zinc-500 border-t border-emerald-400/10">
                        <div>{{ $lines->count() }} items</div>
                        <div>Total qty: <span class="text-zinc-700 font-semibold">{{ $lines->sum(fn ($l) => (int)(($l->ordered_qty ?? $l->quantity) ?? 0))}}</span></div>
                      </div>
                    </div>
                  @endif
                </div>
              </div>
            </div>
          @empty
            <div class="rounded-3xl border border-emerald-500/15 bg-emerald-50 p-10 text-center">
              <div class="text-zinc-950 font-medium">No orders found</div>
              <div class="text-zinc-500 text-sm mt-1">Try adjusting filters or search.</div>
            </div>
          @endforelse

          <div class="pt-4">{{ $orders->links() }}</div>
        </div>
      @endif

      {{-- TABLE VIEW (fixed + clean) --}}
      @if(($view ?? 'list') === 'table')
        @php
          $sortState = [
            'key' => (string) ($sort ?? 'ship_by_at'),
            'dir' => strtolower((string) ($dir ?? 'asc')) === 'desc' ? 'desc' : 'asc',
          ];
        @endphp
        <div class="rounded-3xl border border-emerald-500/15 bg-emerald-50 overflow-hidden">
          <div class="px-4 py-3 border-b border-emerald-400/10 flex items-center justify-between">
            <div class="text-sm font-semibold text-zinc-900">Table View</div>
            <div class="text-xs text-zinc-500">Shipping-room spreadsheet mode.</div>
          </div>

          <div class="mf-shipping-table-wrap">
            <table class="text-sm mf-table mf-shipping-table">
              <colgroup>
                <col style="width: 120px;">
                <col style="width: 110px;">
                <col style="width: 220px;">
                <col style="width: 220px;">
                <col style="width: 130px;">
                <col style="width: 130px;">
                <col style="width: 190px;">
                <col style="width: 150px;">
                <col style="width: 72px;">
                <col style="width: 72px;">
                <col style="width: 118px;">
              </colgroup>
              <thead class="text-xs text-zinc-500 bg-zinc-50">
                <tr class="[&>th]:px-4 [&>th]:py-3 [&>th]:text-left [&>th]:font-medium">
                  @foreach([
                    ['key' => 'order_number', 'label' => 'Order', 'align' => 'left', 'title' => 'Order Number'],
                    ['key' => 'order_type', 'label' => 'Type', 'align' => 'left', 'title' => null],
                    ['key' => 'container', 'label' => 'Name', 'align' => 'left', 'title' => null],
                    ['key' => 'customer', 'label' => 'Customer', 'align' => 'left', 'title' => null],
                    ['key' => 'ship_by_at', 'label' => 'Ship By', 'align' => 'left', 'title' => 'Ship By Date'],
                    ['key' => 'due_at', 'label' => 'Bring Down', 'align' => 'left', 'title' => 'Bring Down Date'],
                    ['key' => 'status', 'label' => 'Status', 'align' => 'left', 'title' => null],
                    ['key' => 'source', 'label' => 'Source', 'align' => 'left', 'title' => null],
                    ['key' => 'lines_count', 'label' => 'Lines', 'align' => 'right', 'title' => 'Line Count'],
                    ['key' => 'qty_total', 'label' => 'Qty', 'align' => 'right', 'title' => 'Quantity'],
                  ] as $col)
                    @php
                      $isActiveSort = $sortState['key'] === $col['key'];
                      $sortIcon = $isActiveSort ? ($sortState['dir'] === 'asc' ? '↑' : '↓') : '↕';
                      $sortHref = request()->fullUrlWithQuery(
                        $isActiveSort && $sortState['dir'] === 'desc'
                          ? ['sort' => 'ship_by_at', 'dir' => 'asc', 'page' => 1]
                          : ['sort' => $col['key'], 'dir' => ($isActiveSort ? 'desc' : 'asc'), 'page' => 1]
                      );
                    @endphp
                    <th class="{{ $col['align'] === 'right' ? 'text-right' : '' }}" @if($col['title']) title="{{ $col['title'] }}" @endif>
                      <a
                        href="{{ $sortHref }}"
                        wire:click.prevent.stop="toggleSort('{{ $col['key'] }}')"
                        class="mf-sort-btn {{ $col['align'] === 'right' ? 'ml-auto justify-end' : '' }}"
                        data-active="{{ $isActiveSort ? 'true' : 'false' }}"
                        title="Sort by {{ $col['label'] }}"
                      >
                        <span class="mf-sort-btn-label">{{ $col['label'] }}</span>
                        <span class="mf-sort-btn-icon" aria-hidden="true">{{ $sortIcon }}</span>
                      </a>
                    </th>
                  @endforeach
                  <th class="text-right">Open</th>
                </tr>
              </thead>

              <tbody class="divide-y divide-emerald-400/10">
                @forelse($orders as $order)
                  @php
                    $lines = $order->lines ?? collect();
                    $isOpen = $expanded[$order->id] ?? false;
                    $isEditingOrder = ($orderEditing[$order->id] ?? false) === true;

                    // Count dirty lines for THIS order only
                    $dirtyForOrder = 0;
                    foreach (($lineDirty ?? []) as $lineId => $true) {
                      if (($lineOrder[$lineId] ?? null) === $order->id) $dirtyForOrder++;
                    }
                  @endphp

                  {{-- main row --}}
                  <tr
                    class="mf-row-main hover:bg-emerald-50 transition {{ $isEditingOrder ? '' : 'cursor-pointer' }}"
                    wire:key="order-row-{{ $order->id }}"
                    @if(!$isEditingOrder) wire:click="toggle({{ $order->id }})" @endif
                  >
                    <td class="px-4 py-3 text-emerald-800 whitespace-nowrap">
                      @if($packingUrl = $orderDeskUrl($order))
                        <a href="{{ $packingUrl }}" x-on:click.stop class="font-semibold underline" aria-label="Packing and shipping for order {{ $order->order_number }}">{{ $order->order_number ?? 'Open order' }}</a>
                      @else
                        {{ $order->order_number ?? '—' }}
                      @endif
                    </td>

                    <td class="px-4 py-3 text-zinc-700 whitespace-nowrap">
                      <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] border {{ $typeBadge($order->order_type ?? $order->channel ?? 'retail') }}">
                        {{ ucfirst($order->order_type ?? $order->channel ?? 'retail') }}
                      </span>
                    </td>

                    <td class="px-4 py-3 text-zinc-700" title="{{ $order->display_name ?? $order->order_label ?? $order->container_name ?? '—' }}">
                      <span class="mf-cell-clip">{{ $order->display_name ?? $order->order_label ?? $order->container_name ?? '—' }}</span>
                      @include('partials.manual-custom-labels', ['order' => $order])
                    </td>

                    <td class="px-4 py-3 text-zinc-700" title="{{ $order->customer_name ?? $order->display_name ?? '—' }}">
                      <span class="mf-cell-clip">{{ $order->customer_name ?? $order->display_name ?? '—' }}</span>
                    </td>

                    {{-- Ship By --}}
                    <td class="px-4 py-3 text-zinc-600 whitespace-nowrap">
                      @if($canEditOrders && $isEditingOrder)
                        <input
                          type="date"
                          class="w-[150px] rounded-xl border border-zinc-200 bg-zinc-50 px-2 py-1 text-zinc-900
                                 focus:outline-none focus:ring-2 focus:ring-emerald-400/20"
                          wire:model.defer="orderEdit.{{ $order->id }}.ship_by_at"
                        />
                        @error("orderEdit.$order->id.ship_by_at")
                          <div class="mt-1 text-[11px] text-red-400">{{ $message }}</div>
                        @enderror
                      @else
                        <button
                          type="button"
                          class="hover:underline decoration-emerald-300/40"
                          @if($canEditOrders) wire:click.stop="startEditing({{ $order->id }})" @endif
                        >
                          {{ $fmtDate($order->ship_by_at ?? null) }}
                        </button>
                      @endif
                    </td>

                    {{-- Bring Down --}}
                    <td class="px-4 py-3 text-zinc-600 whitespace-nowrap">
                      @if($canEditOrders && $isEditingOrder)
                        <input
                          type="date"
                          class="w-[150px] rounded-xl border border-zinc-200 bg-zinc-50 px-2 py-1 text-zinc-900
                                 focus:outline-none focus:ring-2 focus:ring-emerald-400/20"
                          wire:model.defer="orderEdit.{{ $order->id }}.due_at"
                        />
                        @error("orderEdit.$order->id.due_at")
                          <div class="mt-1 text-[11px] text-red-400">{{ $message }}</div>
                        @enderror
                      @else
                        <button
                          type="button"
                          class="hover:underline decoration-emerald-300/40"
                          @if($canEditOrders) wire:click.stop="startEditing({{ $order->id }})" @endif
                        >
                          {{ $fmtDate($order->due_at ?? null) }}
                        </button>
                      @endif
                    </td>

                    {{-- Status --}}
                    <td class="px-4 py-3 {{ $isEditingOrder ? 'mf-cell-wrap' : '' }}">
                      @if($canEditOrders && $isEditingOrder)
                        <select
                          class="w-[170px] rounded-full border border-zinc-200 bg-zinc-50 px-3 py-1 text-zinc-900
                                 focus:outline-none focus:ring-2 focus:ring-emerald-400/20"
                          wire:model.defer="orderEdit.{{ $order->id }}.status"
                        >
                          <option value="new">New</option>
                          <option value="reviewed">Reviewed</option>
                          <option value="submitted_to_pouring">Submitted</option>
                          <option value="pouring">Pouring</option>
                          <option value="brought_down">Brought Down</option>
                          <option value="verified">Verified</option>
                          <option value="complete">Complete</option>
                        </select>
                        @error("orderEdit.$order->id.status")
                          <div class="mt-1 text-[11px] text-red-400">{{ $message }}</div>
                        @enderror
                        <label class="mt-2 flex items-center gap-2 text-[11px] text-zinc-500 whitespace-normal">
                          <input
                            type="checkbox"
                            class="h-4 w-4 rounded border-zinc-300 bg-zinc-50 text-emerald-400 focus:ring-emerald-400/30"
                            wire:model.defer="orderEdit.{{ $order->id }}.recalc_ship_by"
                          />
                          Recalculate ship-by from order type
                        </label>
                        @if(($order->open_mapping_exceptions_count ?? 0) > 0)
                          <div class="mt-2 inline-flex items-center px-2 py-0.5 rounded-full text-[10px] border border-amber-300/35 bg-amber-100 text-amber-900">
                            Blocked: needs mapping
                          </div>
                          <a href="{{ route('admin.mapping-exceptions') }}" class="mt-1 inline-flex text-[10px] text-emerald-800 hover:text-emerald-900 underline">
                            Fix mappings
                          </a>
                        @endif
                      @else
                        <div class="flex items-center gap-2 whitespace-nowrap overflow-hidden">
                          <button
                            type="button"
                            class="inline-flex shrink-0 items-center px-2 py-0.5 rounded-full text-[11px] border border-zinc-200 bg-zinc-50 text-zinc-600 hover:bg-zinc-100 transition"
                            @if($canEditOrders) wire:click.stop="startEditing({{ $order->id }})" @endif
                          >
                            {{ $fmtStatus($order->status ?? null) }}
                          </button>
                          @if(($order->open_mapping_exceptions_count ?? 0) > 0)
                            <span class="inline-flex shrink-0 items-center px-2 py-0.5 rounded-full text-[10px] border border-amber-300/35 bg-amber-100 text-amber-900">
                              Needs mapping
                            </span>
                          @endif
                        </div>
                      @endif
                    </td>

                    <td class="px-4 py-3 text-zinc-600 whitespace-nowrap" title="{{ $order->source ? str_replace('_', ' ', ucfirst($order->source)) : 'manual' }}">
                      <span class="mf-cell-clip">{{ $order->source ? str_replace('_', ' ', ucfirst($order->source)) : 'manual' }}</span>
                    </td>

                    <td class="px-4 py-3 text-right text-zinc-600 whitespace-nowrap">
                      {{ $lines->count() }}
                    </td>

                    <td class="px-4 py-3 text-right text-zinc-600 whitespace-nowrap">
                      {{ $lines->sum(fn ($l) => (int)(($l->ordered_qty ?? $l->quantity) ?? 0)) }}
                    </td>

                    <td class="px-4 py-3 text-right whitespace-nowrap">
                      <div class="flex items-center justify-end gap-2">
                        <button
                          type="button"
                          wire:click.stop="toggle({{ $order->id }})"
                          class="px-3 py-1.5 rounded-xl text-xs border border-emerald-400/20 bg-emerald-100 hover:bg-emerald-100 text-zinc-700 transition"
                        >
                          {{ $isOpen ? 'Close' : 'Open' }}
                        </button>
                      </div>
                    </td>
                  </tr>

                  {{-- open details row --}}
                  @if($isOpen)
                    <tr class="bg-zinc-50" wire:key="order-open-{{ $order->id }}">
                      <td colspan="11" class="px-4 py-4">
                        <div class="rounded-2xl border border-emerald-400/12 bg-emerald-50 overflow-hidden">

                          <div class="px-4 py-3 border-b border-emerald-400/10 flex items-center justify-between">
                            <div class="text-xs text-zinc-500">
                              Line items
                              <span class="text-zinc-500">·</span>
                              <span class="text-zinc-500">{{ $lines->count() }} items</span>
                              <span class="text-zinc-500">·</span>
                              <span class="text-zinc-500">Total qty {{$lines->sum(fn ($l) => (int)($l->ordered_qty ?? $l->quantity ?? 0))}}</span>
                            </div>

                            @php
                              $orderIsDirty = $isEditingOrder || $dirtyForOrder > 0;
                            @endphp

                            @if($canEditOrders && $orderIsDirty)
                              <div class="flex items-center gap-2">
                                <button
                                  type="button"
                                  wire:click="cancelEditing({{ $order->id }})"
                                  class="px-3 py-1.5 rounded-xl text-xs border border-zinc-200 bg-zinc-50 hover:bg-zinc-100 text-zinc-700 transition"
                                >
                                  Cancel
                                </button>
                                <button
                                  type="button"
                                  wire:click="saveOrderWork({{ $order->id }})"
                                  wire:loading.attr="disabled"
                                  class="px-4 py-1.5 rounded-xl text-xs border border-emerald-400/25 bg-emerald-100 hover:bg-emerald-100 text-zinc-900 transition"
                                >
                                  <span wire:loading.remove>Save Order</span>
                                  <span wire:loading>Saving…</span>
                                </button>
                              </div>
                            @endif
                          </div>

                          {{-- NOTICE --}}
                          @if(!empty($orderNotice[$order->id] ?? null))
                            <div class="px-4 py-2 border-b border-emerald-400/10 bg-emerald-100 text-xs text-emerald-800">
                              {{ $orderNotice[$order->id] }}
                            </div>
                          @endif

                          {{-- ADD NEW LINE --}}
                          @if($canEditOrders)
                            <div class="px-4 py-3 border-b border-emerald-400/10 bg-zinc-50">
                              <div class="grid grid-cols-12 gap-3 items-center">

                          {{-- SCENT --}}
                          <div class="col-span-5">
                            <livewire:components.scent-combobox
                              :emit-key="'order-'.$order->id"
                              :selected-id="(int)($newLine[$order->id]['scent_id'] ?? 0)"
                              :allow-wholesale-custom="(($order->order_type ?? $order->channel ?? 'retail') === 'wholesale')"
                              wire:key="scent-combo-{{ $order->id }}"
                            />

                            {{-- Show either scent_search or scent_id errors (depending on which one you hit) --}}
                            @error("newLine.$order->id.scent_search")
                              <div class="mt-1 text-[11px] text-red-400">{{ $message }}</div>
                            @enderror
                            @error("newLine.$order->id.scent_id")
                              <div class="mt-1 text-[11px] text-red-400">{{ $message }}</div>
                            @enderror
                          </div>


                          {{-- SIZE --}}
                          <div class="col-span-2">
                            <input
                              type="text"
                              list="sizes-list-{{ $order->id }}"
                              placeholder="Size…"
                              class="w-full h-10 rounded-xl border border-zinc-200 bg-zinc-50 px-3 text-zinc-900 placeholder:text-zinc-500
                                    focus:outline-none focus:ring-2 focus:ring-emerald-400/20"
                              wire:model.live.debounce.150ms="newLine.{{ $order->id }}.size_search"
                              wire:keydown.enter.prevent="selectNewLineSize({{ $order->id }})"
                              wire:blur="selectNewLineSize({{ $order->id }})"
                              wire:change="selectNewLineSize({{ $order->id }})"
                            />

                            <datalist id="sizes-list-{{ $order->id }}">
                              @foreach($sizes as $size)
                                <option value="{{ $size->code }}"></option>
                              @endforeach
                            </datalist>

                            @error("newLine.$order->id.size_search")
                              <div class="mt-1 text-[11px] text-red-400">{{ $message }}</div>
                            @enderror
                            @error("newLine.$order->id.size_id")
                              <div class="mt-1 text-[11px] text-red-400">{{ $message }}</div>
                            @enderror
                          </div>


                                {{-- WICK --}}
                                <div class="col-span-2">
                                  <select
                                    class="w-full h-10 rounded-xl border border-zinc-200 bg-zinc-50 px-3 text-zinc-900
                                           focus:outline-none focus:ring-2 focus:ring-emerald-400/20"
                                    wire:model.defer="newLine.{{ $order->id }}.wick"
                                  >
                                    <option value="">Wick…</option>
                                    <option value="cotton">Cotton</option>
                                    <option value="wood">Wood</option>
                                  </select>

                                  @error("newLine.$order->id.wick")
                                    <div class="mt-1 text-[11px] text-red-400">{{ $message }}</div>
                                  @enderror
                                </div>

                                {{-- QTY --}}
                                <div class="col-span-2">
                                  <div class="flex items-center gap-2 justify-end">
                                    <button
                                      type="button"
                                      wire:click="decrementNewLineQty({{ $order->id }})"
                                      class="h-10 w-10 rounded-xl border border-zinc-200 bg-zinc-50 hover:bg-zinc-100 text-zinc-800 transition"
                                      title="Decrease"
                                    >−</button>

                                    <input
                                      type="text"
                                      inputmode="numeric"
                                      pattern="[0-9]*"
                                      class="h-10 w-20 text-center rounded-xl border border-zinc-200 bg-zinc-50 px-2 text-zinc-900
                                             focus:outline-none focus:ring-2 focus:ring-emerald-400/20"
                                      wire:model.defer="newLine.{{ $order->id }}.qty"
                                    />

                                    <button
                                      type="button"
                                      wire:click="incrementNewLineQty({{ $order->id }})"
                                      class="h-10 w-10 rounded-xl border border-zinc-200 bg-zinc-50 hover:bg-zinc-100 text-zinc-800 transition"
                                      title="Increase"
                                    >+</button>
                                  </div>

                                  @error("newLine.$order->id.qty")
                                    <div class="mt-1 text-[11px] text-red-400 text-right">{{ $message }}</div>
                                  @enderror
                                </div>

                                {{-- ADD --}}
                                <div class="col-span-1 flex justify-end">
                                  <button
                                    type="button"
                                    wire:click="addLineItem({{ $order->id }})"
                                    wire:loading.attr="disabled"
                                    class="h-10 w-full min-w-[90px] rounded-xl text-sm font-semibold border border-emerald-400/25 bg-emerald-100 hover:bg-emerald-100 text-zinc-900 transition"
                                  >
                                    Add
                                  </button>
                                </div>

                              </div>
                            </div>
                          @endif

                          {{-- EXISTING LINES --}}
                          <div class="divide-y divide-emerald-400/10">
                            @forelse($lines as $line)
                              @php
                                $name = $line->scent?->name ?? $line->scent_name ?? ($line->name ?? 'Item');
                                $sizeLabel = $line->size ? ($line->size->label ?: $line->size->code) : ($line->size_code ?? $line->raw_variant ?? null);
                                $wickLabel = $line->wick_type ?? null;
                                $qty = (int) (($line->ordered_qty ?? $line->quantity) ?? 0);

                                // ✅ correct place to compute this: inside the loop where $line exists
                                $isDirtyLine = !empty($lineDirty[$line->id] ?? false);
                              @endphp

                              <div class="px-4 py-3 flex items-center justify-between gap-4" wire:key="line-{{ $line->id }}">
                                <div class="min-w-0 flex-1">
                                  <div class="min-w-0 flex flex-wrap items-center gap-2 text-zinc-800">
                                    <span class="font-semibold truncate max-w-[320px]">{{ $name }}</span>
                                    @if(!blank($sizeLabel))
                                      <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] border border-zinc-200 bg-zinc-50 text-zinc-600">{{ $sizeLabel }}</span>
                                    @endif
                                    @if(!blank($wickLabel))
                                      <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] border border-zinc-200 bg-zinc-50 text-zinc-600">{{ ucfirst($wickLabel) }}</span>
                                    @endif
                                  </div>
                                </div>

                                <div class="shrink-0 flex items-center gap-2">
                                  @if($canEditOrders)
                                    <button
                                      type="button"
                                      wire:click="decrementLineQty({{ $line->id }})"
                                      class="h-9 w-9 rounded-xl border border-zinc-200 bg-zinc-50 hover:bg-zinc-100 text-zinc-700 transition"
                                      title="Decrease"
                                    >−</button>

                                    <input
                                      type="number"
                                      min="0"
                                      inputmode="numeric"
                                      class="w-20 h-9 text-center rounded-xl border border-zinc-200 bg-zinc-50 px-2 text-zinc-900
                                             focus:outline-none focus:ring-2 focus:ring-emerald-400/20"
                                      wire:model.defer="lineEdit.{{ $line->id }}.qty"
                                    />

                                    <button
                                      type="button"
                                      wire:click="incrementLineQty({{ $line->id }})"
                                      class="h-9 w-9 rounded-xl border border-zinc-200 bg-zinc-50 hover:bg-zinc-100 text-zinc-700 transition"
                                      title="Increase"
                                    >+</button>

                                    {{-- DELETE (DB delete) --}}
                                    <button
                                      type="button"
                                      wire:click="deleteLine({{ $line->id }})"
                                      wire:loading.attr="disabled"
                                      class="ml-2 h-9 w-9 rounded-xl border border-red-400/25 bg-red-500/10 hover:bg-red-500/15 text-red-100/90 transition"
                                      title="Delete line item"
                                    >
                                      🗑
                                    </button>

                                    @if($isDirtyLine)
                                      <button
                                        type="button"
                                        wire:click="saveLine({{ $line->id }})"
                                        wire:loading.attr="disabled"
                                        class="ml-2 px-3 py-2 rounded-xl text-xs border border-zinc-200 bg-zinc-50 hover:bg-zinc-100 text-zinc-600 transition"
                                      >
                                        Save line
                                      </button>
                                    @endif
                                  @else
                                    <div class="text-zinc-700">× {{ $qty }}</div>
                                  @endif
                                </div>
                              </div>
                            @empty
                              <div class="px-4 py-6 text-sm text-zinc-500">No line items.</div>
                            @endforelse
                          </div>

                          <div class="px-4 py-3 border-t border-emerald-400/10 flex items-center justify-between text-xs text-zinc-500">
                            <div>{{ $lines->count() }} items</div>
                            <div>Total qty: <span class="text-zinc-700 font-semibold">{{ $lines->sum(fn ($l) => (int)(($l->ordered_qty ?? $l->quantity) ?? 0))}}</span></div>
                          </div>

                        </div>
                      </td>
                    </tr>
                  @endif

                @empty
                  <tr>
                    <td colspan="11" class="px-4 py-10 text-center text-zinc-500">No orders found.</td>
                  </tr>
                @endforelse
              </tbody>
            </table>
          </div>

          <div class="px-4 py-3 border-t border-emerald-400/10">{{ $orders->links() }}</div>
        </div>
      @endif

      {{-- GANTT VIEW --}}
      @if(($view ?? 'list') === 'gantt')
        @php
          $gStart = $ganttStart ? Carbon::parse($ganttStart) : now()->startOfWeek();
          $gDays = max(1, (int) ($ganttDays ?? 21));
          $gEnd = $gStart->copy()->addDays($gDays - 1);

          $grouped = ($ganttRows ?? collect())->groupBy(function ($row) {
            $order = $row['order'];
            return $order->order_type ?? $order->channel ?? 'retail';
          });
        @endphp

        <div class="rounded-3xl border border-emerald-500/15 bg-emerald-50 overflow-hidden">
          <div class="px-4 py-3 border-b border-emerald-400/10 flex flex-col md:flex-row md:items-center md:justify-between gap-3">
            <div class="text-sm font-semibold text-zinc-900">Gantt View</div>
            <div class="flex items-center gap-2">
              <button type="button" wire:click="ganttToday"
                class="h-9 px-3 rounded-xl text-xs border border-emerald-400/20 bg-emerald-100 hover:bg-emerald-100 text-zinc-700 transition">
                This Week
              </button>
              <div class="text-xs text-zinc-500 ml-2">
                {{ $gStart->format('M j') }} – {{ $gEnd->format('M j, Y') }}
              </div>
            </div>
          </div>

          <div
            class="overflow-x-auto cursor-grab select-none"
            data-gantt-scroll
            data-gantt-start="{{ $gStart->toDateString() }}"
            data-gantt-days="{{ $gDays }}"
            data-gantt-snap="today"
          >
            <div class="min-w-[900px]">
              {{-- Date header --}}
              <div class="grid sticky top-0 z-10" style="grid-template-columns: 240px repeat({{ $gDays }}, 44px);">
                <div class="px-4 py-2 text-xs text-zinc-500 border-b border-emerald-400/10 bg-zinc-50">Order</div>
                @for($i=0; $i<$gDays; $i++)
                  @php $d = $gStart->copy()->addDays($i); @endphp
                  <div
                    class="px-2 py-2 text-[11px] text-zinc-500 border-b border-emerald-400/10 bg-zinc-50 text-center"
                    data-gantt-day
                    data-date="{{ $d->toDateString() }}"
                  >
                    <div class="text-[10px] uppercase tracking-[0.2em] text-zinc-500">{{ $d->format('D') }}</div>
                    <div>{{ $d->format('M j') }}</div>
                  </div>
                @endfor
              </div>

              @foreach($grouped as $type => $ordersGroup)
                <div class="grid border-b border-emerald-400/10" style="grid-template-columns: 240px repeat({{ $gDays }}, 44px);">
                  <div class="px-4 py-2 text-xs uppercase tracking-[0.25em] text-emerald-800 bg-emerald-100">
                    {{ ucfirst($type) }}
                  </div>
                  <div class="bg-emerald-100" style="grid-column: 2 / span {{ $gDays }};"></div>
                </div>

                @foreach($ordersGroup as $row)
                  @php
                    $order = $row['order'];
                    $start = Carbon::parse($row['start']);
                    $end = Carbon::parse($row['end']);
                    $barStart = $start->greaterThan($gStart) ? $start->copy() : $gStart->copy();
                    $barEnd = $end->lessThan($gEnd) ? $end->copy() : $gEnd->copy();
                    $visible = $barEnd->greaterThanOrEqualTo($gStart) && $barStart->lessThanOrEqualTo($gEnd);
                    $offset = $gStart->diffInDays($barStart);
                    $span = $barStart->diffInDays($barEnd) + 1;
                    $label = $order->display_name ?? $order->order_label ?? $order->customer_name ?? $order->order_number ?? 'Order';
                    $number = $order->order_number ?? '—';
                  @endphp

                  <div class="grid border-b border-emerald-400/10" style="grid-template-columns: 240px repeat({{ $gDays }}, 44px);">
                    <div class="px-4 py-2 text-xs text-zinc-700 truncate">
                      <div class="font-semibold text-zinc-900 truncate">#{{ ltrim((string) $number, '#') }}</div>
                      <div class="text-zinc-500 truncate">{{ $label }}</div>
                      <div class="text-zinc-500 text-[11px]">Start: {{ $start->toDateString() }} → Ship: {{ $end->toDateString() }}</div>
                    </div>
                    @for($i=0; $i<$gDays; $i++)
                      <div class="border-l border-emerald-400/10"></div>
                    @endfor

                    @if($visible)
                      <div
                        class="h-6 rounded-full bg-emerald-400/40 border border-emerald-300/30 shadow-sm"
                        style="grid-column: {{ $offset + 2 }} / span {{ $span }}; margin-top: -26px; margin-bottom: 8px;"
                        title="Start: {{ $start->toDateString() }} → Ship: {{ $end->toDateString() }}"
                      ></div>
                    @endif
                  </div>
                @endforeach
              @endforeach
            </div>
          </div>
        </div>
      @endif

      {{-- TIMELINE VIEW (unchanged) --}}
      @if(($view ?? 'list') === 'timeline')
        <div class="space-y-4">

          <div class="rounded-3xl border border-emerald-500/15 bg-emerald-50 p-4 text-sm text-zinc-600">
            <div class="text-zinc-800 font-semibold">Timeline (Month)</div>
            <div class="mt-1">
              Orders show on their <span class="text-emerald-800">ship-by due date</span> (day-of-month).
              Use Channel + Status + Search to isolate workloads.
            </div>
          </div>

          <div class="grid grid-cols-7 gap-2 text-xs text-zinc-500 px-2">
            @foreach($daysOfWeek as $d)
              <div class="px-2">{{ $d }}</div>
            @endforeach
          </div>

          <div class="rounded-3xl border border-emerald-500/15 bg-white overflow-hidden">
            <div class="grid grid-cols-7 gap-px bg-emerald-100">
              @foreach($gridDays as $cursor)
                @php
                  $dayKey   = $cursor->toDateString();
                  $inMonth  = $cursor->month === $month->month;
                  $isToday  = $cursor->isToday();
                  $dayOrders = $byDay->get($dayKey, collect());
                @endphp

                <div class="bg-zinc-50 min-h-[150px] p-2">
                  <div class="flex items-center justify-between">
                    <div class="text-xs {{ $inMonth ? 'text-zinc-700' : 'text-zinc-500' }}">
                      {{ $cursor->day }}
                    </div>

                    @if($isToday)
                      <div class="text-[11px] px-2 py-0.5 rounded-full border border-emerald-300/30 bg-emerald-100 text-emerald-900">
                        Today
                      </div>
                    @endif
                  </div>

                  <div class="mt-2 space-y-1.5">
                      @foreach($dayOrders->take(4) as $order)
                      @php
                        $isOpen = $expanded[$order->id] ?? false;
                        $lines = $order->lines ?? collect();
                        $qtyTotal = $lines->sum(fn ($l) => (int)(($l->ordered_qty ?? $l->quantity) ?? 0));
                        $statusLabel = $fmtStatus($order->status ?? null);
                        $type = $order->order_type ?? $order->channel ?? 'retail';

                        $titleLeft = $order->display_name ?? $order->order_label ?? $order->container_name ?? $order->customer_name ?? ($order->order_number ?? '—');
                        $titleRight = $order->customer_name ?? $order->display_name ?? $order->order_label ?? ($order->order_number ?? '—');
                        $sub = ($order->order_number ?? '—') . ' · ' . $qtyTotal . ' qty · ' . $statusLabel;
                      @endphp

                      <button type="button" wire:click="toggle({{ $order->id }})"
                        class="w-full text-left rounded-xl border px-2 py-1.5 transition hover:brightness-110 {{ $typeAccent($type) }}">
                        <div class="flex items-center justify-between gap-2">
                          <div class="min-w-0">
                            <div class="text-xs text-zinc-900 truncate">
                              <span class="font-semibold">{{ $titleLeft }}</span>
                              <span class="text-zinc-500">·</span>
                              <span class="text-zinc-600">{{ $titleRight }}</span>
                            </div>
                            <div class="mt-0.5 text-[11px] text-zinc-500 truncate">{{ $sub }}</div>
                          </div>
                          <span class="shrink-0 inline-flex items-center px-2 py-0.5 rounded-full text-[10px] border {{ $typeBadge($type) }}">
                            {{ ucfirst($type) }}
                          </span>
                          <div class="text-emerald-800">{{ $isOpen ? '▾' : '▸' }}</div>
                        </div>
                      </button>

                      @if($isOpen)
                        <div class="ml-2 mr-1 mb-2 mt-1 rounded-xl border border-emerald-400/10 bg-zinc-50 overflow-hidden">
                          <div class="divide-y divide-emerald-400/10">
                            @foreach($lines->take(6) as $line)
                              @php
                                $name = $line->scent?->name ?? $line->scent_name ?? ($line->name ?? 'Item');
                                $size = $line->size ? ($line->size->label ?: $line->size->code) : ($line->size_code ?? null);
                                $qty = (int) (($line->ordered_qty ?? $line->quantity) ?? 0);
                              @endphp
                              <div class="px-2 py-1 text-[11px] text-zinc-600 flex items-center justify-between gap-2">
                                <div class="truncate">
                                  {{ $name }}
                                  @if(!blank($size))
                                    <span class="text-zinc-500">·</span>
                                    <span class="text-zinc-500">{{ $size }}</span>
                                  @endif
                                </div>
                                <div class="shrink-0 text-zinc-600">× {{ $qty }}</div>
                              </div>
                            @endforeach

                            @if($lines->count() > 6)
                              <div class="px-2 py-1 text-[11px] text-zinc-500">
                                + {{ $lines->count() - 6 }} more…
                              </div>
                            @endif
                          </div>
                        </div>
                      @endif
                    @endforeach

                    @if($dayOrders->count() > 4)
                      <div class="text-[11px] text-zinc-500 px-2">
                        + {{ $dayOrders->count() - 4 }} more…
                      </div>
                    @endif
                  </div>
                </div>
              @endforeach
            </div>
          </div>

        </div>
      @endif

    </main>
  </div>
</div>
