<form method="POST" action="{{ route('managed-website.store.checkout') }}" id="{{ $sawyer ? 'sn-checkout' : 'website-checkout' }}" class="cart-fields">
    @csrf
    @if(count($options) === 1)
        <input type="hidden" name="fulfillment_method" value="{{ $selected }}">
        <strong>{{ $options[$selected] }}</strong>
    @else
        <label>Delivery method
            <select name="fulfillment_method" required>
                @foreach($options as $value => $label)
                    <option value="{{ $value }}" @selected($selected === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
    @endif
    <label>Full name<input required name="name" autocomplete="name" maxlength="190" value="{{ $fieldValue('name') }}"></label>
    <label>Email<input required type="email" name="email" autocomplete="email" maxlength="190" value="{{ $fieldValue('email') }}"></label>
    <label>Phone (optional)<input type="tel" name="phone" autocomplete="tel" maxlength="80" value="{{ $fieldValue('phone') }}"></label>
    @if($canShip || isset($options['local_delivery']))
        @include('managed-website.shipping-fields')
    @endif
    <details @if($fieldValue('notes') || $fieldValue('preferred_at')) open @endif>
        <summary>Order notes and timing</summary>
        <label>Preferred time<input name="preferred_at" value="{{ $fieldValue('preferred_at') }}" placeholder="Tuesday morning"></label>
        <label>Order notes<textarea name="notes" rows="2">{{ $fieldValue('notes') }}</textarea></label>
    </details>
    @include('managed-website.shop-pay-option')
    @if($canShip)
        <div data-shipping-summary @if($selected !== 'ship') hidden @endif>
            <div class="cart-total"><span>Shipping</span><span data-shipping-price>Calculated next</span></div>
            <div class="cart-total"><strong>Before tax{{ ($rewardOffer ?? null) ? ' and credit' : '' }}</strong><strong data-estimated-total>{{ $money($subtotal) }}</strong></div>
        </div>
    @endif
    <button class="{{ $sawyer ? 'sn-btn' : 'store-button' }} cart-submit" type="submit" @disabled($selected === 'ship')>Continue to secure payment</button>
    <small>Review taxes and the final total before paying.</small>
</form>
