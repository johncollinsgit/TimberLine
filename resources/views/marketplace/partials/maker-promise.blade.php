<fieldset class="maker-promise">
    <legend>Our community promise</legend>
    <label class="form-choice">
        <input type="checkbox" name="maker_promise" value="1" required @checked(old('maker_promise'))>
        <span>{{ \App\Services\Marketplace\MakerPromise::TEXT }}</span>
    </label>
</fieldset>
