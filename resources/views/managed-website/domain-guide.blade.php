<details class="eb-admin-panel eb-admin-disclosure rounded-[20px]" id="website-domains" @if($errors->hasAny(['domain', 'destination', 'address']) || session('domain_wizard_id')) open @endif>
    <summary><span><span class="eb-admin-row-icon"><flux:icon.globe-alt class="size-4" /></span><span><strong>Domains</strong><small>{{ parse_url($publicUrl ?? $platformUrl, PHP_URL_HOST) }}</small></span></span><span><x-ui.status-badge :tone="$siteDomains->contains('status', 'active') ? 'success' : 'neutral'">{{ $siteDomains->contains('status', 'active') ? 'Connected' : 'Included' }}</x-ui.status-badge><flux:icon.chevron-right class="eb-admin-disclosure-chevron size-5" /></span></summary>
    <div class="eb-domain-settings">
        @include('managed-website.domain-included')
        @error('domain')<p class="text-sm text-rose-700" role="alert">{{ $message }}</p>@enderror
        @if($privateTrial ?? false)
            <p class="mt-2 text-sm">Activate your plan to connect your own domain.</p>
        @elseif(! $domainsEnabled)
            <p class="eb-admin-notice">Custom domain access needs approval. <a class="font-semibold underline" href="{{ route('account-help.index', ['tenant' => $tenant->id]) }}">Request access in Help</a></p>
        @else
            @if($siteDomains->isNotEmpty())<details class="mt-2"><summary class="cursor-pointer py-3 text-sm font-semibold text-emerald-900">Connect another domain</summary>@endif
                <form method="POST" action="{{ route('managed-website.domains.request', ['tenant' => $tenant->slug]) }}" class="eb-domain-add">@csrf
                    <label for="website-domain">Your domain</label>
                    <div><input id="website-domain" name="domain" value="{{ old('domain') }}" required autocomplete="url" placeholder="www.yourbusiness.com"><button class="eb-admin-button eb-admin-button--primary" type="submit">Connect my domain</button></div>
                    <p class="text-sm text-zinc-600">Use www and your domain name. Leave out https:// and page paths.</p>
                    <details class="text-sm text-zinc-700">
                        <summary class="cursor-pointer font-semibold">How your address connects</summary>
                        <ol class="ml-5 mt-2 list-decimal space-y-1">
                            <li>Copy the TXT record we provide to prove you own the domain.</li>
                            <li>Add the www CNAME at your DNS provider. Leave mail records unchanged.</li>
                            <li>Wait for DNS checks, certificate approval and publication. Your included address stays available.</li>
                        </ol>
                        <p class="mt-2">For a root domain or help with DNS, choose Handle this for me. Never send a password.</p>
                    </details>
                    <button class="eb-admin-button" name="assistance" value="1" type="submit">Handle this for me</button>
                </form>
            @if($siteDomains->isNotEmpty())</details>@endif
            @foreach($siteDomains as $domain)
                <article class="eb-domain-record" @if(($automaticDomains ?? false) && $domain->status !== 'active' && Route::has('managed-website.domains.status')) data-domain-status-url="{{ route('managed-website.domains.status', ['domain' => $domain, 'tenant' => $tenant->slug]) }}" @endif>
                    <div class="eb-domain-record-head"><div><strong>{{ $domain->hostname }}</strong><small>{{ $domain->status === 'active' ? ($domain->is_primary ? 'Primary address' : 'Connected address') : ($domain->status === 'verified' ? 'Ownership confirmed' : 'Waiting for DNS') }}</small></div><x-ui.status-badge :tone="$domain->status === 'active' ? 'success' : 'warning'">{{ $domain->status === 'active' ? 'Live' : 'Connecting' }}</x-ui.status-badge></div>
                    @if($domain->status !== 'active')
                        @if($automaticDomains ?? false)<p class="my-3 text-sm" data-domain-progress role="status">Add the records once. We will check automatically and connect your published site when DNS and security are ready.</p>@endif
                        <p hidden data-domain-recovery class="my-3"><a class="eb-admin-button" href="{{ route('managed-website.index', ['tenant' => $tenant->slug]) }}"><x-everbranch.action-leaf /><span data-domain-recovery-label>Review domains</span></a></p>
                        <ol class="my-4 flex flex-wrap gap-3 text-sm" aria-label="Connection steps"><li>1. Add records</li><li>2. Check connection</li><li>3. Activate</li></ol>
                        <details class="eb-domain-steps" @if($domain->status === 'pending') open @endif><summary class="cursor-pointer font-semibold">Add DNS records</summary>
                            <p>Open DNS settings at your provider. Use DNS-only routing; leave email records unchanged.</p>
                            <div class="overflow-x-auto"><table><thead><tr><th>Type</th><th>Name</th><th>Value</th></tr></thead><tbody>
                            @foreach($domainConnectionRecords->get($domain->id, []) as $record)
                                <tr><td>{{ $record['type'] }}</td><td><code>{{ $record['name'] }}</code><button type="button" class="ml-2 underline" data-domain-copy="{{ $record['name'] }}" aria-label="Copy {{ $record['type'] }} name">Copy</button></td><td><code>{{ $record['value'] }}</code><button type="button" class="ml-2 underline" data-domain-copy="{{ $record['value'] }}" aria-label="Copy {{ $record['type'] }} value">Copy</button></td></tr>
                            @endforeach
                            </tbody></table></div>
                            <p class="text-sm">Using Cloudflare? Choose DNS only for the website CNAME. For a root domain or another proxy, ask us to handle setup.</p>
                        </details>
                        @if($domain->last_error)<p class="my-3 text-sm text-amber-900" role="status">{{ $domain->last_error }}</p>@endif
                        <div class="eb-domain-actions">
                            <form method="POST" action="{{ route('managed-website.domains.verify', ['domain' => $domain, 'tenant' => $tenant->slug]) }}">@csrf<button class="eb-admin-button" type="submit">Check connection</button></form>
                            @if($domain->status === 'verified')<form method="POST" action="{{ route('managed-website.domains.activate', ['domain' => $domain, 'tenant' => $tenant->slug]) }}">@csrf<button class="eb-admin-button eb-admin-button--primary" type="submit">Activate domain</button></form>@endif
                            <form method="POST" action="{{ route('managed-website.domains.request', ['tenant' => $tenant->slug]) }}">@csrf<input type="hidden" name="domain" value="{{ $domain->hostname }}"><button class="eb-admin-button" name="assistance" value="1" type="submit">Handle this for me</button></form>
                            <form method="POST" action="{{ route('managed-website.domains.cancel', ['domain' => $domain, 'tenant' => $tenant->slug]) }}" onsubmit="return confirm('Cancel this domain setup?')">@csrf<button class="eb-admin-button" type="submit">Cancel setup</button></form>
                        </div>
                    @else
                        <div class="eb-domain-actions">
                            <a class="eb-admin-button" href="https://{{ $domain->hostname }}" target="_blank" rel="noopener">Open site</a>
                            <button class="eb-admin-button" type="button" data-domain-copy="https://{{ $domain->hostname }}">Copy</button>
                            @if(($canEditAddress ?? false) && !$domain->is_primary)
                                <form method="POST" action="{{ route('managed-website.domains.primary', ['tenant' => $tenant->id]) }}">@csrf<button class="eb-admin-button" type="submit" name="domain_id" value="{{ $domain->id }}">Make primary</button></form>
                            @endif
                            <form method="POST" action="{{ route('managed-website.domains.deactivate', ['domain' => $domain, 'tenant' => $tenant->slug]) }}" onsubmit="return confirm('Disable this custom domain? Your Everbranch address will still work.')">@csrf<button class="eb-admin-danger" type="submit">Disconnect</button></form>
                        </div>
                    @endif
                    @if(!empty($moveTargets) && $moveTargets->isNotEmpty())@include('managed-website.domain-move')@endif
                </article>
            @endforeach
            @if(($canEditAddress ?? false) && $site->domains->contains('status', 'disabled'))
                <details class="mt-2" @if($domainMoves->filter()->isNotEmpty()) open @endif>
                    <summary class="cursor-pointer py-3 text-sm font-semibold text-emerald-900">Disconnected domains</summary>
                    @foreach($site->domains->where('status', 'disabled') as $domain)
                        <article class="eb-domain-record">
                            <div class="eb-domain-record-head flex-wrap gap-2">
                                <strong>{{ $domain->hostname }}</strong>
                                <form method="POST" action="{{ route('managed-website.domains.request', ['tenant' => $tenant->id]) }}">@csrf
                                    <button class="eb-admin-button" type="submit" name="domain" value="{{ $domain->hostname }}">Reconnect</button>
                                </form>
                            </div>
                            @if($moveTargets->isNotEmpty())@include('managed-website.domain-move')@endif
                        </article>
                    @endforeach
                </details>
            @endif
        @endif
        <p data-domain-copy-status class="text-sm" role="status" aria-live="polite"></p>
        @unless($privateTrial ?? false)
            <details class="eb-domain-safety"><summary>Moving a domain?</summary><p>Choose a published site you own, then verify your DNS records. For another owner or a site that is missing, <a class="font-semibold underline" href="{{ route('account-help.index', ['tenant' => $tenant->id]) }}">request a review in Help</a>.</p></details>
        @endunless
    </div>
