    <p class="mt-3 break-all text-sm">EasyPost webhook endpoint: {{ route('managed-website.store.shipping-webhook') }}</p>
    <form method="POST" action="{{ $formAction }}" class="mt-5 grid gap-4 sm:grid-cols-2">@csrf
        <label class="text-sm font-semibold">Credential set name<input required name="label" maxlength="190" value="{{ old('label') }}" class="mt-1 block w-full rounded-lg border-zinc-300" placeholder="Store test account"></label>
        <label class="text-sm font-semibold">Key mode<select name="mode" class="mt-1 block w-full rounded-lg border-zinc-300"><option value="test">Test</option><option value="production" @selected(old('mode') === 'production')>Production</option></select></label>
        <label class="text-sm font-semibold">EasyPost API key<input required name="api_key" type="password" minlength="16" maxlength="255" autocomplete="new-password" class="mt-1 block w-full rounded-lg border-zinc-300"></label>
        <label class="text-sm font-semibold">Matching webhook secret<input required name="webhook_secret" type="password" minlength="16" maxlength="255" autocomplete="new-password" class="mt-1 block w-full rounded-lg border-zinc-300"></label>
        <p class="text-xs text-zinc-600 sm:col-span-2">Use a separate EasyPost account and funding source for this workspace. Configure the matching webhook in EasyPost and rehearse with the test key before production.</p>
        <button class="fb-btn fb-btn-secondary sm:col-span-2" type="submit">Save new credential set</button>
    </form>
