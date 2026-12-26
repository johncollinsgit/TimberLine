import '../css/marketplace-gallery.css';
import {renderReaction, renderTopComment} from './marketplace-story-actions.js';
import markup from './marketplace-gallery.html?raw';
import { photoGestures } from './marketplace-photo-gestures.js';

const gallery = document.createElement('template');
gallery.innerHTML = markup;
const dialog = gallery.content.firstElementChild;
document.body.append(dialog);
const get = selector => dialog.querySelector(selector);
const stage = get('.mg-stage'), track = get('.mg-track'), strip = get('.mg-strip');
const drawer = get('.mg-drawer'), notice = get('.mg-notice');
const like = get('[data-like]'), discuss = get('[data-discuss]'), destination = get('.mg-destination');
const form = get('.mg-reply'), input = form.querySelector('textarea');
const drafts = new Map();
const reduced = matchMedia('(prefers-reduced-motion: reduce)');
let group = [], index = 0, current, origin, sheet, statusTimer, animation;
const visible = () => dialog.open && current;
const controls = () => dialog.classList.remove('mg-clear');
const gestures = photoGestures(stage, track, {
    controls: () => dialog.classList.toggle('mg-clear'),
    details: () => openSheet('info'),
    zoomed(value) {
        get('[data-zoom]').setAttribute('aria-label', value ? 'Reset zoom' : 'Zoom in');
        get('.mg-plus').style.display = value ? 'none' : '';
    },
    canStep: delta => Boolean(group[index + delta]),
    dismissPanel, step, close: () => dialog.close(),
});

