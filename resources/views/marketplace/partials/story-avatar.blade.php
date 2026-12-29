@if(!empty($storyProfile->public_portrait))
    <img class="stream-avatar" width="36" height="36" src="data:image/jpeg;base64,{{ $storyProfile->public_portrait }}" alt="">
@else
    <span class="stream-avatar" aria-hidden="true">
        @if(!empty($storyProfile->public_name)){{ mb_strtoupper(mb_substr($storyProfile->public_name, 0, 1)) }}
        @else @include('marketplace.partials.icon', ['name' => 'user']) @endif
    </span>
@endif
