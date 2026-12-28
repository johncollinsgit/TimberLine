<label class="form-choice">
    <input type="checkbox" name="blank" value="1">
    <span>Read the blank form<small>Use a public link that opens without signing in.</small></span>
</label>
@if($ai)
    <label class="form-choice">
        <input type="checkbox" name="ai" value="1">
        <span>Match questions with AI<small>OpenAI receives the blank question labels. Your answers stay here.</small></span>
    </label>
@endif
