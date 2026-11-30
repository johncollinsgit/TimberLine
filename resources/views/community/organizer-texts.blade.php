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
            <p class="consent-status">This is a read-only example. The designated organizer can opt in after signing in to Everbranch Community.</p>
        @elseif (session('consent_notice'))
            <p class="consent-status" role="status">{{ session('consent_notice') }}</p>
        @endif
        @if (! $preview && $errors->any())
            <div class="consent-status consent-error" role="alert">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>
        @endif
        @if ($active)
            <section class="consent-card"><h2>You’re opted in</h2>
                <p>You can stop signup texts for both programs here or reply STOP to a message.</p>
                <form method="post" action="{{ route('community.organizer-texts.unsubscribe', $scope) }}">@csrf @method('DELETE')
                    <button class="button secondary" type="submit">Stop organizer texts</button>
                </form>
            </section>
        @elseif ($blocked)
            <section class="consent-card"><h2>Text delivery is blocked</h2>
                <p>Your current messaging preferences prevent organizer texts. Contact the program through its <a href="{{ config('soccer.origin') }}/sms">SMS help page</a>.</p>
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
                <p class="policy-links"><a href="{{ config('soccer.origin') }}/privacy">Privacy policy</a> · <a href="{{ route('community.organizer-texts.example') }}#sms-terms">Organizer SMS terms</a> · <a href="{{ config('soccer.origin') }}/terms">Terms of service</a></p>
                <button class="button" id="opt-in-action" type="{{ $preview ? 'button' : 'submit' }}" disabled>Opt in to organizer texts</button>
                @unless ($preview)<noscript><button class="button" type="submit">Save my opt-in</button></noscript>@endunless
            @if ($preview)</section>@else</form>@endif
        @endif
        @if ($preview)
            <section class="consent-card" aria-labelledby="example-screens">
                <h2 id="example-screens">Signed-in form examples</h2>
                <p>These screenshots show the organizer’s private form and confirmation using a fictional test account.</p>
                <p><a href="/community-assets/organizer-opt-in-example.png">View the blank opt-in form</a><br><a href="/community-assets/organizer-confirmation-example.png">View the opt-in confirmation</a></p>
            </section>
            <section class="consent-card" id="sms-terms" aria-labelledby="sms-terms-title">
                <h2 id="sms-terms-title">Organizer SMS terms</h2>
                <p>Wren Family Soccer and Watershed Fellowship Upstate LLC offer signup alerts to the designated organizer. Each new family submission can trigger one text with a link to the private roster. Message frequency varies. Message and data rates may apply.</p>
                <p>Opt in with your own number in Community. Reply STOP to unsubscribe, use the text settings to withdraw, or reply HELP for help. You can also visit <a href="{{ config('soccer.origin') }}/sms">Wren’s SMS help page</a>. Signup alerts are optional and contain no marketing.</p>
                <p>We keep a private record of the mobile number, account, consent wording, time and later withdrawals. We use this information to manage and deliver organizer alerts. We do not sell or share mobile numbers or SMS opt-in information with third parties or affiliates for marketing.</p>
            </section>
        @endif
        @unless ($preview)<a class="text-link" href="{{ route('community.home', $scope) }}">Back to program rosters</a>@endunless
    </main>
</body>
</html>
