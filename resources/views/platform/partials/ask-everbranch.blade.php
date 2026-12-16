@once
<link rel="stylesheet" href="{{ asset('css/ask-everbranch.css') }}?v=enterprise-1">
<button class="eb-ask-launch" type="button" data-ask-everbranch-open aria-haspopup="dialog"><span class="ask-full">Ask Everbranch</span><span class="ask-short">Help</span></button>
<dialog class="eb-ask-dialog" id="ask-everbranch" aria-labelledby="ask-everbranch-title" data-endpoint="{{ route('platform.bud.conversations', [], false) }}" data-finish-endpoint="{{ route('platform.bud.conversations.finish', [], false) }}">
    <div class="eb-ask-heading"><h2 id="ask-everbranch-title">Ask Everbranch</h2><button type="button" data-ask-everbranch-close aria-label="Close help">×</button></div>
    <p class="eb-ask-intro">A little help finding your next step.</p>
    <div class="eb-ask-prompts" aria-label="Suggested questions">
        <button type="button" data-ask-question="Which branches are included?">Branches</button>
        <button type="button" data-ask-question="What is the pricing?">Pricing</button>
        <button type="button" data-ask-question="How do I build a website?">Websites</button>
        <button type="button" data-ask-question="I need setup help">Setup</button>
    </div>
    <div class="eb-ask-thread" role="log" aria-live="polite" aria-label="Conversation"></div>
    <form class="eb-ask-form">
        <div class="eb-ask-email">
            <label for="ask-everbranch-email">Your email</label>
            <input id="ask-everbranch-email" name="visitor_email" type="email" autocomplete="email" maxlength="254" aria-describedby="ask-everbranch-email-note" required>
            <p id="ask-everbranch-email-note">Confirm your email to receive a recap after the chat.</p>
        </div>
        <label for="ask-everbranch-question">Your question</label>
        <textarea id="ask-everbranch-question" name="question" rows="2" required maxlength="2000" placeholder="What would you like to know?"></textarea>
        <button type="submit"><x-everbranch.action-leaf />Ask Everbranch</button>
    </form>
    <p class="eb-ask-status" role="status"></p>
    <p class="eb-ask-foot">@if(config('bud.public_generation.enabled')) Some replies are generated with AI. @endif Please keep passwords, payment details, and private records out of chat. <a href="{{ route('platform.contact', ['intent' => 'support']) }}">Contact a person</a></p>
</dialog>
<script src="{{ asset('js/ask-everbranch.js') }}?v=enterprise-1" defer></script>
@endonce
