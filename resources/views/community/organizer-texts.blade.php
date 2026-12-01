<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#183e34">
    <title>Organizer signup texts · Wren Family Soccer</title>
    <link rel="stylesheet" href="/community-assets/app.css">
    <link rel="stylesheet" href="/community-assets/organizer-texts.css">
    @unless ($preview)<script defer src="/community-assets/organizer-texts.js"></script>@endunless
</head>
<body>
    <header class="masthead"><div class="masthead-inner">
        <a class="brand" href="{{ $preview ? config('soccer.origin') : route('community.home', $scope) }}">
            <img alt="" src="/community-assets/icon-180.png" width="36" height="36"> Everbranch Community
        </a>
    </div></header>
    <main class="text-settings">
        <h1>Organizer signup texts</h1>
        <p>Receive a text with a private roster link when a family registers for Wren Family Soccer or Watershed classes.</p>
        @if ($preview)
            <p class="consent-status">This is a read-only example of the signed-in form available to the designated organizer once carrier registration is approved.</p>
        @elseif (session('consent_notice'))
            <p class="consent-status" role="status">{{ session('consent_notice') }}</p>
        @endif
        @if (! $preview && $errors->any())
            <div class="consent-status consent-error" role="alert">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>
        @endif
        @if ($confirmation !== null)
            <section class="consent-card" aria-labelledby="enrollment-status">
                @if ($confirmation === 'accepted')
                    <h2 id="enrollment-status">You’re opted in</h2>
                    <p>Your confirmation text was accepted for sending.</p>
                    <blockquote class="sms-example">{{ \App\Services\Soccer\WrenOrganizerConsent::CONFIRMATION }}</blockquote>
                    @if ($blocked)<p>Your current messaging preferences block signup alerts.</p>
                    @elseif (! $ready)<p>Signup alerts are paused while the program’s SMS sender is unavailable.</p>@endif
                @elseif ($confirmation === 'declined')
                    <h2 id="enrollment-status">Confirmation could not be sent</h2>
                    <p>Signup alerts are paused. You can withdraw your opt-in or visit <a href="{{ config('soccer.origin') }}/sms">Wren’s SMS help page</a> for help.</p>
                @elseif ($confirmation === 'uncertain')
                    <h2 id="enrollment-status">Confirmation status is unknown</h2>
                    <p>Your opt-in was recorded. Signup alerts are paused until the program can verify the confirmation text.</p>
                @else
                    <h2 id="enrollment-status">Confirmation pending</h2>
                    <p>Your opt-in was recorded. Signup alerts will start once the messaging provider accepts your confirmation text.</p>
                @endif
                <p>You can withdraw for both programs here or reply STOP to a message.</p>
                <form method="post" action="{{ route('community.organizer-texts.unsubscribe', $scope) }}">@csrf @method('DELETE')
                    <button class="button secondary" type="submit">Withdraw opt-in</button>
                </form>
            </section>
        @elseif ($blocked)
            <section class="consent-card"><h2>Text delivery is blocked</h2>
                <p>Your current messaging preferences prevent organizer texts. Contact the program through its <a href="{{ config('soccer.origin') }}/sms">SMS help page</a>.</p>
            </section>
        @elseif (! $ready)
            <section class="consent-card"><h2>Organizer text enrollment is paused</h2>
                <p>You can opt in here once carrier registration is approved and the program’s SMS sender is available.</p>
            </section>
        @else
            @if ($preview)<section class="consent-card" aria-label="Example opt-in form">
            @else<form class="consent-card" method="post" action="{{ route('community.organizer-texts.subscribe', $scope) }}" id="organizer-opt-in">
                @csrf<input type="hidden" name="version" value="{{ \App\Services\Soccer\WrenOrganizerConsent::VERSION }}">
            @endif
                <div><label for="mobile" class="mobile-label">Your organizer mobile number</label>
                    <input type="tel" id="mobile" name="mobile" autocomplete="off" inputmode="tel" maxlength="32" required aria-describedby="mobile-hint" @disabled($preview)>
                    <p id="mobile-hint" class="field-hint">Enter the mobile number on your verified Wren family account.</p>
                </div>
                <label class="consent-choice"><input type="checkbox" name="consent" value="1" required @disabled($preview)>
                    <span>{{ \App\Services\Soccer\WrenOrganizerConsent::TEXT }}</span>
                </label>
                <p class="policy-links"><a href="{{ route('community.organizer-texts.example') }}#sms-privacy">Privacy policy</a> · <a href="{{ route('community.organizer-texts.example') }}#sms-terms">Organizer SMS terms</a> · <a href="{{ config('soccer.origin') }}/terms">Terms of service</a></p>
                <button class="button" id="opt-in-action" type="{{ $preview ? 'button' : 'submit' }}" disabled>Opt in to organizer texts</button>
                @unless ($preview)<noscript><button class="button" type="submit">Save my opt-in</button></noscript>@endunless
            @if ($preview)</section>@else</form>@endif
        @endif
        @if ($preview)
            <section class="consent-card" aria-labelledby="example-screens">
                <h2 id="example-screens">Signed-in form examples</h2>
                <p>These screenshots show a fictional organizer’s blank form and the signed-in confirmation after the messaging provider accepts the text.</p>
                <p><a href="/community-assets/organizer-opt-in-example.png">View the blank opt-in form</a><br><a href="/community-assets/organizer-confirmation-example.png">View the opt-in confirmation</a></p>
            </section>
            <section class="consent-card" id="sms-terms" aria-labelledby="sms-terms-title">
                <h2 id="sms-terms-title">Organizer SMS terms</h2>
                <p>Wren Family Soccer and Watershed Fellowship Upstate LLC offer signup alerts to the designated organizer. When you opt in, we immediately send a confirmation text. After confirmation, each new family submission can trigger one text with a link to the private roster. Message frequency varies. Message and data rates may apply.</p>
                <blockquote class="sms-example">{{ \App\Services\Soccer\WrenOrganizerConsent::CONFIRMATION }}</blockquote>
                <p>Opt in with your own number in Community. <strong>Reply STOP to unsubscribe or HELP for help.</strong> You can also withdraw in your signed-in text settings. For program support, email <a href="mailto:john@evergrovesoftware.com">john@evergrovesoftware.com</a>. Carriers are not liable for any delayed or undelivered messages.</p>
                <p>Signup alerts are optional. See our <a href="#sms-privacy">organizer SMS privacy policy</a> for how we use your number and opt-in record.</p>
            </section>
            <section class="consent-card" id="sms-privacy" aria-labelledby="sms-privacy-title">
                <h2 id="sms-privacy-title">Privacy policy for organizer signup texts</h2>
                <p>Watershed Fellowship Upstate LLC operates these private organizer alerts for Wren Family Soccer and Watershed Fellowship. We record your mobile number, account, consent wording, date and time, confirmation status, and any withdrawal to manage enrollment and deliver signup alerts.</p>
                <p>We do not sell or share your mobile information, SMS opt-in data or personal information with third parties or affiliates for marketing or promotional purposes. Messaging providers process the information needed to deliver texts on our behalf.</p>
                <p>You can withdraw in Community or reply STOP. For questions about your data, email <a href="mailto:john@evergrovesoftware.com">program support</a>. The <a href="{{ config('soccer.origin') }}/privacy">Wren Family Soccer privacy policy</a> covers family registration.</p>
            </section>
        @endif
        @unless ($preview)<a class="text-link" href="{{ route('community.home', $scope) }}">Back to program rosters</a>@endunless
    </main>
</body>
</html>
