@extends('marketplace.layout')
@section('title', $title)
@section('content')
<article class="page-shell narrow shopping-policy">
    <h1>{{ $title }}</h1>
    @if(filled($body))
        <div class="preserve-lines">{{ $body }}</div>
    @else
        @switch($type)
            @case('terms')
                <section>
                    <h2>Markets &amp; Makers text alerts</h2>
                    <p>Customers, makers and organizers can connect a mobile number in <a class="text-link" href="{{ route('marketplace.public.plus.preferences') }}">Text alerts</a> and choose which updates to receive. Texts are optional. You can shop, sell or attend without signing up for them.</p>
                    <p>Depending on your choices, we send recurring automated messages about your events, changes to market schedules, orders, pickups, shipping, deliveries or cancellations. We only send order updates for activity we can verify on Markets &amp; Makers. Purchases completed on another website may have separate notifications.</p>
                    <p>Message frequency varies with your activity. Message and data rates may apply. Delivery depends on your carrier and may be delayed or unavailable. Check the site for the latest schedule and order status.</p>
                </section>
                <section>
                    <h2>Change your preferences</h2>
                    <p>Turn off individual updates in your account. Reply <strong>STOP</strong> to end all Markets &amp; Makers alerts at that number. To sign up again, reply START if your carrier requires it, reconnect your number and choose your alerts again.</p>
                    <p>Reply <strong>HELP</strong> or <a class="text-link" href="{{ route('marketplace.public.help') }}">contact support</a> for help. See how we handle your number in our <a class="text-link" href="{{ route('marketplace.public.policy', 'privacy') }}#text-privacy">privacy policy</a>.</p>
                </section>
                @break
            @case('shipping')
                <section>
                    <h2>Buying from a maker’s website</h2>
                    <p>For a connected Shopify product, choose the item on Markets &amp; Makers and continue to the maker’s checkout. Your selected item and quantity go with you. The maker’s store shows delivery options and any available express payment methods, including Shop Pay when offered. The maker sends your confirmation and fulfills the order.</p>
                </section>
                <section>
                    <h2>Requesting a quote</h2>
                    <p>For made-to-order work, ask the maker to confirm the finish, final price, lead time and delivery arrangements. For large pieces, ask whether freight, stairs or installation affect the quote. Sending a quote request does not reserve the piece or take payment through Markets &amp; Makers.</p>
                </section>
                <section>
                    <h2>Ordering through Markets &amp; Makers</h2>
                    <p>When marketplace checkout is available for an item, its product page lists the shipping or pickup choices. Select one before adding it to your bag. Items shipping to you and items collected at different pickup locations have separate checkouts.</p>
                    <p>Sign in with the email used at checkout to see your order. A shipped item shows tracking when the maker adds it. For pickup, check your order for the location, instructions and collection code when it is ready. For an item you plan to buy at a booth, ask the maker about availability before making a trip.</p>
                </section>
                @break
            @case('return')
                <section>
                    <h2>If you paid on the maker’s website</h2>
                    <p>Contact that store using your confirmation or the contact details on its website. Give the maker your order number, the item and what went wrong. The maker’s return, cancellation and exchange terms apply to that purchase.</p>
                </section>
                <section>
                    <h2>Custom work and quotes</h2>
                    <p>Ask the maker to confirm change and cancellation terms before you accept a quote, especially for personalized, perishable or made-to-order goods. If you have only requested a quote, contact the maker to change or withdraw your inquiry.</p>
                </section>
                <section>
                    <h2>If you paid through Markets &amp; Makers</h2>
                    <p>Open your order using the email from checkout. Have the order number and item name ready when you request help. For an event pickup, review the terms you accepted and any options shown on the order before returning or collecting the item.</p>
                    <p>Your order shows a refund once it has been recorded. Check the original payment method for the credit.</p>
                </section>
                @break
            @case('privacy')
                <section>
                    <h2>Browsing and leaving the marketplace</h2>
                    <p>You can browse goods, maker pages and public market lineups without signing in. The site remembers a dismissed welcome on your device when browser storage is available. Some photos load from the maker’s store. Following a store or quote link opens that seller’s website. A link may identify Markets &amp; Makers as the referrer. The seller handles information you enter there under its own privacy terms.</p>
                </section>
                <section>
                    <h2>Your account and public posts</h2>
                    <p>Sign-in links use your email address. Your saved products are private. Your Top 8 maker list also starts private. If you choose to share it, anyone with the link can see those makers. You can turn sharing off again.</p>
                    <p>Public community posts and replies show the name submitted for publication. Photos you submit for public posts go through review. You choose separately whether the marketplace may feature a submitted photo. A maker owner chooses whether to attach a public person profile to a business page. Public maker and market affiliations appear on profiles. Friend requests are private. A mutual friend can appear to another member when both people have enabled that visibility. Top Supporters displays the names of members who opt into recognition. Purchase details and amounts stay private.</p>
                </section>
                <section>
                    <h2>Orders and fulfillment</h2>
                    <p>For marketplace orders, the payment service handles checkout. The marketplace records order items, payment and fulfillment status, the checkout email and any shipping address. Makers fulfilling their items can see the contact and delivery details they need. Marketplace staff can review orders and refunds. These details stay off public maker and market pages. For a connected Shopify checkout, the maker’s store collects payment and confirms the order, refund and fulfillment status with Markets &amp; Makers. You can open the maker’s confirmation for delivery or return help.</p>
                </section>
                @break
        @endswitch
    @endif
    @if($type === 'privacy')
        <section id="text-privacy">
            <h2>Mobile numbers and text alerts</h2>
            <p>We use your mobile number to verify your phone, deliver the alerts you select and manage opt-outs. We record your selections, consent dates and message delivery status. Contacting support, placing an order or following a maker does not sign you up for alerts.</p>
            <p>We share the information needed to deliver these messages with our messaging provider, Twilio, and mobile carriers. We do not sell mobile numbers or share mobile information, opt-in data or consent with third parties or affiliates for marketing or promotional purposes. Your alert number stays off your public profile.</p>
            <p>Reply STOP or disconnect your number in your account. Read our <a class="text-link" href="{{ route('marketplace.public.policy', 'terms') }}">text message terms</a>.</p>
        </section>
    @endif
    @if($supportEmail)<p>Marketplace questions? <a class="text-link" href="mailto:{{ $supportEmail }}">{{ $supportEmail }}</a></p>@endif
    <nav class="inline-actions" aria-label="Shopping help">
        <a class="text-link" href="{{ route('marketplace.public.account.orders') }}">Your orders</a>
        <a class="text-link" href="{{ route('marketplace.public.shop') }}">Browse the shop</a>
    </nav>
</article>
@endsection
