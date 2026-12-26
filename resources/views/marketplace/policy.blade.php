@extends('marketplace.layout')
@section('title', $title)
@section('content')
<article class="page-shell narrow shopping-policy">
    <h1>{{ $title }}</h1>
    @if(filled($body))
        @foreach(preg_split('/\R\R+/', str_replace("\r\n", "\n", trim($body))) as $paragraph)
            @if(in_array($paragraph, [
                'Buying from a maker’s website', 'Requesting a quote', 'Ordering through Markets & Makers',
                'If you paid on the maker’s website', 'Custom work and quotes', 'If you paid through Markets & Makers',
                'Browsing and leaving the marketplace', 'Your account and public posts', 'Orders and fulfillment',
            ], true))
                <h2>{{ $paragraph }}</h2>
            @else
                <p class="preserve-lines">{{ $paragraph }}</p>
            @endif
        @endforeach
    @else
        @switch($type)
            @case('terms')
                <section>
                    <h2>SMS Terms</h2>
                    <p>Evergrove Software LLC operates Markets &amp; Makers. These terms cover the text alerts you request through your account.</p>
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
                    <p>Sign-in links use your email address. Your saved products are private. @if($basketPreview ?? false)When you set up a public profile, your Top 8, new maker follows and verified business links start selected. You can hide them in Profile settings. Sharing your name in a shop’s inbox is separate. Anyone with a Top 8 share link can view the list until you disable the link in Favorites.@else Your Top 8 maker list also starts private. If you choose to share it, anyone with the link can see those makers. You can turn sharing off again.@endif</p>
                    <p>Public community posts and replies show the name submitted for publication. Photos you submit for public posts go through review. You choose separately whether the marketplace may feature a submitted photo. A maker owner chooses whether to attach a public person profile to a business page. Public maker and market affiliations appear on profiles. Friend requests are private. A mutual friend can appear to another member when both people have enabled that visibility. Top Supporters displays the names of members who opt into recognition. Purchase details and amounts stay private.</p>
                </section>
                <section>
                    <h2>Orders and fulfillment</h2>
                    <p>For marketplace orders, the payment service handles checkout. The marketplace records order items, payment and fulfillment status, the checkout email and any shipping address. Makers fulfilling their items can see the contact and delivery details they need. Marketplace staff can review orders and refunds. These details stay off public maker and market pages.</p>
                </section>
                @break
        @endswitch
    @endif
    @if($type === 'privacy')
        <section id="text-privacy">
            <h2>Mobile numbers and text alerts</h2>
            <p>Evergrove Software LLC uses your mobile number to verify your phone, deliver the Markets &amp; Makers alerts you select and manage opt-outs. We record your selections, consent dates and message delivery status. Contacting support, placing an order or following a maker does not sign you up for alerts.</p>
            <p>We share the information needed to deliver these messages with our messaging provider, Twilio, and mobile carriers. We do not sell mobile numbers. Your alert number stays off your public profile.</p>
            <p>We do not sell or share your SMS opt-in data or personal information with third parties for marketing purposes. This includes your mobile number, alert selections and consent records. We do not share that information with affiliates for marketing or promotions.</p>
            <p>Reply STOP or disconnect your number in your account. Read our <a class="text-link" href="{{ route('marketplace.public.policy', 'terms') }}">text message terms</a>.</p>
        </section>
        <section id="directory-invitations">
            <h2>Market directory invitations</h2>
            <p>A market directory manager can provide a private business email for a one-time invitation. When a signed-in member confirms an invitation, we send a link to request profile review. The address stays private. We record the request and a protected address identifier to prevent duplicate invitations.</p>
            <p>Directory notifications appear in your account. You can turn off a pending notification on the listing. Invitations and in-app notifications do not sign you up for marketing or text alerts. <a class="text-link" href="{{ route('marketplace.public.help') }}">Contact us</a> to correct a listing or remove a contact.</p>
        </section>
        @if(config('marketplace.squarespace.enabled'))
            <section id="squarespace">
                <h2>Connecting a Squarespace store</h2>
                <p>Evergrove Software uses your Squarespace site ID, site name and encrypted access tokens to connect your shop. We read product details, photos, prices and stock so you can choose what to import. Imports start as private drafts.</p>
                <p>We adjust stock in Squarespace for reservations, cancellations and restocked returns. This connection does not request customer lists or copy orders. To stop sync, open Products, choose Squarespace and select Manage connection. You can also revoke access in Squarespace.</p>
            </section>
        @endif
        <section id="shopify">
            <h2>Connecting a Shopify store</h2>
            <p>Before you link a store, review the <a class="text-link" href="{{ route('marketplace.public.channel.agreement') }}">merchant data agreement</a>. Owners can save their acceptance receipt in Shopify settings. Send access, correction or deletion requests to <a class="text-link" href="{{ route('marketplace.public.help') }}">Markets &amp; Makers support</a>. We respond to Shopify privacy requests within 30 days, subject to any shorter deadline or legal retention duty.</p>
            <p>When you connect a store, Evergrove Software uses your Shopify store domain, store and staff IDs, and maker account to verify the connection. We store encrypted access tokens to keep your catalog and order information up to date.</p>
            <p>You choose which products to publish to Markets &amp; Makers. We use the product descriptions, photos, options, prices and availability from Shopify to show those items to shoppers. To stop sharing an item, remove it from the channel in Shopify. Uninstalling the channel revokes its access to your store.</p>
        </section>
        <section>
            <h2>Checking out with a Shopify store</h2>
            <p>When you continue to a maker’s Shopify checkout, we send Shopify your selected items, quantities, IP address and a checkout reference to create your cart and match it to the order. The maker’s store collects payment and handles delivery and returns. Its privacy policy applies to the information you enter there.</p>
            <p>We don’t sell Shopify customer data, use it for unrelated advertising or use it to make decisions with legal or similarly significant effects on you. We limit operational logs and backups to 30 days. We remove unused checkout references within 30 days of expiry. We retain order details for fulfillment, settlement, returns and disputes, and keep only the accounting records required by law after that.</p>
            <p>We link the checkout to your signed-in account or guest session. We use the Shopify order number and ID, items, quantities, totals, refunds and payment and fulfillment status to show your receipt, report sales to the maker and calculate commissions.</p>
        </section>
        <section id="shopify-video">
            <h2>Video sales reporting for Shopify purchases</h2>
            <p>With your permission, when you follow a product link in a maker’s video, we remember that link for up to 30 minutes. If you start a Shopify checkout for that item, we can count the purchase in the maker’s video sales totals. You can shop either way.</p>
            @if(request()->header('Sec-GPC') === '1')
                <p>Reporting is off because your browser sent a Global Privacy Control signal.</p>
            @else
                <p>Reporting is {{ $videoAttribution ? 'on' : 'off' }} for this browser session. Turning it off clears pending links. It does not change purchases you already started.</p>
                <form method="post" action="{{ route('marketplace.public.policy.shopify-video') }}">
                    @csrf
                    <button type="submit" class="button" name="choice" value="{{ $videoAttribution ? 'decline' : 'allow' }}">{{ $videoAttribution ? 'Turn off video sales reporting' : 'Allow video sales reporting' }}</button>
                </form>
            @endif
        </section>
        <section>
            <h2>Access and deletion requests</h2>
            <p>For a Shopify purchase, contact the maker using your order confirmation. When Shopify forwards a privacy request, we use the store, customer and order IDs it provides to locate the relevant records for review. If Shopify sends only an email address to identify the customer, we encrypt that address and use it to find the records.</p>
            <p>To ask about your Markets &amp; Makers data or request a copy, correction or deletion, visit <a class="text-link" href="{{ route('marketplace.public.help') }}">Help &amp; Support</a>. Include the maker’s name and order number if your request concerns a purchase. Leave out passwords and payment details.</p>
        </section>
    @endif
    @if($supportEmail)<p>Marketplace questions? <a class="text-link" href="mailto:{{ $supportEmail }}">{{ $supportEmail }}</a></p>@endif
    <nav class="inline-actions" aria-label="Shopping help">
        <a class="text-link" href="{{ route('marketplace.public.account.orders') }}">Your orders</a>
        <a class="text-link" href="{{ route('marketplace.public.shop') }}">Browse the shop</a>
    </nav>
</article>
@endsection
