import '../css/marketplace-story-discussion.css';

const dialog = document.querySelector('dialog[data-story-discussion]');
const feed = document.querySelector('#feed.stories-stream');
const pending = new WeakMap();

// Keep the actual paused frame beside the discussion without moving the player
// in the DOM or changing the feed's scroll position.
function placeCard(card) {
    card.style.removeProperty('translate');
    card.style.removeProperty('scale');
    if (!matchMedia('(min-width: 701px)').matches) return;
    const frame = card.querySelector('.feed-frame, .post-clip, .founder-welcome') || card;
    const box = frame.getBoundingClientRect();
    const post = card.getBoundingClientRect();
    const right = dialog.getBoundingClientRect().left - 20;
    const scale = Math.min(1, (right - 12) / box.width, (innerHeight - 24) / box.height);
    const x = Math.min(box.left, right - box.width * scale) - post.left - (box.left - post.left) * scale;
    const y = (innerHeight - box.height * scale) / 2 - post.top - (box.top - post.top) * scale;
    card.style.scale = scale;
    card.style.translate = x + 'px ' + y + 'px';
}

function replyTo(form, row) {
    const context = form.querySelector('[data-reply-context]');
    context.hidden = !row;
    context.querySelector('span').textContent = row?.dataset.byline || '';
    context.querySelector('small').textContent = row?.dataset.excerpt || '';
    form.querySelector('[data-reply-target]').value = row?.dataset.discussId || '';
    form.querySelector('[type=submit]').textContent = row ? 'Reply' : 'Comment';
    form.elements.body.placeholder = row ? 'Write a reply…' : 'Add a comment…';
    form.elements.body.focus({preventScroll: true});
    form.closest('[data-discussion-body]').scrollTop = 0;
}

function increment(link) {
    const count = link.querySelector('[data-comment-count], .video-total');
    if (!count) return;
    const value = Number(count.textContent.replace(/\D/g, '')) + 1;
    count.dataset.count = value;
    count.textContent = value.toLocaleString('en-US');
    link.setAttribute('aria-description', count.textContent + (value === 1 ? ' comment' : ' comments'));
}

function mountReply(panel, link, marker) {
    const form = panel.querySelector('[data-story-reply]');
    if (!form) return;
    const {actor, public_name: name, body, request_key: key} = form.elements;
    const target = form.querySelector('[data-reply-target]');
    const personal = form.querySelector('[data-reply-personal]');
    const error = form.querySelector('[role=alert]');
    const receipt = panel.querySelector('[data-reply-receipt]');
    const draft = pending.get(marker);
    if (draft && draft.target === target.value && draft.csrf === form.elements._token.value) {
        actor.value = draft.actor;
        name.value = draft.name;
        body.value = draft.body;
        key.value = draft.key;
    }
    function identity() {
        personal.hidden = name.disabled = actor.value !== 'customer';
        personal.querySelector('span').textContent = name.value.trim() || 'Market member';
    }
    identity();
    actor.addEventListener('change', identity);
    name.addEventListener('input', identity);
    panel.addEventListener('click', event => {
        const button = event.target.closest('[data-discuss-id], [data-reply-clear], [data-reply-more]');
        if (!button || form.inert) return;
        if (form.hidden) {
            form.reset();
            key.value = receipt.dataset.nextKey;
            identity();
            form.hidden = false;
            receipt.hidden = true;
        }
        replyTo(form, button.hasAttribute('data-discuss-id') ? button : null);
    });
    body.focus({preventScroll: true});
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (form.inert || new URL(form.action).origin !== location.origin) return;
        error.hidden = true;
        form.inert = true;
        form.setAttribute('aria-busy', 'true');
        // Keep the original key on an ambiguous response, even if the sheet closes.
        pending.set(marker, {target: target.value, key: key.value, actor: actor.value, name: name.value, body: body.value, csrf: form.elements._token.value});
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 15000);
        try {
            const response = await fetch(form.action, {
                method: 'POST', credentials: 'same-origin', redirect: 'error', signal: controller.signal,
                headers: {Accept: 'application/json'}, body: new FormData(form),
            });
            const data = await response.json();
            if (!response.ok) {
                if (response.status === 422) throw new Error(data.message || 'Check your comment and try again.');
                if (response.status === 404) throw new Error('This comment is no longer available.');
                if (response.status === 409) throw new Error('The discussion changed. Check My posts before trying again.');
                if ([401, 403, 419].includes(response.status)) throw new Error('Check your sign-in and posting permissions.');
                throw new Error();
            }
            const published = data.status === 'Posted' || data.status === 'published';
            if (!data.next_key || (!published && !['In review', 'pending'].includes(data.status))) throw new Error();
            pending.delete(marker);
            form.hidden = true;
            receipt.dataset.nextKey = data.next_key;
            receipt.hidden = false;
            receipt.querySelector('strong').textContent = published ? 'Posted' : 'In review';
            const entry = receipt.querySelector('a');
            entry.dataset.mine ||= entry.href;
            entry.href = entry.dataset.mine;
            entry.textContent = 'My posts';
            if (published && data.url && new URL(data.url).origin === location.origin) {
                entry.href = data.url;
                entry.textContent = target.value ? 'View reply' : 'View comment';
                panel.querySelector('[data-empty-comments]')?.remove();
                increment(link);
            }
            receipt.focus();
        } catch (failure) {
            error.hidden = false;
            error.textContent = failure.constructor === Error && failure.message || 'Couldn’t confirm your comment. Try sending it again.';
        } finally {
            clearTimeout(timeout);
            form.inert = false;
            form.removeAttribute('aria-busy');
            if (!error.hidden) error.focus();
        }
    });
}

