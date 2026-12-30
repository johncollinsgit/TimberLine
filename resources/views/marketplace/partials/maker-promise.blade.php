<fieldset class="maker-promise">
    <legend>Our community promise</legend>
    <label class="form-choice">
        <input type="checkbox" name="maker_promise" value="1" required @if(!empty($quickStart)) autocomplete="off" @else @checked(old('maker_promise')) @endif>
        <span>{{ \App\Services\Marketplace\MakerPromise::TEXT }}</span>
    </label>
</fieldset>
