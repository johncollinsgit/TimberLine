<div data-store-address data-availability="{{ route('workspace.first-login.availability', absolute: false) }}">
    <label class="block text-sm font-medium text-zinc-800" for="store-address">Store address</label>
    <div class="mt-1 flex items-center gap-1 rounded-xl border border-zinc-300 bg-white px-3 text-zinc-700 focus-within:ring-2 focus-within:ring-emerald-700">
        <input class="min-h-11 min-w-0 flex-1 border-0 bg-transparent px-0 text-base outline-none focus:ring-0"
               id="store-address" name="address" value="{{ old('address') }}" autocomplete="off" autocapitalize="none" spellcheck="false"
               maxlength="63" placeholder="your-store" aria-describedby="address-result"
               @error('address') aria-invalid="true" autofocus @enderror>
        <span class="text-sm">.{{ app(\App\Support\Tenancy\TenantHostBuilder::class)->baseDomain() }}</span>
    </div>
    <p class="mt-1 break-all text-sm text-emerald-800" id="address-result" role="status">@error('address'){{ $message }}@enderror</p>
</div>
<script>
(() => {
    const root = document.currentScript.previousElementSibling;
    const form = root.closest('form');
    const name = form.elements.namedItem('workspace_name');
    const address = form.elements.namedItem('address');
    const status = root.querySelector('[role="status"]');
    let edited = !!address.value, timeout, generation = 0;
    function update() {
        clearTimeout(timeout);
        const revision = ++generation;
        const value = (edited ? address : name).value.trim();
        if (!edited) address.value = '';
        address.removeAttribute('aria-invalid');
        status.textContent = '';
        if (!value) return;
        timeout = setTimeout(async () => {
            const query = new URLSearchParams({ [edited ? 'address' : 'name']: value });
            try {
                const response = await fetch(root.dataset.availability + '?' + query, { headers: { Accept: 'application/json' } });
                if (!response.ok) throw new Error();
                const data = await response.json();
                if (revision !== generation) return;
                if (!edited) address.value = data.address;
                if (data.available) {
                    status.textContent = data.url;
                } else {
                    address.setAttribute('aria-invalid', 'true');
                    status.textContent = 'Unavailable. Try another address.';
                }
            } catch {
                if (revision === generation) status.textContent = 'We’ll check availability when you submit.';
            }
        }, 250);
    }
    name.addEventListener('input', () => { if (!edited) update(); });
    address.addEventListener('input', () => { edited = true; update(); });
    address.addEventListener('blur', () => {
        if (!address.value.trim()) { edited = false; update(); }
    });
    if (!address.hasAttribute('aria-invalid')) update();
})();
</script>