async function openDiscussion(trigger, card, link, marker) {
    const content = dialog.querySelector('[data-discussion-body]');
    const url = new URL(link.href);
    const question = trigger.dataset.discussId || pending.get(marker)?.target;
    if (marker.hasAttribute('data-edition')) url.searchParams.set('story_revision', marker.dataset.edition);
    if (question) url.searchParams.set(marker.hasAttribute('data-edition') ? 'answer' : 'respond', question);
    dialog.querySelector('[data-full-discussion]').href = link.href;
    const status = document.createElement('p');
    status.setAttribute('role', 'status');
    status.textContent = 'Loading comments…';
    content.replaceChildren(status);
    const top = card.getBoundingClientRect().top;
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 12000);
    dialog.showModal();
    card.classList.add('is-discussing');
    const position = () => placeCard(card);
    position();
    window.addEventListener('resize', position);
    dialog.addEventListener('close', () => {
        controller.abort();
        window.removeEventListener('resize', position);
        card.classList.remove('is-discussing');
        card.style.removeProperty('translate');
        card.style.removeProperty('scale');
        content.replaceChildren();
        (marker.hidden ? link : trigger).focus({preventScroll: true});
        window.scrollBy({top: card.getBoundingClientRect().top - top, behavior: 'instant'});
    }, {once: true});
    try {
        const response = await fetch(url, {
            headers: {'X-Story-Discussion': '1'}, credentials: 'same-origin', cache: 'no-store',
            redirect: 'error', signal: controller.signal,
        });
        if (response.status === 404) {
            marker.hidden = true;
            pending.delete(marker);
            status.textContent = 'This comment or discussion is no longer available.';
            return;
        }
        if (!response.ok) throw new Error();
        const template = document.createElement('template');
        template.innerHTML = await response.text();
        const panel = template.content.querySelector('[data-story-panel]');
        if (!panel || panel.dataset.storyPanel !== marker.dataset.storyPreview) throw new Error();
        const token = panel.querySelector('[name=_token]');
        if (token && token.value !== document.querySelector('meta[name=csrf-token]')?.content) {
            status.textContent = 'Your session changed. Refresh Community before commenting.';
            return;
        }
        if (controller.signal.aborted) return;
        content.replaceChildren(panel);
        content.scrollTop = 0;
        mountReply(panel, link, marker);
    } catch {
        status.textContent = 'Couldn’t load comments. Try opening the full thread.';
    } finally {
        clearTimeout(timeout);
    }
}

if (dialog?.showModal && feed) {
    dialog.querySelector('[data-discussion-close]').addEventListener('click', () => dialog.close());
    // Prevent the feed's navigation handlers from recording a new hash for an
    // in-place action. WebKit scrolls to that hash when the dialog closes.
    feed.addEventListener('click', event => {
        if (event.defaultPrevented || event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || dialog.open) return;
        const trigger = event.target.closest('a.story-comment, a[data-video-comment], a[data-discuss-id]');
        const card = trigger?.closest('article');
        const marker = card?.querySelector('[data-story-preview]');
        if (!marker) return;
        const link = card.querySelector(marker.hasAttribute('data-edition') ? 'a[data-video-comment]' : 'a.story-comment');
        if (!link || link.origin !== location.origin) return;
        event.preventDefault();
        openDiscussion(trigger, card, link, marker);
    }, {capture: true});
}
