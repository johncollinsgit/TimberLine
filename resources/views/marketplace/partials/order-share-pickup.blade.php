@if($contact)
    <div class="od-recipient">
        <strong>{{ $contact['name'] }}</strong><span>{{ ($contact['authorize_name'] ?? false) ? 'Name or code' : 'Code required' }}</span>
        @if($contact['phone'])<span>{{ $contact['phone'] }}</span>@endif
        @if($contact['email'])<span>{{ $contact['email'] }}</span>@endif
    </div>
    <form action="{{ $endpoint }}" method="post" data-chat-change>
        @csrf
        <input type="hidden" name="request_id" value="{{ Str::uuid() }}">
        <input type="hidden" name="action" value="remove">
        <button type="submit" class="text-button">Remove pickup contact</button>
    </form>
@endif
@if($active)
    <details class="od-share">
        <summary>{{ $contact ? 'Update pickup contact' : 'Add a pickup name' }}</summary>
        <form action="{{ $endpoint }}" method="post" data-chat-change>
            @csrf
            <input type="hidden" name="request_id" value="{{ Str::uuid() }}">
            <input type="hidden" name="action" value="contact">
            <label>Full name (you or someone else)<input name="name" required maxlength="90" value="{{ $contact['name'] ?? '' }}" autocomplete="off"></label>
            <label>Email<input name="email" type="email" maxlength="254" value="{{ $contact['email'] ?? '' }}" autocomplete="off"></label>
            <label>Phone<input name="phone" type="tel" maxlength="30" value="{{ $contact['phone'] ?? '' }}" autocomplete="off"></label>
            <label class="od-check"><input type="checkbox" name="invite" value="1">Invite their account by email address to a separate pickup chat.</label>
            <label class="od-check"><input type="checkbox" name="authorize_name" value="1" @checked($contact['authorize_name'] ?? false)> Allow pickup by this full name without a code for this shop and order.</label>
            <label class="od-check"><input type="checkbox" name="permission" value="1" required>I have permission to share these details with {{ $maker->name }} for pickup.</label>
            <button class="button" type="submit">Share for pickup</button>
        </form>
    </details>
@endif
<small>Keep your pickup code private until collection.</small>
