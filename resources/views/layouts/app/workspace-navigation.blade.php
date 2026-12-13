{{-- The horizontal menu and compact rail reuse the authorized destinations in the full sidebar. --}}
<nav class="eb-quick-nav" aria-label="Quick navigation">
    <a class="eb-quick-home" href="{{ $workspaceHome }}" aria-label="Workspace home" wire:navigate>
        <img width="28" height="28" src="{{ asset('brand/everbranch-mark.png') }}" alt="">
    </a>
    @foreach($railLinks->take(6) as $quick)
        @php
            $quickGroup = !empty($quick['children']) || !empty($childMenuItems[$quick['key']] ?? []);
            $quickLabel = $quick['label'];
        @endphp
        @if($quickGroup)
            <button type="button" class="eb-quick-item" title="{{ $quickLabel }}" aria-label="{{ $quickLabel }}"
                data-rail-group="{{ $quick['key'] }}" aria-controls="app-sidebar" @if(!empty($quick['current'])) data-selected @endif>
                <flux:icon :icon="(string) ($quick['icon'] ?? 'squares-2x2')" class="size-5" aria-hidden="true" />
                <span>{{ $quickLabel }}</span>
            </button>
        @elseif(!empty($quick['href']))
            <a class="eb-quick-item" href="{{ $quick['href'] }}" title="{{ $quickLabel }}" aria-label="{{ $quickLabel }}"
                @if(empty($quick['standalone_app'])) wire:navigate @endif @if(!empty($quick['current'])) aria-current="page" data-selected @endif>
                <flux:icon :icon="(string) ($quick['icon'] ?? 'squares-2x2')" class="size-5" aria-hidden="true" />
                <span>{{ $quickLabel }}</span>
            </a>
        @endif
    @endforeach
    <button type="button" class="eb-quick-all" aria-controls="app-sidebar" aria-expanded="false" data-rail-group="" title="All tools" aria-label="All tools">
        <flux:icon.bars-3 class="size-5" aria-hidden="true" /><span>All tools</span>
    </button>
</nav>
