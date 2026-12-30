const limit = 24;
const month = 30 * 24 * 60 * 60 * 1000;
const validId = id => Number.isSafeInteger(id) && id > 0;

export function readLibrary(raw, now = Date.now()) {
    let saved;
    try { saved = JSON.parse(raw); } catch { saved = null; }
    const remember = saved?.remember === true;
    const queue = Array.isArray(saved?.queue) ? [...new Set(saved.queue.filter(validId))].slice(0, limit) : [];
    const positions = [];
    if (remember && Array.isArray(saved.positions)) {
        for (const entry of saved.positions) {
            if (!validId(entry?.id) || !Number.isInteger(entry.revision)
                || !Number.isFinite(entry.time) || !Number.isFinite(entry.duration)
                || entry.time < 2 || entry.time >= entry.duration - 1
                || !Number.isFinite(entry.updated) || entry.updated < now - month || entry.updated > now
                || positions.some(row => row.id === entry.id)) continue;
            const {id, revision, time, duration, updated} = entry;
            positions.push({id, revision, time, duration, updated});
            if (positions.length === limit) break;
        }
    }
    return {remember, queue, positions};
}

export function recordPosition(state, video, time, duration, ended = false, now = Date.now()) {
    if (!state.remember || video.external || !Number.isFinite(time) || !Number.isFinite(duration) || duration <= 0) return;
    state.positions = state.positions.filter(row => row.id !== video.id);
    if (!ended && time >= 2 && time < duration - 1) {
        state.positions.unshift({id: video.id, revision: video.revision, time: Math.floor(time), duration, updated: now});
        state.positions.length = Math.min(limit, state.positions.length);
    }
}

export function reconcileLibrary(state, checked, videos) {
    state.queue = state.queue.filter(id => !checked.has(id) || videos.has(id));
    state.positions = state.positions.filter(row => !checked.has(row.id)
        || (videos.has(row.id) && !videos.get(row.id).external && videos.get(row.id).revision === row.revision));
}

export function moveInQueue(queue, id, offset) {
    const was = queue.indexOf(id);
    const to = was + offset;
    if (was < 0 || to < 0 || to >= queue.length) return;
    [queue[was], queue[to]] = [queue[to], queue[was]];
}

export function nextInQueue(queue, current) {
    return queue[queue.indexOf(current) + 1];
}

function clock(seconds) {
    const whole = Math.floor(seconds);
    const minutes = Math.floor(whole / 60);
    const two = number => String(number).padStart(2, '0');
    return (minutes >= 60 ? Math.floor(minutes / 60) + ':' + two(minutes % 60) : minutes) + ':' + two(whole % 60);
}

function mountShelf(shelf) {
    const rail = shelf.querySelector('.cinema-rail');
    const paging = shelf.querySelector('.cinema-paging');
    const [back, forward] = paging.querySelectorAll('[data-rail-step]');
    const sync = () => {
        const end = rail.scrollWidth - rail.clientWidth;
        paging.hidden = end <= 1;
        back.disabled = rail.scrollLeft < 1;
        forward.disabled = rail.scrollLeft >= end - 1;
    };
    for (const button of [back, forward]) {
        button.addEventListener('click', () => {
            const [first, second] = rail.children;
            if (!second) return;
            const step = second.getBoundingClientRect().left - first.getBoundingClientRect().left;
            rail.scrollBy({
                left: step * Number(button.dataset.railStep),
                behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth',
            });
        });
    }
    rail.addEventListener('scroll', sync, {passive: true});
    new ResizeObserver(sync).observe(rail);
    sync();
}

