@if($shippingHealth ?? null)
<section class="rounded-2xl border bg-white p-6">
    <h2 class="text-lg font-bold">Shipping setup checks</h2>
    <p class="mt-2 text-sm text-zinc-600">{{ $shippingHealth['shipping_enabled'] ? 'Carrier rollout is enabled for this workspace.' : 'Carrier rollout is paused.' }} Physical printer, carrier, tax, and settlement checks are still required before launch.</p>
    <dl class="mt-5 grid gap-4 md:grid-cols-2">@foreach($shippingHealth['checks'] as $check)<div class="rounded-lg border p-3"><dt class="font-semibold">{{ $check['label'] }} <span class="text-xs {{ $check['ready'] ? 'text-emerald-800' : 'text-amber-800' }}">{{ $check['ready'] ? 'Configured' : 'Needs attention' }}</span></dt><dd class="mt-2 text-sm text-zinc-600">{{ $check['detail'] }}</dd></div>@endforeach</dl>
    <p class="mt-4 text-sm">{{ $shippingHealth['unresolved_shipments'] }} unresolved postage operations · {{ $shippingHealth['notification_issues'] }} notification issues.</p>
    <p class="mt-2 text-xs text-zinc-600">Last verified carrier tracking update: {{ $shippingHealth['last_tracking_update'] ?: 'None recorded' }}.</p>
    <a class="mt-4 inline-block font-semibold text-emerald-800 underline" href="{{ route('managed-website.printing.settings') }}">Set up printers and run a no-postage test</a>
</section>
<section class="rounded-2xl border bg-white p-6">
    <h2 id="shipping-account" class="text-lg font-bold">Tenant-owned carrier account</h2>
    <p class="mt-2 text-sm text-zinc-600">Save this store’s EasyPost key and webhook secret. A new credential set is used for new rates; existing shipments keep their original account for recovery. Saving credentials does not purchase postage or enable checkout.</p>
    @if($shippingHealth['connection_label'])<p class="mt-3 text-sm">Current credential set: {{ $shippingHealth['connection_label'] }}</p>@endif
    <p class="mt-3"><a class="font-semibold text-emerald-800 underline" href="{{ route('workspace-settings.easypost', ['tenant' => $tenant->slug]) }}">Review EasyPost account and billing responsibility</a></p>
    @include('workspace-settings.easypost-form', ['formAction' => route('managed-website.commerce.shipping.connection.store', ['tenant' => $tenant->slug])])

</section>
@endif
