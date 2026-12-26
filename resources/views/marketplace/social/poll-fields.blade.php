@include('marketplace.social.poll-style')
<details class="mm-poll-add" @if(collect((array) old('poll_options'))->filter()->isNotEmpty() || $errors->has('poll_options*')) open @endif>
    <summary>
        <svg aria-hidden="true" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 4v16h16M9 8h10M9 12h6M9 16h8"/></svg>
        Add a poll
        <svg aria-hidden="true" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
    </summary>
    <fieldset>
        <legend>Use your post as the question. Voting lasts 2 days.</legend>
        @for($i = 0; $i < 4; $i++)
            <label><span class="sr-only">Choice {{ $i + 1 }}</span>
                <input type="text" name="poll_options[]" maxlength="80" value="{{ is_string(old('poll_options.'.$i)) ? old('poll_options.'.$i) : '' }}" placeholder="Choice {{ $i + 1 }}{{ $i > 1 ? ' (optional)' : '' }}">
            </label>
        @endfor
        <button type="button" hidden data-remove-poll>Remove poll</button>
    </fieldset>
</details>
