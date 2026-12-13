<form action="{{ $update }}" method="post">@csrf
    <input type="hidden" name="index" value="{{ $index }}">
    @if($box['quote'])<input type="hidden" name="quote" value="{{ $box['quote']->uuid }}">@endif
    <button class="refresh" name="action" value="refresh">Refresh status</button>
</form>
