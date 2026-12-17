@if(isset($action['post']))
    <form class="market-contact" method="post" action="{{ $action['post'] }}">
        @csrf
        <button class="outline" type="submit" name="action" value="follow_to_chat" aria-label="{{ $action['label'] }} {{ $name }}">{{ $action['label'] }}</button>
    </form>
@elseif(isset($action['href']))
    <a class="market-contact outline" href="{{ $action['href'] }}" aria-label="{{ $action['label'] }} {{ $name }}">{{ $action['label'] }}</a>
@endif
