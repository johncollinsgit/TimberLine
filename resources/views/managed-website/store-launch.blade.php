@php
    $launch = app(\App\Services\ManagedWebsite\StoreReadiness::class);
    $progress = $launch->forTenant($tenant);
    $owner = auth()->user()->is_active && auth()->user()->hasVerifiedEmail()
        && auth()->user()->tenants()->where('tenants.id', $tenant->id)->wherePivot('role', 'owner')->wherePivot('membership_active', true)->exists();
    $editable = $owner && app(\App\Services\ManagedWebsite\ManagedWebsiteSelfServicePolicy::class)->draftEditable($tenant);
    $params = ['tenant' => $tenant->slug];
    $change = route('managed-website.store-launch', $params);
    $shippingSetup = route('managed-website.commerce.shipping', $params);
    $testOrder = $progress['test'];
    $choice = $progress['method'];
    $control = 'w-full min-w-0 min-h-11 rounded-xl border border-zinc-300 bg-white px-3 text-base';
    $button = 'eb-admin-button min-h-11 w-full justify-center sm:w-auto';
    $link = 'inline-flex min-h-11 items-center font-semibold underline';
@endphp
<section id="store-launch" class="min-w-0 space-y-4 scroll-mt-24" aria-labelledby="launch-title">
    <div class="eb-section-heading"><h2 id="launch-title">Taking orders</h2></div>
    <ol class="grid gap-2 text-sm sm:grid-cols-2 xl:grid-cols-4">
        @foreach(['Private draft', 'Website published', 'Checkout ready', 'Accepting orders'] as $step)
            <li class="rounded-xl border p-3 {{ $step === $progress['state'] ? 'border-emerald-800 bg-emerald-50 font-bold text-emerald-950' : 'border-zinc-200 bg-white text-zinc-600' }}" @if($step === $progress['state']) aria-current="step" @endif>
                {{ $loop->iteration }}. {{ $step }} @if($step === $progress['state']) · Current @endif
            </li>
        @endforeach
    </ol>
    @if($owner && !$privateTrial && app(\App\Services\ManagedWebsite\WebsiteProductReviews::class)->enabled($site))
        <a class="{{ $link }}" href="{{ route('managed-website.store-reviews.index', $params) }}">Moderate product reviews</a>
    @endif
    @if($errors->any())<p class="text-sm text-red-800" role="alert">{{ $errors->first() }}</p>@endif
    <div class="grid gap-3 text-sm md:grid-cols-2">
        <article class="eb-admin-panel min-w-0 space-y-3 rounded-[20px] p-5">
            <h3 class="font-semibold">How will customers get their orders?</h3>
            @if($editable && !$progress['opened'])
                <form method="post" action="{{ $change }}" class="space-y-3">
                    @csrf
                    <select name="method" class="{{ $control }}" aria-label="Fulfillment method">
                        <option value="pickup" @selected($choice === 'pickup')>Local pickup</option>
                        <option value="ship" @selected($choice === 'ship')>US shipping</option>
                        <option value="both" @selected($choice === 'both')>Local pickup and US shipping</option>
                    </select>
                    @if($testOrder)<p>Changing this choice clears your test order.</p>@endif
                    <button name="action" value="method" class="{{ $button }}">Save fulfillment method</button>
                </form>
            @else
                <p>{{ ['pickup' => 'Local pickup', 'ship' => 'US shipping', 'both' => 'Local pickup and US shipping'][$choice] }}</p>
            @endif
            @if($privateTrial)<p>Activate your plan before connecting your location and payment account.</p>@endif
            <ul class="space-y-2">
                @foreach(array_filter([
                    [$choice === 'ship' ? 'Ship-from address' : ($choice === 'both' ? 'Pickup and ship-from address' : 'Pickup address'), $progress['origin'], $shippingSetup.'#shipping-origin'],
                    $progress['shipping'] ? ['Product weights', $progress['weights'], route('managed-website.products.shipping-weights', $params)] : null,
                    $progress['shipping'] ? ['Package dimensions and weight limits', $progress['packages'], $shippingSetup.'#shipping-packages'] : null,
                    $progress['shipping'] ? ['Carrier services and destinations', $progress['services'], $shippingSetup.'#shipping-policy'] : null,
                ]) as [$label, $done, $url])
                    <li>
                        @if(!$privateTrial && $editable)<a class="{{ $link }}" href="{{ $url }}">{{ $label }}</a>@else{{ $label }}@endif
                        · {{ $done ? 'Ready' : 'Needs setup' }}
                    </li>
                @endforeach
            </ul>
            @if($progress['shipping'] && !$progress['services'])
                <p>Connect your carrier, choose production services and destinations, then use the published cart to find rates for a US address. Stop before payment.</p>
            @endif
        </article>
        <article class="eb-admin-panel min-w-0 space-y-3 rounded-[20px] p-5">
            <h3 class="font-semibold">Payments and order updates</h3>
            <p>{{ $progress['inventory'] ? 'An active product is in stock.' : 'Make a priced product active and check available stock before opening checkout.' }}</p>
            @if($privateTrial)
                <p>After activation, verify your business and bank details with Stripe and review tax settings.</p>
            @elseif($progress['payments'])
                <p>Payment account and tax checks passed.</p>
            @else
                @foreach($progress['checklist']['items'] as $item)
                    <p>{{ $item['detail'] }} @if($editable)<a class="{{ $link }}" href="{{ $item['owner_action'] ? route('tenant-payments.index', $params) : $item['url'] }}">{{ $item['action'] }}</a>@endif</p>
                @endforeach
            @endif
            @if($progress['notifications'])
                <p>Order confirmation emails are configured.</p>
            @else
                <p>Order confirmation and shipping emails need a verified sender and a working public link.</p>
                <a href="{{ route('legal.support') }}" class="{{ $link }}">Ask about order emails</a>
            @endif
        </article>
        <article class="eb-admin-panel min-w-0 space-y-3 rounded-[20px] p-5">
            <h3 class="font-semibold">Private test order</h3>
            <p>Try a purchase with your catalog prices and stock. This simulation skips taxes, postage, payment and emails. It creates no real order or inventory hold.</p>
            @if($testOrder)
                <p class="break-words font-medium">{{ $testOrder['quantity'] }} × {{ $testOrder['item'] }} · {{ $testOrder['fulfillment'] === 'ship' ? 'US shipping' : 'Local pickup' }}</p>
                <p>Item subtotal · USD {{ number_format($testOrder['subtotal_cents'] / 100, 2) }}</p>
                <p role="status">{{ ['review' => 'Review your test order.', 'placed' => 'Test order confirmed. Prepare the items for your customer.', 'fulfilled' => 'Test order complete.'][$testOrder['stage']] }}</p>
                @if($editable && !$progress['opened'])
                    <form method="post" action="{{ $change }}" class="space-y-2">
                        @csrf
                        <input type="hidden" name="test_id" value="{{ $testOrder['id'] }}">
                        @if($testOrder['stage'] === 'review')
                            <button class="{{ $button }}" name="action" value="place">Place test order</button>
                        @elseif($testOrder['stage'] === 'placed')
                            <button class="{{ $button }}" name="action" value="fulfill">{{ $testOrder['fulfillment'] === 'ship' ? 'Mark test order shipped' : 'Mark test order picked up' }}</button>
                        @endif
                        <button class="block min-h-11 font-medium underline" name="action" value="reset">Start over</button>
                    </form>
                @endif
            @elseif($editable && !$progress['opened'])
                @php($choices = $launch->stockedVariants($site, true)->limit(100)->get())
                @if($choices->isEmpty())
                    <p>Add a physical product with a price and available stock. Drafts work too.</p>
                @else
                    <form method="post" action="{{ $change }}" class="space-y-3">
                        @csrf
                        <label class="block">Product
                            <select class="{{ $control }}" name="variant_id" required>
                                @foreach($choices as $option)
                                    <option value="{{ $option->id }}">{{ $option->product->title }} · {{ $option->title }} · USD {{ number_format($option->price_cents / 100, 2) }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="block">Quantity<input class="{{ $control }}" type="number" min="1" max="20" name="quantity" value="1" required></label>
                        <label class="block">Delivery
                            <select class="{{ $control }}" name="fulfillment">
                                @if($choice !== 'ship')<option value="pickup">Local pickup</option>@endif
                                @if($choice !== 'pickup')<option value="ship">US shipping</option>@endif
                            </select>
                        </label>
                        <button class="{{ $button }}" name="action" value="review">Review test order</button>
                    </form>
                @endif
            @endif
        </article>
        <article class="eb-admin-panel min-w-0 space-y-3 rounded-[20px] p-5">
            <h3 class="font-semibold">{{ $progress['accepting'] ? 'Checkout is open' : 'Checkout is closed' }}</h3>
            <p>Publishing makes the website visible. Only the owner can start taking orders after setup, a test order and pilot approval.</p>
            @if($editable && $progress['opened'])
                <form method="post" action="{{ $change }}">@csrf<button class="{{ $button }}" name="action" value="pause">Pause new orders</button></form>
            @elseif($editable && $progress['ready'] && $progress['pilot'] && $progress['rehearsed'])
                <form method="post" action="{{ $change }}" class="space-y-3">
                    @csrf
                    <input type="hidden" name="test_id" value="{{ $testOrder['id'] }}">
                    <label class="block"><input required type="checkbox" name="confirm_open" value="1"> I’m ready for real orders and payments.</label>
                    <button class="{{ $button }}" name="action" value="open">Start accepting orders</button>
                </form>
            @elseif(!$progress['pilot'])
                <a href="{{ route('legal.support') }}" class="{{ $link }}">Ask about pilot access</a>
            @endif
        </article>
    </div>
</section>
