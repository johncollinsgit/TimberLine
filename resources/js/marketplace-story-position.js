export const returnKey = 'mm.story.return.v1';

// Carry a single in-tab position, never a query parameter or persistent viewing history.
export function storyPosition(detail) {
    const origin = history.state?.watchOrigin;
    if (!detail || typeof origin?.path !== 'string' || !/^\/stories(?:[?#]|$)/.test(origin.path)) return;
    let saved;
    try { saved = JSON.parse(sessionStorage.getItem(returnKey)); } catch { return; }
    const id = detail.dataset.clipId ?? detail.dataset.filmId;
    const edition = detail.dataset.clipEdition ?? detail.dataset.filmRevision;
    if (!id || !edition || !saved?.scope || saved.card !== origin.place?.id ||
        (saved.id !== id && saved.id !== '/watch/' + id) || saved.edition !== edition ||
        saved.target !== location.pathname + location.search ||
        !Number.isFinite(saved.time) || saved.time < 0 || !(saved.until > Date.now())) return;

    return {
        time: saved.time,
        track(video, signal) {
            // Record the final frame only when leaving or switching away from the original film.
            // Never replace a newer handoff, or a position with a failed media load.
            let played = false, paused = false;
            video.addEventListener('playing', () => { played = true; paused = false; });
            function save() {
                if (!played || !video.readyState || video.error || !Number.isFinite(video.currentTime)) return;
                try {
                    const item = JSON.parse(sessionStorage.getItem(returnKey));
                    if (item?.until !== saved.until || item.scope !== saved.scope || item.card !== saved.card) return;
                    item.time = video.ended ? 0 : video.currentTime;
                    item.stopped = video.ended || paused;
                    sessionStorage.setItem(returnKey, JSON.stringify(item));
                } catch { /* A disabled store still permits normal Back. */ }
            }
            window.addEventListener('pagehide', save, signal ? {signal} : undefined);
            signal?.addEventListener('abort', save, {once:true});
            video.addEventListener('pause', () => {
                paused = !document.hidden && video.paused;
                save();
            });
        },
    };
}
