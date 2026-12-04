<x-layouts::app title="EasyPost shipping account">
<div class="ws-settings">
    <a class="font-semibold underline" href="{{ route('workspace-settings.index', ['tenant' => $tenant->slug, 'category' => 'integrations']) }}">← Integrations</a>
    @include('workspace-settings.header', ['heading' => 'EasyPost shipping account', 'description' => 'Manage the carrier credentials used for this workspace’s rates and parcel labels.'])
    <section class="mt-5 rounded-2xl border bg-white p-5" aria-labelledby="carrier-readiness">
        <h2 id="carrier-readiness" class="text-xl font-bold">Account readiness</h2>
        @if($connection?->ownership_review)
            <p role="status" class="mt-3 rounded-lg bg-amber-50 p-3 text-sm text-amber-950">{{ $connection->ownership_review === 'shared_key' ? 'Account ownership needs review. This key was associated with multiple workspaces.' : 'These saved credentials could not be read.' }} Save a fresh key issued for this workspace to resume new rates and postage.</p>
        @endif
        <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-2">
            <div><dt class="font-semibold">Current credentials</dt><dd>{{ $connection?->external_account_label ?: 'No credential set saved' }}@if($connection) · {{ str($connection->status)->headline() }}@endif</dd></div>
            <div><dt class="font-semibold">Saved key mode</dt><dd>{{ str(data_get($connection?->metadata, 'native_shipping.mode', 'Unspecified'))->headline() }}</dd></div>
            <div><dt class="font-semibold">Last native rate check</dt><dd>@if($verified = data_get($connection?->metadata, 'native_shipping.verified_at')){{ $verified }} · {{ str(data_get($connection?->metadata, 'native_shipping.verified_mode', 'unspecified'))->headline() }}@else Awaiting a matching carrier rate @endif</dd></div>
            <div><dt class="font-semibold">Native label purchases</dt><dd>{{ $rolloutEnabled ? 'Workspace rollout enabled. Each order must qualify.' : 'Paused for this workspace' }}</dd></div>
        </dl>
        <p class="mt-4 text-sm">This workspace’s EasyPost account supplies its carrier rates and pays its postage. Confirm the wallet, ship-from address and carrier accounts in EasyPost. Saving a key leaves purchase approval unchanged.</p>
        <p class="mt-3 flex flex-wrap gap-4 text-sm font-semibold text-emerald-800">
            @if($nativeSetup)<a class="underline" href="{{ route('managed-website.commerce.shipping', ['tenant' => $tenant->slug]) }}">Open native shipping setup</a>@endif
            <a class="underline" href="https://docs.easypost.com/docs/authentication" target="_blank" rel="noopener noreferrer">EasyPost key setup</a>
            <a class="underline" href="https://docs.easypost.com/docs/webhooks" target="_blank" rel="noopener noreferrer">EasyPost webhook setup</a>
        </p>
    </section>
    <section class="mt-4 rounded-2xl border bg-white p-5" aria-labelledby="manage-credentials">
        <h2 id="manage-credentials" class="text-xl font-bold">{{ $connection ? 'Replace credentials' : 'Connect this workspace' }}</h2>
        <p class="mt-2 text-sm">Use a key belonging to {{ $tenant->name }}. New rate requests use the most recently saved account. Existing shipments retain their original credential set for recovery and reprints.</p>
        @include('workspace-settings.easypost-form', ['formAction' => route('workspace-settings.easypost.save', ['tenant' => $tenant->slug])])
    </section>
</div>
</x-layouts::app>
