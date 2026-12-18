@php $purchaseScope = request()->attributes->get('multiple_workspaces') ? ['tenant_id' => $tenant->id] : ['tenant' => $tenant->slug]; @endphp
<x-layouts::app :title="__('Your plan')">
    <main class="mx-auto max-w-4xl space-y-6 p-4 text-zinc-900 md:p-8">
        <h1 class="text-2xl font-semibold">{{ $paid ? 'Plan active' : ($purchased ? 'Your subscription' : (data_get($trial ?? [], 'state') === 'active' ? 'Your trial' : 'Review your plan')) }}</h1>
        <p class="mt-2 text-sm">{{ $offer['name'] }} @unless($purchased) · U.S. businesses only · Prices in USD @endunless</p>
        @if($store)
            <p class="mt-2 text-sm">{{ config('product_surfaces.public_plans.cards.store.support') }} <a class="underline" href="{{ route('platform.plans') }}">Compare plans</a></p>
        @endif
        @if(session('status'))<p role="status">{{ session('status') }}</p>@endif
        @if(session('status_error'))<p role="alert" class="rounded-xl bg-amber-50 p-4">{{ session('status_error') }}</p>@endif
        @if($errors->any())<div role="alert" class="rounded-xl bg-amber-50 p-4">{{ $errors->first() }}</div>@endif
        @unless($purchased)@include('onboarding.partials.trial-status', ['showTrialAction' => false, 'showTrialPreview' => true])@endunless
        @if($purchased)
            <section class="rounded-[20px] border border-zinc-200 bg-white p-6">
                @if($paid)
                <h2 class="text-xl font-semibold">{{ $store ? 'Continue with your website' : 'Build your website' }}</h2>
                <p class="my-4">@if($store)Your plan is active. Online orders require pilot approval.@else Your subscription is active. Publishing and accepting customer payments are separate steps.@endif</p>
                @if($store)
                    <a class="fb-btn fb-btn-primary" href="{{ route('managed-website.index', $purchaseScope) }}">Continue with your store</a>
                @else
                <form method="post" action="{{ route('self-service.purchase.branches', $purchaseScope) }}">
                    @csrf @method('PUT')<input type="hidden" name="branches[]" value="managed_website">
                    <button type="submit" class="fb-btn fb-btn-primary"><x-everbranch.action-leaf />Build website</button>
                </form>
                @endif
                <p class="mt-4 text-sm text-zinc-600">Custom domains connect from Website / Domains.</p>
                @else
                    <h2 class="text-xl font-semibold">Check your billing</h2>
                    <p class="my-4">Update your payment method or review invoices to restore publishing.</p>
                @endif
                <form method="post" action="{{ route('self-service.purchase.portal', $purchaseScope) }}" class="mt-5">
                    @csrf<button type="submit" class="fb-btn fb-btn-secondary"><x-everbranch.action-leaf />Manage billing</button>
                </form>
            </section>
            @if($paid && !$store)
            <details class="rounded-[20px] border border-zinc-200 bg-white p-6">
                <summary class="cursor-pointer font-semibold">Add included branches</summary>
                <form method="post" action="{{ route('self-service.purchase.branches', $purchaseScope) }}" class="mt-5 space-y-4">
                    @csrf @method('PUT')
                    @foreach($modules as $module)<label class="flex gap-3"><input name="branches[]" type="checkbox" value="{{ $module['key'] }}">{{ $module['display_name'] }}</label>@endforeach
                    <button type="submit" class="fb-btn fb-btn-primary"><x-everbranch.action-leaf />Add branches</button>
                </form>
            </details>
            @endif
        @else
            <section id="activate-plan" class="rounded-[20px] border border-zinc-200 bg-white p-6">
                <h2 class="text-xl font-semibold">{{ $store ? 'Review Store plan' : 'Activate plan' }}</h2>
                <p class="mt-2 text-sm text-zinc-600">@if($store)Activate to publish and connect a domain. Cancel anytime. Access lasts through the paid month. <strong>Online orders require pilot approval.</strong>@else Pay only when you choose to activate. Publishing and domains require an active plan.@endif</p>
                <dl class="my-5 space-y-4">
                    <div class="flex justify-between"><dt>Setup</dt><dd>@if($store)No setup fee@else${{ number_format($quote['setup_cents'] / 100, 2) }}@endif</dd></div>
                    <div class="flex justify-between"><dt>Monthly</dt><dd>${{ number_format($quote['monthly_cents'] / 100, 2) }}</dd></div>
                    <div class="flex justify-between border-t pt-4 font-semibold"><dt>{{ $store ? 'First month' : 'Setup + first month' }}</dt><dd>${{ number_format($quote['subtotal_cents'] / 100, 2) }}</dd></div>
                </dl>
                <p class="text-sm text-zinc-600">Before applicable tax, calculated at secure checkout. {{ $quote['usage_note'] }}</p>
                <details class="my-5">
                    <summary class="cursor-pointer text-sm font-semibold">Included tools</summary>
                    <div class="mt-3 flex flex-wrap gap-2" aria-label="Included tools">
                        @foreach($modules as $module)@if(in_array($module['key'], $selected, true))<span class="rounded-full bg-emerald-50 px-3 py-2 text-sm">{{ $module['display_name'] }}</span>@endif @endforeach
                    </div>
                    @if($store)<p class="mt-3 text-sm">@include('onboarding.partials.store-access')</p>@endif
                </details>
                @unless($pending || $store)<a class="text-sm underline" href="{{ route('platform.build') }}">Change template</a>@endunless
                @if($pending)
                    <div class="my-5 rounded-xl bg-emerald-50 p-4" data-purchase-pending data-status-url="{{ route('self-service.purchase.status', $purchaseScope, false) }}">
                        <p role="status" data-payment-status>Waiting for payment confirmation.</p>
                        <p class="mt-2 text-sm">Your saved checkout will be reused. Returning here does not create a second charge.</p>
                        @unless($store)<p class="mt-2 text-sm">Add more included branches after payment.</p>@endunless
                        <p hidden data-payment-recovery class="mt-3"><a class="fb-btn fb-btn-secondary" href="{{ route('self-service.purchase', $purchaseScope) }}"><x-everbranch.action-leaf /><span data-payment-recovery-label>Check payment</span></a></p>
                    </div>
                @endif
                @if($store && !$ready)
                    <p class="my-5 rounded-xl bg-amber-50 p-4" role="status">Store checkout is not open yet. Your private work stays saved. You can review your drafts or ask us about activation.</p>
                    <a class="fb-btn fb-btn-secondary" href="{{ route('platform.contact', ['intent' => 'walkthrough']) }}">Ask about activation</a>
                @else
                <form method="post" action="{{ route('self-service.purchase.checkout', $purchaseScope) }}" class="mt-6 space-y-5">
                    @csrf
                    <input type="hidden" name="quote_hash" value="{{ $quote['quote_hash'] }}">
                    @foreach($selected as $key)<input type="hidden" name="branches[]" value="{{ $key }}">@endforeach
                    <label class="flex gap-3 text-sm"><input name="terms_accepted" type="checkbox" value="1" required> <span>I accept the <a class="underline" href="{{ route('legal.terms') }}" target="_blank" rel="noopener">service terms</a>, @unless($store)${{ number_format($quote['setup_cents'] / 100, 2) }} setup, @endunless${{ number_format($quote['monthly_cents'] / 100, 2) }}/month recurring service, applicable tax, and disclosed usage fees.</span></label>
                    @if($ready)<button class="fb-btn fb-btn-primary" type="submit"><x-everbranch.action-leaf />{{ $pending ? 'Resume checkout' : 'Activate plan' }}</button>
                    @else<p class="rounded-xl bg-amber-50 p-4" role="status">Payments are temporarily unavailable. Your choices are saved; try again shortly.</p>@endif
                </form>
                @endif
            </section>
        @endif
    </main>
    <script>
    (() => {
        const panel = document.querySelector('[data-purchase-pending]');
        if (!panel) return;
        const recover = (message, signIn = false) => {
            panel.querySelector('[data-payment-status]').textContent = message;
            const action = panel.querySelector('[data-payment-recovery]');
            if (action) {
                action.hidden = false;
                if (signIn) action.querySelector('[data-payment-recovery-label]').textContent = 'Sign in';
            }
        };
        let checks = 0;
        const check = async () => {
            if (++checks > 24) { recover('Confirmation is taking longer. Refresh this page to check again; your checkout is saved.'); return; }
            const controller = new AbortController();
            const timeout = setTimeout(() => controller.abort(), 10000);
            try {
                const response = await fetch(panel.dataset.statusUrl, {headers: {'Accept': 'application/json'}, credentials: 'same-origin', cache: 'no-store', signal: controller.signal});
                if (response.status === 401 || response.status === 419) { recover('Sign in to check your saved checkout.', true); return; }
                if (response.ok) {
                    const status = await response.json();
                    // Ending a pending attempt is not paid evidence. The same
                    // owned plan GET decides whether to show billing recovery.
                    if (status?.paid === true || status?.pending === false) { location.reload(); return; }
                }
            } catch (_) {}
            finally { clearTimeout(timeout); controller.abort(); }
            setTimeout(check, 5000);
        };
        setTimeout(check, 2000);
    })();
    </script>
</x-layouts::app>
