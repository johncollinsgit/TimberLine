// A full navigation replaces the audio element. Transfer only the final seconds,
// in this tab, for this signed-in member. No replay, cookie or persistent playlist.
const scope = document.querySelector('meta[name="mm-welcome"]')?.content;
const key = 'mm:welcome:outro';
let playing;
let deadline;
let stopTimer;
let blocked = false;
let stop = document.querySelector('[data-arrival-stop]');

export function endOutro() {
    if (!playing) return;
    clearTimeout(stopTimer);
    playing.pause();
    if (playing.hasAttribute('data-welcome-outro')) playing.remove();
    playing = null;
    stop.hidden = true;
    blocked = false;
    document.removeEventListener('play', otherAudio, true);
    document.removeEventListener('click', retry, true);
    document.removeEventListener('keydown', retry, true);
}

function otherAudio(event) {
    if (event.target instanceof HTMLMediaElement && event.target !== playing && !event.target.muted) endOutro();
}

function retry() {
    if (!blocked || !playing || Date.now() >= deadline) return;
    blocked = false;
    if (Number.isFinite(playing.duration)) playing.currentTime = Math.max(0, playing.duration - (deadline - Date.now()) / 1000);
    playing.play().catch(endOutro);
}

export function finishWelcome(song, until = Date.now() + 10000) {
    if (!stop || until <= Date.now()) return;
    playing = song;
    deadline = until;
    stop.hidden = false;
    stop.onclick = endOutro;
    song.addEventListener('ended', endOutro, {once:true});
    song.addEventListener('error', endOutro, {once:true});
    stopTimer = setTimeout(endOutro, until - Date.now());
    document.addEventListener('play', otherAudio, true);
}

function resume() {
    let saved;
    try {
        saved = sessionStorage.getItem(key);
        sessionStorage.removeItem(key);
        if (!scope || !saved) return;
        saved = JSON.parse(saved);
    } catch { return; }
    const now = Date.now();
    if (saved?.scope !== scope || !Number.isFinite(saved.until) || !Number.isFinite(saved.at)
        || saved.until <= now || saved.until > now + 10000 || saved.at > now || saved.at < now - 10000
        || !Number.isFinite(saved.from) || saved.from < 28 || saved.from >= 41) return;

    const song = new Audio('/audio/marketplace/between-saturdays-v1.mp3');
    song.hidden = true;
    song.dataset.welcomeOutro = '';
    document.body.append(song);
    if (!stop) {
        stop = document.createElement('button');
        stop.type = 'button';
        stop.className = 'mm-stop-outro';
        stop.textContent = 'Stop music';
        document.body.append(stop);
    }
    finishWelcome(song, saved.until);
    song.currentTime = saved.from + (now - saved.at) / 1000;
    song.play().catch(error => {
        if (playing !== song) return;
        if (error.name !== 'NotAllowedError') return endOutro();
        // Some browsers require a fresh gesture after a full page load.
        blocked = true;
        document.addEventListener('click', retry, true);
        document.addEventListener('keydown', retry, true);
    });
}
if (scope) {
    resume();
    window.addEventListener('pageshow', event => { if (event.persisted) resume(); });
    window.addEventListener('pagehide', () => {
        if (!playing) return;
        const at = Date.now();
        if (at < deadline && (!playing.paused || blocked)) {
            try {
                sessionStorage.setItem(key, JSON.stringify({scope, at, until:deadline, from:playing.currentTime}));
            } catch { /* Private browsing may disable session storage. */ }
        }
        endOutro();
    });
}
