@php
    $directoryMakers = collect($rows)->keyBy('id');
    $viewer = $planner ?? app(\App\Services\Marketplace\MarketplaceAccess::class)->identity(request());
    $actions = app(\App\Services\Marketplace\MarketMakerChat::class)->actions($viewer, $directoryMakers->keys());
@endphp
@foreach($actions as $makerId => $action)
    <template id="market-chat-{{ $makerId }}">
        @include('marketplace.tr.message', ['action' => $action, 'name' => data_get($directoryMakers[$makerId], 'name')])
    </template>
@endforeach
