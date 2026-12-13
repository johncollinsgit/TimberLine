<div class="inline-actions">
    @if($hasInbox)<label class="check"><input type="checkbox" name="channels[]" value="inbox"> Maker inbox</label>@endif
    @if($emailEnabled)<label class="check"><input type="checkbox" name="channels[]" value="email"> Email</label>@endif
</div>
