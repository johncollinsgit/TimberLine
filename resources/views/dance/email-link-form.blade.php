<form action="/family/join" method="post" class="dance-auth-form">
    @csrf
    <label for="dance-email">Parent or guardian email</label>
    <input id="dance-email" name="email" type="email" autocomplete="email" maxlength="254" value="{{ old('email') }}" required>
    <button class="portal-button" type="submit">Email my sign-in link</button>
</form>
