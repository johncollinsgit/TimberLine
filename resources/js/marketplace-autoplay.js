// Pass consent to one specific next page. A shared URL alone never opts a viewer in.
const handoff = 'mm.watch.next.v1';
const film = url => /^\/watch\/(\d+)\/?$/.exec(url.pathname)?.[1];

const index = url => /^\/watch\/?$/.test(url.pathname);

export function nextFilm(current, target, visited, external = false) {
    if (external || !target || target.origin !== current.origin || (!film(current) && !index(current)) || !film(target)) return false;
    return film(current) !== film(target) && !visited.includes(film(target));
}

export function sendNext(storage, scope, current, target, visited, leadId) {
    if (!scope || !nextFilm(current, target, visited)) return false;
    const from = film(current) || leadId;
    if (!/^\d+$/.test(from) || from === film(target)) return false;
    try {
        storage.setItem(handoff, JSON.stringify({scope, to: film(target), fromIndex: index(current), path: [...visited, from], at: Date.now()}));
        target.searchParams.set('play', 'next');
        return true;
    } catch { return false; }
}

export function receiveNext(storage, scope, current, referrer) {
    if (current.searchParams.get('play') !== 'next') return null;
    try {
        const raw = storage.getItem(handoff);
        storage.removeItem(handoff);
        const {scope: owner, to, path, at, fromIndex} = JSON.parse(raw);
        const previous = new URL(referrer);
        if (!scope || owner !== scope || to !== film(current) || !Array.isArray(path)
            || !Number.isFinite(at) || Math.abs(Date.now() - at) > 60000
            || (fromIndex ? !index(previous) : path.at(-1) !== film(previous)) || !nextFilm(previous, current, path)) return null;
        return path;
    } catch { return null; }
}
