<details class="od-name-check">
    <summary>Use confirmed name instead</summary>
    <form method="post" class="od-action stack" action="{{ route('marketplace.public.maker.fulfill', [$maker->id, $item->id]) }}">
        @csrf
        <input type="hidden" name="uuid" value="{{ Str::uuid() }}">
        <input type="hidden" name="action" value="collected">
        <input type="hidden" name="pickup_method" value="name">
        <label>Full name given at pickup
            <input name="collector_name" required maxlength="90" autocomplete="off" autocapitalize="words">
        </label>
        <label class="od-check"><input type="checkbox" name="name_confirmed" value="1" required> I checked this person’s name against the buyer’s pickup instructions.</label>
        <button type="submit" class="button">Confirm pickup by name</button>
    </form>
</details>