export async function mountWatch(root) {
    root.querySelectorAll('[data-clip-shelf]').forEach(mountShelf);
    const libraryCount = root.querySelector('[data-library-count]');
    const tools = root.querySelector('[data-watch-tools]');
    if (!tools) return;
    const key = 'mm.watch.v1.' + tools.dataset.scope;
    const consent = tools.querySelector('[data-watch-consent]');
    const message = tools.querySelector('[data-watch-status]');
    const current = Number(root.dataset.currentFilm);
    const videos = new Map();
    const actions = new Map();
    const notice = text => { message.textContent = text; };
    const announceStorageFailure = () => notice('Storage is blocked. Changes will last only while this page is open.');
    let state;
    try { state = readLibrary(localStorage.getItem(key)); }
    catch { state = readLibrary(null); announceStorageFailure(); }

    function register(card) {
        const {id, revision, title, maker, url, poster, external} = card.dataset;
        if (actions.has(Number(id))) return;
        videos.set(Number(id), {id: Number(id), revision: Number(revision), title, maker, url, poster, external: external === '1'});
        actions.set(Number(id), card);
        bindActions(Number(id), card);
    }
    const progress = id => state.positions.find(row => row.id === id);
    const visible = ids => ids.filter(id => videos.has(id));
    function persist() {
        try {
            if (!state.remember && !state.queue.length) localStorage.removeItem(key);
            else localStorage.setItem(key, JSON.stringify(state));
        } catch { announceStorageFailure(); }
    }
    function open(name) {
        for (const button of tools.querySelectorAll('[data-panel]')) {
            const active = name === button.dataset.panel;
            button.setAttribute('aria-expanded', String(active));
            tools.querySelector('#' + button.getAttribute('aria-controls')).hidden = !active;
        }
    }
    function refreshCard(id) {
        const card = actions.get(id);
        if (!card) return;
        const saved = state.queue.includes(id);
        const save = card.querySelector('[data-watch-save]');
        save.setAttribute('aria-pressed', String(saved));
        save.setAttribute('aria-label', (saved ? 'Remove from Watch later' : 'Watch later') + ' · ' + card.dataset.title);
        save.title = saved ? 'Remove from Watch later' : 'Watch later';
        save.querySelector('span').textContent = card.closest('.cinema-tools')
            ? (saved ? 'Saved' : 'Save') : (saved ? 'Saved for later' : 'Watch later');
        const position = progress(id);
        card.querySelector('[data-watch-reset]').hidden = !position;
        const status = card.querySelector('[data-watch-position]');
        status.hidden = !position;
        status.textContent = position ? 'Resume at ' + clock(position.time) : '';
        card.hidden = false;
    }
    function row(id, index, name) {
        const video = videos.get(id);
        const item = document.createElement('li');
        const link = document.createElement('a');
        link.href = video.url;
        const poster = document.createElement('img');
        poster.loading = 'lazy';
        poster.alt = '';
        poster.src = video.poster;
        const info = document.createElement('span');
        info.textContent = video.title;
        const caption = document.createElement('small');
        const stamp = progress(id);
        caption.textContent = video.maker + (video.external ? ' · YouTube' : stamp ? ' · Resume at ' + clock(stamp.time) : '');
        info.append(caption);
        if (stamp) {
            const bar = document.createElement('progress');
            bar.max = stamp.duration;
            bar.value = stamp.time;
            bar.setAttribute('aria-label', 'Watched');
            info.append(bar);
        }
        link.append(poster, info);
        item.append(link);
        const controls = document.createElement('div');
        controls.className = 'watch-controls';
        function button(label, title, action, disabled = false) {
            const control = document.createElement('button');
            control.type = 'button';
            control.textContent = label;
            control.title = title;
            control.setAttribute('aria-label', title + ' · ' + video.title);
            control.disabled = disabled;
            control.addEventListener('click', () => {
                action();
                persist();
                render();
                const list = tools.querySelector('[data-list="' + name + '"]');
                const nextRow = list.children[Math.min(index, list.children.length - 1)];
                const fallback = tools.querySelector('[data-panel="queue"]');
                (nextRow?.querySelector('a') || fallback).focus();
            });
            controls.append(control);
        }
        if (name === 'queue') {
            const queued = visible(state.queue);
            if (queued.length > 1) {
                const move = offset => {
                    const target = state.queue.indexOf(queued[index + offset]);
                    moveInQueue(state.queue, id, target - state.queue.indexOf(id));
                };
                button('Earlier', 'Move earlier', () => move(-1), !index);
                button('Later', 'Move later', () => move(1), index === queued.length - 1);
            }
            button('Remove', 'Remove from Watch later', () => { state.queue = state.queue.filter(key => key !== id); });
        } else {
            button('Forget', 'Forget playback position', () => { state.positions = state.positions.filter(row => row.id !== id); });
        }
        item.append(controls);
        return item;
    }
    function render() {
        consent.checked = state.remember;
        for (const id of actions.keys()) refreshCard(id);
        const lists = {queue: visible(state.queue), resume: visible(state.positions.map(row => row.id))};
        if (libraryCount) {
            libraryCount.textContent = lists.queue.length;
            libraryCount.hidden = !lists.queue.length;
        }
        tools.querySelector('[data-queue-empty]').hidden = lists.queue.length > 0;
        for (const [name, ids] of Object.entries(lists)) {
            tools.querySelector('[data-count="' + name + '"]').textContent = ids.length;
            tools.querySelector('[data-list="' + name + '"]').replaceChildren(...ids.map((id, index) => row(id, index, name)));
        }
        const resume = tools.querySelector('[data-panel="resume"]');
        resume.hidden = lists.resume.length === 0;
        if (resume.hidden && resume.getAttribute('aria-expanded') === 'true') open(null);
        const next = root.querySelector('[data-watch-next]');
        if (next) {
            const video = videos.get(nextInQueue(lists.queue, current));
            next.dataset.queue = lists.queue.length ? 'active' : 'empty';
            next.hidden = !video;
            if (video) {
                const link = next.querySelector('a');
                link.dataset.external = video.external ? '1' : '0';
                link.href = video.url;
                link.textContent = video.title + ' · ' + video.maker;
            }
        }
        tools.hidden = false;
    }
    let requestNumber = 0;
    async function load() {
        const request = ++requestNumber;
        const ids = new Set([...state.queue, ...state.positions.map(row => row.id)]);
        if (ids.size) {
            try {
                const response = await fetch(tools.dataset.catalog, {
                    method: 'POST', credentials: 'same-origin', cache: 'no-store',
                    headers: {'Content-Type': 'application/json', 'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? ''},
                    body: JSON.stringify({ids: [...ids]}),
                });
                if (!response.ok) throw new Error();
                const payload = await response.json();
                if (request !== requestNumber) return;
                const present = new Map(payload.videos.map(video => [video.id, video]));
                const unavailable = Array.isArray(payload.unavailable) ? payload.unavailable : [...ids].filter(id => !present.has(id));
                reconcileLibrary(state, new Set([...present.keys(), ...unavailable]), present);
                for (const id of ids) if (!present.has(id)) videos.delete(id);
                for (const [id, video] of present) videos.set(id, video);
                if (unavailable.length) notice('Unavailable videos were removed from this browser.');
                persist();
            } catch {
                notice('The full list could not load. Your saved items are still on this browser.');
            }
        }
        render();
    }

    for (const button of tools.querySelectorAll('[data-panel]')) {
        button.addEventListener('click', () => open(button.getAttribute('aria-expanded') === 'true' ? null : button.dataset.panel));
    }
    tools.querySelector('[data-watch-manage-blocks]')?.addEventListener('click', event => {
        if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.defaultPrevented) return;
        window.addEventListener('pageshow', event => {
            if (event.persisted) location.reload();
        }, {once:true});
    });
    consent.addEventListener('change', () => {
        state.remember = consent.checked;
        if (!state.remember) state.positions = [];
        notice(state.remember ? 'Native videos will resume where you stopped.' : 'Saved positions cleared. Your queue is unchanged.');
        persist();
        render();
    });
    tools.querySelector('[data-watch-clear]').addEventListener('click', () => {
        state = readLibrary(null);
        notice('Saved videos and positions cleared. Remembering is off.');
        persist();
        render();
    });
    function bindActions(id, card) {
        card.querySelector('[data-watch-save]').addEventListener('click', () => {
            if (state.queue.includes(id)) {
                state.queue = state.queue.filter(key => key !== id);
                notice('Removed from Watch later.');
            } else if (state.queue.length >= limit) {
                notice('Your queue holds 24 videos. Remove one to add another.');
                const drawer = tools.closest('.cinema-library');
                if (drawer) drawer.open = true;
                open('queue');
                return;
            } else {
                state.queue.push(id);
                notice('Added to Watch later.');
            }
            persist();
            render();
        });
        card.querySelector('[data-watch-reset]').addEventListener('click', () => {
            state.positions = state.positions.filter(row => row.id !== id);
            const player = card.closest('[data-watch-card]').querySelector('[data-watch-player]');
            if (player?.readyState) player.currentTime = 0;
            persist();
            render();
            card.querySelector('[data-watch-save]').focus();
        });
    }
    for (const card of root.querySelectorAll('[data-watch-actions]')) register(card);
    root.addEventListener('mm:watch-cards', event => {
        for (const item of event.detail.items) register(item.querySelector('[data-watch-actions]'));
        render();
    });
    const selectedVideo = player => videos.get(Number(player.closest('[data-watch-card]')?.querySelector('[data-watch-actions]')?.dataset.id));
    root.addEventListener('loadedmetadata', event => {
        const player = event.target;
        if (!player.matches('[data-watch-player]')) return;
        const video = selectedVideo(player);
        const stamp = progress(video?.id);
        if (stamp && stamp.revision === video.revision && stamp.time < player.duration - 1) player.currentTime = stamp.time;
    }, true);
    const last = new WeakMap();
    function track(player, flush = false) {
        if (!state.remember || !player.matches('[data-watch-player]') || player.error || !player.readyState) return;
        const video = selectedVideo(player);
        if (!video || (!flush && Date.now() - (last.get(player) ?? 0) < 5000)) return;
        last.set(player, Date.now());
        recordPosition(state, video, player.currentTime, player.duration, player.ended);
        persist();
        if (flush) render();
        else refreshCard(video.id);
    }
    root.addEventListener('timeupdate', event => track(event.target), true);
    for (const type of ['ended', 'pause']) root.addEventListener(type, event => track(event.target, true), true);
    window.addEventListener('pagehide', () => {
        for (const player of root.querySelectorAll('video[data-watch-player]')) if (!player.paused) track(player, true);
    });
    window.addEventListener('storage', event => {
        if (event.key !== key && event.key !== null) return;
        const previousIds = [...state.queue, ...state.positions.map(row => row.id)];
        state = readLibrary(event.newValue);
        const newIds = [...state.queue, ...state.positions.map(row => row.id)];
        if (newIds.some(id => !previousIds.includes(id))) load();
        else render();
    });
    await load();
}
