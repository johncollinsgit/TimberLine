@php
    $rewardPolicy = \App\Services\Marketplace\PilotPolicy::current();
    $example = \App\Services\Marketplace\MarketplaceRates::saleFees(1200, 1, false, $rewardPolicy);
    $dollars = static fn (int $amount) => '$'.number_format($amount / 100, 2);
@endphp
<dialog id="maker-rewards" aria-labelledby="reward-heading" class="reward-guide"
    data-commission="{{ $rewardPolicy['standard_bps'] }}" data-processing="{{ $rewardPolicy['processing_bps'] }}" data-fixed="{{ $rewardPolicy['processing_cents'] }}">
    <header>
        <div>
            <h2 id="reward-heading">Shop rewards</h2>
            <p class="reward-preview">Preview only · Rewards are off</p>
        </div>
        <form method="dialog"><button class="button secondary compact" autofocus>Close</button></form>
    </header>
    <fieldset class="reward-kind">
        <legend class="sr-only">Reward type</legend>
        <div class="reward-rates">
            <label><input type="radio" name="reward-kind" value="coupon" checked><span>% off next order</span></label>
            <label><input type="radio" name="reward-kind" value="credit" data-credit><span>Store credit</span></label>
        </div>
    </fieldset>
    <div class="reward-intro">
        <div data-coupon-intro>
            <strong>5% off their next order from your shop</strong>
            <p>On a $20 order, your shopper pays $19. You cover the $1 discount when they use the offer.</p>
        </div>
        <div data-credit-intro hidden>
            <strong>Credit to spend at your shop</strong>
            <p>On a $12 sale at 5%, your shopper earns 60¢. You keep {{ $dollars($example['maker_cents'] - 60) }} after standard fees. With rewards off, you keep {{ $dollars($example['maker_cents']) }}.</p>
        </div>
    </div>
    <details>
        <summary><span class="reward-show">Try the rewards calculator</span><span class="reward-hide">Back to the example</span></summary>
        <div class="reward-fields">
            <label class="reward-amount" data-next-field>
                <span>Next order</span>
                <span class="reward-usd"><span aria-hidden="true">$</span><input type="number" inputmode="decimal" min="0.01" max="99999.99" step=".01" required value="20.00" data-next></span>
            </label>
            <label class="reward-amount" data-sale-field hidden>
                <span>Today’s sale</span>
                <span class="reward-usd"><span aria-hidden="true">$</span><input type="number" inputmode="decimal" min="0.01" max="99999.99" step=".01" required value="12.00" data-sale></span>
            </label>
            <fieldset>
                <legend data-rate-label>Discount</legend>
                <div class="reward-rates">
                    @foreach([0, 3, 5, 10] as $rate)
                        <label>
                            <input type="radio" name="reward-rate" value="{{ $rate }}" data-rate @checked($rate === 5)>
                            <span>{{ $rate ? $rate.'%' : 'Off' }}</span>
                        </label>
                    @endforeach
                </div>
            </fieldset>
            <div data-month-field hidden>
                <label class="reward-check"><input type="checkbox" data-limit>Set a monthly maximum</label>
                <div data-limit-fields hidden>
                    <label class="reward-amount">
                        <span>Most I’ll give this month</span>
                        <span class="reward-usd"><span aria-hidden="true">$</span><input type="number" inputmode="decimal" min="0.01" max="99999.99" step=".01" value="50.00" required data-cap></span>
                    </label>
                    <label class="reward-check"><input type="checkbox" data-near>Try a month with 25¢ left</label>
                </div>
            </div>
        </div>
        <p class="reward-note">One standard order before tax and shipping.</p>
        <div aria-live="polite" aria-atomic="true">
            <p data-issue hidden></p>
            <div data-estimate>
                <dl>
                    <div><dt data-reward-label>Shopper saves</dt><dd data-earned></dd></div>
                    <div data-next-price><dt>Shopper pays</dt><dd data-paid></dd></div>
                    <div><dt>Marketplace fee</dt><dd data-commission-fee></dd></div>
                    <div><dt>Payment processing</dt><dd data-processing-fee></dd></div>
                    <div><dt>You keep</dt><dd data-payout></dd></div>
                </dl>
                <p data-explainer></p>
            </div>
        </div>
    </details>
</dialog>
