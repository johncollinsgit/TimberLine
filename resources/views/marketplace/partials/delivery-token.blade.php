@csrf
<input type="hidden" name="action" value="{{ $action }}">
<input type="hidden" name="revision" value="{{ $revision }}">
@if($item)
    <input type="hidden" name="listing" value="{{ $item->id }}">
    <input type="hidden" name="listing_revision" value="{{ $item->revision }}">
@endif
