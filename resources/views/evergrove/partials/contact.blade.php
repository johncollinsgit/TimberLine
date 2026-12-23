<dialog id="modal" aria-labelledby="modalTitle" data-contacts="{{ json_encode(config('evergrove_site.contacts')) }}" data-email="{{ config('evergrove.contact_email') }}">
    <button type="button" class="close" aria-label="Close">×</button>
    <h2 id="modalTitle" tabindex="-1">Talk to John</h2>
    <div id="chooser" hidden>
        <div class="chooser">
            <a href="/services/website">Have John build and manage my website</a>
            <a href="/services/media">Make a video or 3D product model</a>
            <a href="/services/software">Build a custom app or automate a task</a>
            <a href="/services/everbranch">Manage my customers and jobs</a>
            <a href="/services/enterprise">Plan a campus or company rollout</a>
            <a href="/services/repair">Fix a computer or device</a>
        </div>
        <p><button class="plain" data-contact>Still unsure? Ask John</button></p>
    </div>
    <form id="inquiry" method="post" action="/services/inquiries" hidden>
        @csrf
        <input type="hidden" name="source_page" value="{{ ($section ?? null) === 'media' && request()->query('via') === 'maker-and-basket' ? 'evergrove/media/maker-and-basket' : 'evergrove/site' }}">
        <input type="text" name="contact_fax" tabindex="-1" autocomplete="off" hidden>
        <p id="package"></p>
        <div id="compose">
            <label>Your name<input name="name" maxlength="190" autocomplete="name" required></label>
            <label>Your email<input type="email" name="email" maxlength="190" autocomplete="email" required></label>
            <label id="context"><span></span><input id="subject" maxlength="190"></label>
            <label><span id="prompt"></span><textarea id="message" rows="3" required maxlength="3900"></textarea></label>
            <p>Leave out passwords, codes and payment details.</p>
            <button type="submit" class="cta">Review your note</button>
            <div class="note-alternatives"><a href="/book">Book a conversation</a></div>
        </div>
        <div id="review" hidden>
            <div class="note-heading">
                <label for="draft">To John Collins</label>
                <button id="edit" type="button">Edit details</button>
            </div>
            <textarea id="draft" name="pain_point" rows="8" maxlength="5000" required disabled></textarea>
            <button id="send" type="submit" class="cta">Send to John</button>
        </div>
        <p id="response" role="status"></p>
        <div id="delivery-help" class="note-alternatives" hidden>
            <button id="copy" type="button">Copy note</button>
            <a id="email">Send by email</a>
        </div>
    </form>
    <div id="received" hidden>
        <p>Your note is in. John will follow up by email.</p>
        <button type="button" class="cta" id="done">Done</button>
    </div>
</dialog>
