@foreach($links as $link)
  @if(!empty($link['children']))
    <details class="mf-admin-group mf-sidebar-topic" name="production-marketing" data-sidebar-topic="{{ $link['key'] }}" @if($link['current']) open @endif>
      <summary class="mf-admin-group-summary {{ $link['current'] ? 'is-current-group' : '' }}">
        <span>{{ $link['label'] }}</span>
        <flux:icon.chevron-right class="mf-admin-group-chevron size-3" aria-hidden="true" />
      </summary>
      <div class="mf-admin-subnav">
        @include('layouts.app.sidebar-links', ['links' => $link['children']])
      </div>
    </details>
  @else
    <a
      href="{{ $link['href'] ?? '#' }}"
      @if(empty($link['standalone_app'])) wire:navigate @endif
      data-sidebar-child-key="{{ $link['key'] ?? 'section' }}"
      class="mf-admin-subnav-link {{ ! empty($link['current']) ? 'mf-admin-subnav-link-active' : '' }}"
      @if(! empty($link['current'])) aria-current="page" @endif
    >
      <flux:icon :icon="(string) ($link['icon'] ?? 'chevron-right')" class="mf-admin-subnav-icon size-3.5" aria-hidden="true" />
      <span>{{ $link['label'] ?? 'Section' }}</span>
    </a>
  @endif
@endforeach