function message(text) {
    clearTimeout(statusTimer);
    notice.textContent = text;
    statusTimer = setTimeout(() => { notice.textContent = ''; }, 3400);
}
function dismissPanel() {
    if (drawer.hidden) return false;
    drawer.hidden = true;
    dialog.classList.remove('mg-open-sheet');
    (sheet === 'comments' ? discuss : get('[data-info]')).focus({preventScroll: true});
    sheet = null;
    return true;
}
function openSheet(mode) {
    sheet = mode;
    controls();
    drawer.hidden = false;
    dialog.classList.add('mg-open-sheet');
    get('.mg-body').scrollTop = 0;
    get('.mg-drawer h2').textContent = mode === 'comments' ? 'Comments' : 'Photo details';
    get('.mg-drawer h2').focus({preventScroll: true});
    updateSheet();
}
function setAuthor(container, name, url) {
    container.textContent = name;
    if (!url || new URL(url, location.href).origin !== location.origin) return;
    const link = document.createElement('a');
    link.href = url;
    link.textContent = name;
    container.replaceChildren(link);
}
function updateSheet() {
    const data = current.data, comments = sheet === 'comments';
    get('.mg-metadata').hidden = comments;
    setAuthor(get('.mg-metadata strong'), data?.author || current.name, data?.authorUrl);
    get('.mg-metadata p').textContent = data?.caption || current.caption;
    const size = current.img?.naturalWidth ? current.img.naturalWidth + ' × ' + current.img.naturalHeight : '';
    get('.mg-metadata small').textContent = [data?.date, size, data ? data.likes + (data.likes === 1 ? ' like' : ' likes') : ''].filter(Boolean).join(' · ');
    get('.mg-thread').hidden = !current.entry;
    get('.mg-thread').href = data?.thread || current.entry || '';
    get('.mg-login').hidden = !data || Boolean(data.reply);
    get('.mg-comments').hidden = !comments;
    get('.mg-more').hidden = !comments || !data?.next;
    form.hidden = !comments || !data?.reply;
    form.querySelector('label').textContent = 'Comment as ' + (data?.replyAs || 'Market member');
    if (!comments) return;
    const list = get('.mg-comments');
    list.replaceChildren();
    if (!data) list.textContent = current.failed ? 'Open the discussion to try again.' : 'Loading comments…';
    else if (!data.comments.length) list.textContent = 'Be the first to comment.';
    else for (const comment of data.comments) {
        const row = document.createElement('div');
        const body = document.createElement('a');
        body.href = comment.url;
        body.textContent = comment.text || 'View photo';
        const name = document.createElement('strong');
        setAuthor(name, comment.name, comment.authorUrl);
        if (comment.answerTo) name.append(' replied to ' + comment.answerTo);
        const item = current;
        const group = document.createElement('div');
        group.className = 'mg-note';
        if (comment.id && data.top === comment.id) {
            const badge = document.createElement('span');
            badge.className = 'comment-award';
            badge.textContent = 'Top comment';
            name.append(' ', badge);
        }
        row.append(name, body);
        group.append(row);
        if (comment.like || comment.likes) {
            const heart = document.createElement('button');
            heart.type = 'button';
            heart.disabled = !comment.like || comment.busy;
            heart.setAttribute('aria-pressed', String(comment.liked));
            heart.setAttribute('aria-label', comment.liked ? 'Unlike comment' : 'Like comment');
            heart.setAttribute('aria-description', String(comment.likes) + (comment.likes === 1 ? ' like' : ' likes'));
            heart.append(like.querySelector('svg').cloneNode(true), String(comment.likes || ''));
            heart.onclick = async () => {
                if (comment.busy || item !== current) return;
                comment.busy = heart.disabled = true;
                try {
                    const result = await request(comment.like, {liked: !comment.liked});
                    Object.assign(comment, result);
                    data.top = result.top;
                    if (comment.id === data.entry) {
                        Object.assign(data, result);
                        reactions(item);
                    }
                    const card = document.getElementById('community-' + comment.id);
                    if (card) renderReaction(card, result);
                    else renderTopComment(item.source.closest('.story-thread')?.querySelector('[data-discussion]'), result.top);
                    comment.busy = false;
                    if (item === current && sheet === 'comments') {
                        const index = data.comments.indexOf(comment);
                        updateSheet();
                        list.children[index]?.querySelector('button')?.focus({preventScroll:true});
                    }
                } catch {
                    if (item === current) message('Couldn’t save your like. Try again.');
                } finally {
                    comment.busy = heart.disabled = false;
                }
            };
            group.append(heart);
        }
        list.append(group);
    }
}
async function request(url, body, signal) {
    if (new URL(url, location.href).origin !== location.origin) throw new Error('Unexpected destination.');
    const headers = { Accept: 'application/json' };
    if (body) {
        headers['Content-Type'] = 'application/json';
        headers['X-CSRF-TOKEN'] = document.querySelector('meta[name=csrf-token]')?.content || '';
    }
    const response = await fetch(url, { method: body ? 'POST' : 'GET', credentials: 'same-origin',
        body: body ? JSON.stringify(body) : undefined, headers, signal, cache: 'no-store', redirect: 'error' });
    if (!response.ok) {
        const error = new Error('Unable to complete this request.');
        error.status = response.status;
        throw error;
    }
    return response.json();
}
function reactions(item) {
    const { liked, likes, total } = item.data;
    const source = item.source.closest('.community-entry');
    if (source) renderReaction(source, item.data);
    const ownRow = item.data.comments.find(row => row.id && row.id === item.data.entry);
    if (ownRow) Object.assign(ownRow, {liked, likes});
    if (current !== item) return;
    like.setAttribute('aria-pressed', String(liked));
    like.setAttribute('aria-label', liked ? 'Unlike photo' : 'Like photo');
    like.querySelector('span').textContent = likes;
    discuss.querySelector('span').textContent = total;
}
async function loadDiscussion(item, next = false) {
    const url = next ? item.data.next : item.entry;
    get('.mg-more').disabled = true;
    try {
        const data = await request(url, null, item.read.signal);
        if (item !== current) return;
        if (next) {
            item.data.comments.push(...data.comments);
            item.data.next = data.next;
            item.data.top = data.top;
        } else {
            item.data = data;
            reactions(item);
        }
        like.disabled = Boolean(item.data.reply && !item.data.like);
    } catch {
        if (current !== item) return;
        item.failed = true;
        message('Unable to load discussion.');
    } finally {
        if (current === item) {
            get('.mg-more').disabled = false;
            if (sheet) updateSheet();
        }
    }
}
like.onclick = async () => {
    const item = current;
    if (!item.data?.like) return openSheet('info');
    like.disabled = true;
    try {
        const result = await request(item.data.like, {liked: !item.data.liked});
        Object.assign(item.data, result);
        reactions(item);
        if (current === item && sheet) updateSheet();
    } catch {
        if (current === item) message('Like could not be saved. Please try again.');
    } finally {
        if (current === item) like.disabled = false;
    }
};
input.oninput = () => {
    const body = input.value;
    if (body.trim()) drafts.set(current.entry, { body, key: crypto.randomUUID() });
    else drafts.delete(current.entry);
};
form.onsubmit = async event => {
    event.preventDefault();
    const item = current, draft = drafts.get(item.entry);
    if (!draft || draft.sending || !item.data?.reply) return;
    draft.sending = true;
    form.querySelector('button').disabled = true;
    try {
        const result = await request(item.data.reply, { request_key: draft.key, actor: 'customer', body: draft.body.trim() });
        if (!result.status || typeof result.status !== 'string') throw new Error('Unconfirmed comment.');
        if (drafts.get(item.entry) === draft) {
            drafts.delete(item.entry);
            if (current?.entry === item.entry) input.value = '';
        }
        if (current === item) {
            message(result.status);
            if (result.published) await loadDiscussion(item);
        }
    } catch (error) {
        if (current === item) message([401, 403, 419].includes(error.status)
            ? 'Copy your comment and sign in again to continue.'
            : 'Your comment was not confirmed. Please try again.');
    } finally {
        draft.sending = false;
        if (current?.entry === item.entry) form.querySelector('button').disabled = false;
    }
};
function step(delta) {
    if (!group[index + delta] || animation) return false;
    if (reduced.matches || !track.animate) {
        show(index + delta);
        return true;
    }
    const end = -Math.sign(delta) * stage.clientWidth;
    const start = new DOMMatrix(getComputedStyle(track).transform).m41;
    animation = track.animate([{ transform: 'translateX(' + start + 'px)' }, { transform: 'translateX(' + end + 'px)' }],
        { duration: Math.max(100, 245 * (1 - Math.abs(start) / stage.clientWidth)), easing: 'cubic-bezier(.2,.7,.2,1)' });
    animation.onfinish = () => { animation = null; show(index + delta); };
    return true;
}
function show(i) {
    animation?.cancel();
    animation = null;
    current?.read.abort();
    dismissPanel();
    controls();
    index = i;
    const item = current = { ...group[i], read: new AbortController() };
    get('.mg-error').hidden = true;
    track.replaceChildren();
    for (const offset of [-1, 0, 1]) {
        const entry = group[i + offset];
        if (!entry) continue;
        const img = new Image();
        img.draggable = false;
        img.alt = offset ? '' : entry.caption;
        img.style.left = (offset * 100) + '%';
        if (!offset) {
            item.img = img;
            img.onload = () => { if (current === item && sheet) updateSheet(); };
            img.onerror = () => { if (current === item) get('.mg-error').hidden = false; };
        } else img.setAttribute('aria-hidden', 'true');
        img.src = entry.src;
        track.append(img);
    }
    gestures.reset(item.img);
    get('.mg-count').textContent = (i + 1) + ' / ' + group.length;
    get('[data-prev]').hidden = !i;
    get('[data-next]').hidden = i + 1 >= group.length;
    get('[data-info] strong').textContent = item.name;
    get('[data-share]').hidden = !item.share;
    destination.hidden = !item.action;
    destination.textContent = item.action || '';
    if (item.action) destination.href = item.href;
    discuss.hidden = like.hidden = !item.entry;
    like.disabled = true;
    like.setAttribute('aria-pressed', 'false');
    like.setAttribute('aria-label', 'Like photo');
    like.querySelector('span').textContent = discuss.querySelector('span').textContent = '';
    notice.textContent = '';
    input.value = drafts.get(item.entry)?.body || '';
    form.querySelector('button').disabled = Boolean(drafts.get(item.entry)?.sending);
    if (item.entry) loadDiscussion(item);
    [...strip.children].forEach((el, pos) => el.setAttribute('aria-current', String(pos === i)));
    strip.children[i]?.scrollIntoView({block:'nearest', inline:'center', behavior: reduced.matches ? 'instant' : 'smooth'});
}
function open(trigger, focusTarget = trigger) {
    origin = focusTarget;
    const entries = [...document.querySelectorAll('[data-photo-group]')].filter(a => a.dataset.photoGroup === trigger.dataset.photoGroup);
    group = entries.map(source => {
        const img = source.matches('img') ? source : source.querySelector('img');
        const entry = source.dataset.photoEntry;
        return { source, entry, src: img.src || img.currentSrc, caption: img.alt || source.getAttribute('aria-label') || '',
            name: source.dataset.photoTitle || document.querySelector('main h1')?.textContent.trim() || 'Photo',
            action: source.dataset.photoAction, href: source.dataset.photoDestination || source.href || location.href,
            share: source.closest('[data-private-gallery]') ? null
                : entry || (source.dataset.photoAction === 'Maker posts' ? location.href : source.href) || location.href };
    });
    strip.replaceChildren();
    strip.hidden = entries.length < 2;
    if (!strip.hidden) group.forEach((item, n) => {
        const btn = document.createElement('button');
        btn.setAttribute('aria-label', 'Photo ' + (n+1));
        const img = new Image();
        img.alt = '';
        img.loading = 'lazy';
        img.src = item.src;
        btn.append(img);
        btn.onclick = () => show(n);
        strip.append(btn);
    });
    dialog.showModal();
    show(entries.indexOf(trigger));
}
for (const img of document.querySelectorAll('[data-product-photo], [data-product-photos] img')) {
    img.dataset.photoGroup = 'product';
    img.setAttribute('role', 'button');
    img.tabIndex = 0;
    img.addEventListener('keydown', e => {
        if (['Enter', ' '].includes(e.key)) { e.preventDefault(); img.click(); }
    });
}
for (const button of document.querySelectorAll('[data-product-open-gallery]')) {
    const first = button.closest('[data-product-photos]')?.querySelector('img[data-photo-group="product"]');
    if (!first) continue;
    button.hidden = false;
    button.addEventListener('click', () => open(first, button));
}
export function mountPhotos(root) {
    for (const source of root.querySelectorAll('[data-photo-group]')) {
        source.setAttribute('aria-haspopup', 'dialog');
    }
}
mountPhotos(document);
document.addEventListener('click', event => {
    const source = event.target.closest('[data-photo-group]');
    if (!source || event.defaultPrevented || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    open(source);
});
get('[data-close]').onclick = () => dialog.close();
get('[data-collapse]').onclick = dismissPanel;
get('[data-info]').onclick = () => openSheet('info');
discuss.onclick = () => openSheet('comments');
get('.mg-more').onclick = () => loadDiscussion(current, true);
get('[data-prev]').onclick = () => step(-1);
get('[data-next]').onclick = () => step(1);
get('[data-zoom]').onclick = () => gestures.toggle();
get('[data-share]').onclick = async () => {
    if (!current?.share) return;
    try {
        if (navigator.share) await navigator.share({ url: current.share, title: current.name });
        else { await navigator.clipboard.writeText(current.share); message('Link copied'); }
    } catch (e) { if (e.name !== 'AbortError') message('Could not share this photo.'); }
};
dialog.addEventListener('cancel', e => {
    if (dismissPanel()) e.preventDefault();
    else if (gestures.isZoomed()) { e.preventDefault(); gestures.center(); controls(); }
});
dialog.addEventListener('close', () => {
    animation?.cancel();
    animation = null;
    current?.read.abort();
    gestures.reset(null);
    current = null;
    sheet = null;
    drawer.hidden = true;
    dialog.classList.remove('mg-open-sheet', 'mg-clear');
    group = [];
    track.replaceChildren();
    strip.replaceChildren();
    origin?.focus({preventScroll:true});
});
dialog.addEventListener('keydown', e => {
    if (e.key === 'Tab') controls();
    if (sheet || e.ctrlKey || e.metaKey || e.altKey) return;
    if (['ArrowLeft', 'ArrowRight', '+', '=', '-', '0'].includes(e.key)) e.preventDefault();
    if (e.key === 'ArrowLeft') step(-1);
    if (e.key === 'ArrowRight') step(1);
    if (['+', '='].includes(e.key) && !gestures.isZoomed()) gestures.toggle();
    if (['-', '0'].includes(e.key)) gestures.center();
});
window.addEventListener('resize', () => { if (visible() && !sheet) gestures.center(); });