</details>
<script>
(() => {
    const guide = document.getElementById('website-domains');
    if (!guide) return;
    const open = () => {
        guide.open = true;
        guide.scrollIntoView({block:'start'});
    };
    document.querySelectorAll('a[href="#website-domains"]').forEach(link => link.addEventListener('click', open));
    if (location.hash === '#website-domains') open();
    const form = guide.querySelector('[data-address-check]');
    if (!form) return;
    const toggle = guide.querySelector('[data-change-address]');
    const field = form.querySelector('[name="address"]');
    const preview = form.querySelector('#address-preview');
    toggle.addEventListener('click', () => {
        form.hidden = !form.hidden;
        toggle.setAttribute('aria-expanded', String(!form.hidden));
        if (!form.hidden) field.select();
    });
    if (!form.hidden) field.focus();
    let timer;
    field.addEventListener('input', () => {
        clearTimeout(timer);
        const label = field.value.trim().toLowerCase();
        const address = label + '.' + preview.dataset.baseDomain;
        preview.textContent = label ? address : 'Enter a name for your website.';
        if (!label || !field.validity.valid) return;
        timer = setTimeout(async () => {
            const url = new URL(form.dataset.addressCheck, location.origin);
            url.searchParams.set('address', label);
            try {
                const result = await fetch(url, {credentials:'same-origin', cache:'no-store', headers:{Accept:'application/json'}});
                if (!result.ok) return;
                const checked = await result.json();
                if (checked.address === field.value.trim().toLowerCase()) {
                    preview.textContent = address + (checked.available ? ' is available.' : ' is unavailable. Try another name.');
                }
            } catch { /* Saving checks availability again. */ }
        }, 280);
    });
})();
document.querySelectorAll('[data-domain-copy]').forEach(button => button.addEventListener('click', async () => {
    const status = document.querySelector('[data-domain-copy-status]');
    try { await navigator.clipboard.writeText(button.dataset.domainCopy); status.textContent = 'Copied.'; }
    catch { status.textContent = 'Copy unavailable. Select the record text and copy it.'; }
}));
document.querySelectorAll('[data-domain-status-url]').forEach(record => {
    let stopped = false;
    const stop = (message, label = 'Review domains') => {
        stopped = true;
        const progress = record.querySelector('[data-domain-progress]');
        if (progress) progress.textContent = message;
        const recovery = record.querySelector('[data-domain-recovery]');
        if (recovery) {
            recovery.hidden = false;
            recovery.querySelector('[data-domain-recovery-label]').textContent = label;
        }
    };
    const poll = async () => {
        if (stopped || !record.isConnected) return;
        if (!document.hidden) {
            const controller = new AbortController();
            const timeout = setTimeout(() => controller.abort(), 10000);
            try {
                const response = await fetch(record.dataset.domainStatusUrl, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' }, signal: controller.signal });
                if ([401,419].includes(response.status)) { stop('Sign in to check this domain. Your saved setup is unchanged.', 'Sign in'); return; }
                if (response.status === 403) { stop('Your access changed. Review Website to check this domain.'); return; }
                if (response.status === 404) { stop('This domain connection is no longer available. Review your domains.'); return; }
                if (response.status === 423) { stop('Domain setup is paused. Your saved connection is unchanged.'); return; }
                if (response.ok) {
                    const state = await response.json();
                    if (state?.status === 'active') { stopped = true; location.reload(); return; }
                    if (state?.status === 'disabled') { stop('This domain connection is disabled. Review your domains to reconnect.'); return; }
                    const progress = record.querySelector('[data-domain-progress]');
                    if (progress && typeof state?.message === 'string') progress.textContent = state.message;
                }
            } catch { /* A temporary outage leaves the same connection pending. */ }
            finally { clearTimeout(timeout); controller.abort(); }
        }
        setTimeout(poll, 15000);
    };
    setTimeout(poll, 15000);
});
</script>
