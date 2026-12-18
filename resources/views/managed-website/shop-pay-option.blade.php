@if($shopPayReady ?? false)
<label style="display:block;margin:18px 0">Payment method<select name="payment_provider" style="display:block;width:100%;padding:12px;margin-top:6px"><option value="stripe">Cards, Apple Pay or Google Pay</option><option value="shop_pay">Shop Pay · shipping or pickup</option></select></label>
@endif
@if($rewardOffer ?? null)
    <label style="display:block;padding:12px 0">
        <input type="checkbox" name="reward_quote" style="display:inline-block;width:1.2em;height:1.2em;vertical-align:middle" value="{{ $rewardOffer['token'] }}">
        Use {{ '$'.number_format($rewardOffer['amount_cents'] / 100, 2) }} reward credit
        <span style="display:block;margin-top:6px">Items after credit {{ '$'.number_format($rewardOffer['net_cents'] / 100, 2) }}, before tax and shipping. Use your verified email and card checkout. Credit is held until you pay or the checkout is confirmed cancelled or expired.</span>
    </label>
@endif
