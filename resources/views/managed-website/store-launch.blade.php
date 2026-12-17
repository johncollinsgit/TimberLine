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
                <p>Payment and tax settings are configured. Confirm the tax amount on a provider test order before launch.</p>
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
            <p>Practice with your catalog prices and available stock. This creates no real order, charge or inventory hold.</p>
            <p>Separately verify payment, tax, refund and email delivery with your providers. @if($progress['shipping'])Shipping rates, labels and carrier handoff also need separate checks.@endif</p>
            @if($testOrder && !isset($testOrder['id'], $testOrder['quantity'], $testOrder['item'], $testOrder['fulfillment'], $testOrder['subtotal_cents']))
                <p>Earlier test details are unavailable. Review another item before reopening checkout.</p>
            @endif
            @if(isset($testOrder['id'], $testOrder['quantity'], $testOrder['item'], $testOrder['fulfillment'], $testOrder['subtotal_cents']))
                <p class="break-words font-medium">{{ $testOrder['quantity'] }} × {{ $testOrder['item'] }} · {{ $testOrder['fulfillment'] === 'ship' ? 'US shipping' : 'Local pickup' }}</p>
                @if($progress['stale'])
                    <p role="alert">The item, price or available stock changed. Start over with a current product and quantity.</p>
                @else
                    @if($progress['practice'])
                        <p>Each · USD {{ number_format($progress['practice']['unit_cents'] / 100, 2) }}</p>
                        @if($progress['practice']['available'] !== null)
                            <p>{{ $progress['practice']['available'] }} available after holds. A sale would leave {{ $progress['practice']['remaining'] }} available.</p>
                        @else
                            <p>This product does not track stock.</p>
                        @endif
                        @if(!$progress['practice']['active'])
                            <p>Draft product. Make it active before opening checkout.</p>
                        @endif
                    @endif
                    <p>Item subtotal · USD {{ number_format($testOrder['subtotal_cents'] / 100, 2) }}</p>
                    <p role="status">{{ ['review' => 'Review your test order.', 'placed' => 'Test order confirmed. Practice preparing the items.', 'fulfilled' => 'Test order complete.'][$testOrder['stage']] }}</p>
                @endif
                @if($editable && !$progress['opened'])
                    <form method="post" action="{{ $change }}" class="space-y-2">
                        @csrf
                        <input type="hidden" name="test_id" value="{{ $testOrder['id'] }}">
                        @if(!$progress['stale'] && $testOrder['stage'] === 'review')
                            <button class="{{ $button }}" name="action" value="place">Place test order</button>
                        @elseif(!$progress['stale'] && $testOrder['stage'] === 'placed')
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
            @elseif($editable && $progress['ready'] && $progress['pilot'] && $progress['rehearsed'] && $progress['practice']['active'])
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
    @if($owner && !$privateTrial)
        @php($rewards = app(\App\Services\ManagedWebsite\WebsitePurchaseRewards::class)->settings($site))
        @if($rewards['eligible'] || $rewards['enabled'])
            <article class="eb-admin-panel min-w-0 space-y-3 rounded-[20px] p-5 text-sm" id="store-rewards">
                <h3 class="font-semibold">Store purchase rewards</h3>
                <p>Owner preference · {{ $rewards['enabled'] ? 'Opted in' : 'Off' }}</p>
                @if(!$rewards['rollout'])
                    <p>Everbranch has paused Store rewards. Saving a preference does not issue credit.</p>
                @endif
                @if($rewards['terms'])
                    @if($rewards['terms']['rate_bps'])
                        <p>Your {{ $rewards['custom'] ? 'Store' : 'published' }} rate is {{ number_format($rewards['terms']['rate_bps'] / 100, 2) }}%. Each new checkout uses the rate in effect when it starts.</p>
                    @endif
                    <p>Only verified shoppers with a customer account linked by the owner can earn on paid merchandise after discounts. Tax and shipping do not earn credit.</p>
                    <p>Refunded merchandise reverses credit. Check the order if the shopper spent credit or the refund does not identify how much was for merchandise.</p>
                @else
                    <p>Check your Rewards access and publish your program with order earning enabled.</p>
                    <a class="{{ $link }}" href="{{ route('legal.support') }}">Get help with reward settings</a>
                @endif
                @if($editable && $rewards['terms'] && (!$rewards['enabled'] || $rewards['custom']))
                    <form method="post" action="{{ $change }}" class="space-y-3">
                        @csrf
                        <input type="hidden" name="action" value="rewards">
                        <input type="hidden" name="reward_choice" value="on">
                        <input type="hidden" name="reward_revision" value="{{ $rewards['revision'] }}">
                        @if($rewards['custom'])
                            <label class="block">Store reward percentage
                                <input class="{{ $control }} sm:max-w-40" name="reward_rate" inputmode="decimal" type="number" min="0.01" max="100" step="0.01" required
                                    value="{{ is_scalar(old('reward_rate')) ? old('reward_rate') : ($rewards['terms']['rate_bps'] ? $rewards['terms']['rate_bps'] / 100 : '') }}">
                            </label>
                            <p>This rate applies only to your Everbranch Store. Other sales channels keep their own settings.</p>
                        @endif
                        <label class="block"><input type="checkbox" name="confirm_rewards" value="1" required> Apply this rate to eligible new Store orders when available.</label>
                        <button class="{{ $button }}">{{ $rewards['enabled'] ? 'Update Store rate' : 'Opt in to Store rewards' }}</button>
                    </form>
                @endif
                @if($editable && $rewards['enabled'])
                    <form method="post" action="{{ $change }}">
                        @csrf
                        <input type="hidden" name="action" value="rewards">
                        <input type="hidden" name="reward_choice" value="off">
                        <input type="hidden" name="reward_revision" value="{{ $rewards['revision'] }}">
                        <button class="{{ $button }}">Stop earning on new orders</button>
                    </form>
                    @php($credit = app(\App\Services\ManagedWebsite\WebsiteRewardRedemption::class)->settings($site))
                    <h4 class="font-semibold">Accept reward credit at checkout</h4>
                    <p>{{ $credit['active'] ? 'On' : ($credit['enabled'] ? 'Paused' : 'Off') }} · Verified, linked shoppers can use credit on eligible physical items with card payment. Credit reduces the item price before tax. Shipping charges stay the same.</p>
                    @if($credit['terms'])
                        <p>{{ $credit['terms']['partial'] ? 'Up to ' : '' }}{{ '$'.$credit['terms']['unit'] }} per checkout.
                            @if($credit['terms']['minimum_cents'])Minimum purchase {{ '$'.number_format($credit['terms']['minimum_cents'] / 100, 2) }}.@endif
                            @if($credit['terms']['exclude_sale'])Sale items excluded.@endif
                            At least $0.50 of merchandise must remain payable by card. Full refunds and confirmed unpaid cancellations return credit. Review partial refunds on the order.</p>
                    @else
                        <p>Check your Rewards program. An active storefront reward with compatible product rules is required.</p>
                    @endif
                    @if($credit['enabled'] || $credit['terms'])
                        <form method="post" action="{{ $change }}" class="space-y-3">
                            @csrf
                            <input type="hidden" name="action" value="redemption">
                            <input type="hidden" name="reward_choice" value="{{ $credit['enabled'] ? 'off' : 'on' }}">
                            <input type="hidden" name="reward_revision" value="{{ $credit['revision'] }}">
                            @if(!$credit['enabled'])
                                <label class="block"><input type="checkbox" name="confirm_rewards" value="1" required> Accept reward credit on eligible new card checkouts when available.</label>
                            @elseif(!$credit['active'] && $rewards['rollout'])
                                <p>After a change to the rules, turn acceptance off and review the current terms before enabling it again.</p>
                            @endif
                            <button class="{{ $button }}">{{ $credit['enabled'] ? 'Stop accepting credit on new orders' : 'Accept reward credit' }}</button>
                        </form>
                    @endif
                @endif
            </article>
        @endif
    @endif
</section>
