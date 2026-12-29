import '../css/marketplace-video-engagement.css';

const format = new Intl.NumberFormat('en-US');
const token = () => document.querySelector('meta[name="csrf-token"]')?.content;
const headers = () => ({'X-CSRF-TOKEN': token(), Accept: 'application/json'});

// Both native players call this on actual playback. A poster, preload, or a
// replay in the same session must never increment an optimistic local counter.
export async function recordPlay(stage) {
    const url = stage.dataset.playUrl;
    if (!token() || !url || new URL(url, location.href).origin !== location.origin) return;
    const container = stage.closest('[data-watch-card], .craft-post');
    try {
        const response = await fetch(url, {method: 'POST', headers: headers(), credentials: 'same-origin', redirect: 'error'});
        const count = response.headers.get('X-Video-Views');
        if (!response.ok || !count || !/^\d+$/.test(count)) return;
        container?.querySelectorAll('[data-video-views]').forEach(views => {
            views.textContent = format.format(Number(count)) + (count === '1' ? ' view' : ' views');
        });
    } catch { /* Playback still works without analytics. */ }
}

const pending = new Set();
const timers = new WeakMap();
function notify(button, message) {
    const target = button.closest('.video-social')?.querySelector('.video-like-status')
        || button.closest('[data-clips]')?.querySelector('.clip-note');
    if (!target) return;
    clearTimeout(timers.get(target));
    target.textContent = message;
    timers.set(target, setTimeout(() => { target.textContent = ''; }, 3500));
}

async function toggleLike(button) {
    const {videoLike: id, edition, signIn, likeUrl} = button.dataset;
    if (signIn) return location.assign(signIn);
    if (pending.has(id) || !likeUrl || new URL(likeUrl, location.href).origin !== location.origin) return;
    const liked = button.getAttribute('aria-pressed') !== 'true';
    pending.add(id);
    const status = button.closest('.video-social')?.querySelector('.video-like-status');
    if (status) status.textContent = '';
    button.setAttribute('aria-busy', 'true');
    try {
        const result = await fetch(likeUrl, {
            method: 'POST', credentials: 'same-origin', redirect: 'error',
            headers: {...headers(), 'Content-Type': 'application/json'},
            body: JSON.stringify({liked, video_revision: Number(edition)}),
        });
        if (result.status === 409) return notify(button, 'This video changed. Refresh to see the new version.');
        if ([401, 403, 419].includes(result.status)) return notify(button, 'Sign in again to like this video.');
        if (!result.ok) throw new Error();
        const state = await result.json();
        for (const other of document.querySelectorAll('[data-video-like]')) {
            if (other.dataset.videoLike !== id || other.dataset.edition !== edition) continue;
            other.setAttribute('aria-pressed', String(state.liked));
            other.title = state.liked ? 'Unlike video' : 'Like video';
            other.setAttribute('aria-description', format.format(state.likes) + (state.likes === 1 ? ' like' : ' likes'));
            other.setAttribute('aria-label', other.title);
            const total = other.querySelector('.video-total');
            total.textContent = format.format(state.likes);
            if (total.hasAttribute('data-count')) total.dataset.count = state.likes;
        }
    } catch {
        notify(button, 'Couldn’t save your like. Please try again.');
    } finally {
        pending.delete(id);
        button.removeAttribute('aria-busy');
    }
}

// Delegate so the next page of Shorts gets the same controls.
document.addEventListener('click', event => {
    if (event.defaultPrevented || event.metaKey || event.altKey || event.ctrlKey || event.shiftKey) return;
    const button = event.target.closest('[data-video-like]');
    if (button) return toggleLike(button);
    const comments = event.target.closest('a[data-video-comment]');
    const film = comments?.closest('[data-film-detail]');
    const thread = film?.querySelector('[data-video-thread]');
    if (!thread) return; // In the feed the link opens the film at its discussion.
    event.preventDefault();
    film.dispatchEvent(new Event('mm:comments'));
    thread.open = true;
    thread.querySelector('summary')?.focus({preventScroll: true});
    thread.scrollIntoView({block:'nearest', behavior:matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth'});
});
