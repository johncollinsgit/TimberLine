<fieldset class="maker-promise">
    <legend>Our community promise</legend>
    <label style="display:flex;gap:12px;align-items:flex-start;line-height:1.5">
        <input type="checkbox" name="maker_promise" value="1" required style="width:20px;height:20px;flex:none" @checked(old('maker_promise'))>
        <span>{{ \App\Services\Marketplace\MakerPromise::TEXT }}</span>
    </label>
</fieldset>
