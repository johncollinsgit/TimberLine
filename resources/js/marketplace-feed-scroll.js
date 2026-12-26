import {mountShare} from './marketplace-feed.js';
import {mountStoryActions} from './marketplace-story-actions.js';

// Keep a real page URL for Back, even when the browser discards the feed DOM.
// Store only the post's position, never a copy of a signed-in feed.
function rememberPlace(feed) {
    feed.addEventListener('click', event => {
        if (event.defaultPrevented || event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        const link = event.target.closest('a[href]');
        const post = link?.closest('article[id]');
        if (!post || link.target || link.matches('[data-photo-group], [data-load-film]')) return;
        const url = new URL(location.href);
        const page = post.dataset.feedPage || feed.dataset.feedPage;
        if (page === '1') url.searchParams.delete('posts');
        else url.searchParams.set('posts', page);
        const cursor = post.dataset.feedCursor ?? feed.dataset.feedCursor;
        if (cursor) url.searchParams.set('after', cursor);
        else url.searchParams.delete('after');
        url.hash = post.id;
        const position = {id: post.id, top: post.getBoundingClientRect().top};
        try { history.replaceState({...history.state, makerFeed: position}, '', url); } catch { /* Native Back still works. */ }
    });
    const saved = history.state?.makerFeed;
    if (!saved || location.hash !== '#' + saved.id || !Number.isFinite(saved.top)) return;
    if (history.state?.watchPlace?.id === saved.id) return;
    const post = document.getElementById(saved.id);
    if (!post || !feed.contains(post)) return;
    const restore = () => requestAnimationFrame(() => {
        window.scrollBy({top: post.getBoundingClientRect().top - saved.top, behavior: 'instant'});
    });
    if (document.readyState === 'complete') restore();
    else window.addEventListener('pageshow', restore, {once: true});
}

const snoozeKey = 'mm-hide-maker-invitations';
let snoozed = false;

function prepareInvitations(root) {
    for (const card of root.querySelectorAll('[data-maker-invitation]')) {
        if (snoozed) {
            card.remove();
            continue;
        }
        const dismiss = card.querySelector('[data-hide-invitation]');
        dismiss.hidden = false;
        dismiss.addEventListener('click', () => {
            snoozed = true;
            try { localStorage.setItem(snoozeKey, String(Date.now() + 7 * 86400000)); } catch { /* Current visit only. */ }
            const after = card.nextElementSibling;
            const top = card.getBoundingClientRect().top;
            document.querySelectorAll('[data-maker-invitation]').forEach(item => item.remove());
            if (after) {
                window.scrollBy({top: after.getBoundingClientRect().top - top, behavior: 'instant'});
                after.querySelector('a')?.focus({preventScroll:true});
            }
        });
    }
}

// Keep one set of profile photos. Narrow feeds make room after the first story.
function placeNeighbors(feed) {
    const menu = feed.closest('.stories-layout')?.querySelector('.stories-shortcuts');
    const widget = menu?.querySelector('[data-nearby-shoppers]');
    if (!widget) return;
    const narrow = matchMedia('(max-width: 1000px)');
    function place() {
        if (!narrow.matches) menu.prepend(widget);
        else {
            const first = feed.querySelector(':scope > article');
            if (first) first.after(widget);
            else feed.append(widget);
        }
    }
    place();
    narrow.addEventListener('change', place);
}

export function mountFeed(feed, mountStage) {
    placeNeighbors(feed);
    try { snoozed = Number(localStorage.getItem(snoozeKey)) > Date.now(); } catch { /* Storage is optional. */ }
    prepareInvitations(feed);
    rememberPlace(feed);
    const next = feed.querySelector('[data-feed-next]');
    if (!next) return;
    const status = feed.querySelector('[data-feed-status]');
    const featured = feed.querySelector('[data-welcome-post]')?.dataset.welcomePost;
    let page = Number(feed.dataset.feedPage);
    let busy = false, failures = 0, observer;

    function pageUrl(href, number) {
        const url = new URL(href, location.href);
        if (url.origin !== location.origin || url.pathname !== location.pathname ||
            url.searchParams.get('feed') !== new URL(location.href).searchParams.get('feed') ||
            Number(url.searchParams.get('posts')) !== number) throw new Error('Unexpected feed page');
        return url;
    }

    async function append(manual) {
        if (busy || !next.isConnected) return;
        busy = true;
        observer?.unobserve(next);
        next.textContent = 'Loading…';
        next.setAttribute('aria-busy', 'true');
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 12000);
        try {
            const requested = pageUrl(next.href, page + 1);
            const response = await fetch(requested, {
                headers: {Accept: 'application/json'}, credentials: 'same-origin', signal: controller.signal,
                cache: 'no-store', redirect: 'error',
            });
            if (!response.ok) throw new Error('Feed unavailable');
            const data = await response.json();
            if (data.scope !== feed.dataset.feedScope || data.page !== page + 1 || typeof data.html !== 'string') {
                throw new Error('The feed changed');
            }
            const more = data.next && pageUrl(data.next, page + 2);
            const template = document.createElement('template');
            template.innerHTML = data.html;
            const batch = document.createDocumentFragment();
            for (const post of [...template.content.children]) {
                // A newly published item can push the last post onto the next page.
                if (!post.matches('article.craft-post[id], article.community-entry[id]') ||
                    document.getElementById(post.id) || batch.getElementById(post.id)) continue;
                if (post.id === featured) post.classList.add('welcome-repeat');
                post.dataset.feedPage = String(data.page);
                post.dataset.feedCursor = requested.searchParams.get('after') ?? '';
                post.querySelectorAll('[data-share-post]').forEach(mountShare);
                post.querySelectorAll('[data-film-stage]').forEach(mountStage);
                batch.append(post);
            }
            prepareInvitations(batch);
            mountStoryActions(batch);
            const posts = [...batch.children];
            if (batch.querySelector('[data-photo-group]')) {
                import('./marketplace-gallery.js').then(({mountPhotos}) => posts.forEach(mountPhotos));
            }
            const focus = manual || document.activeElement === next;
            next.before(batch);
            page = data.page;
            failures = 0;
            status.textContent = more ? 'More posts loaded.' : 'End of feed.';
            if (more) {
                next.href = more.href;
                next.textContent = 'Load more';
                if (posts.length) observer?.observe(next);
            } else {
                observer?.disconnect();
                next.remove();
            }
            if (focus && posts.length) {
                posts[0].tabIndex = -1;
                posts[0].focus({preventScroll: true});
                posts[0].scrollIntoView({block: 'start'});
            }
        } catch {
            failures++;
            next.textContent = failures === 1 ? 'Try again' : 'Open next page';
            status.textContent = 'Couldn’t load more posts.';
        } finally {
            clearTimeout(timeout);
            next.removeAttribute('aria-busy');
            busy = false;
        }
    }
    next.addEventListener('click', event => {
        if (failures >= 2 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        append(true);
    });
    if ('IntersectionObserver' in window && !navigator.connection?.saveData) {
        observer = new IntersectionObserver(entries => {
            if (entries.some(entry => entry.isIntersecting) && !failures) append(false);
        }, {rootMargin: feed.classList.contains('stories-stream') ? '0px 0px 640px' : '0px 0px 240px'});
        observer.observe(next);
    }
}
