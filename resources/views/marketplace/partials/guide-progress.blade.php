<div class="guide-progress">
    @if($back)<button type="button" class="guide-back" data-guide-go="{{ $back }}">← Back</button>@endif
    <span>Step {{ $number }} of 4</span>
    <progress value="{{ $number }}" max="4" aria-hidden="true"></progress>
</div>
