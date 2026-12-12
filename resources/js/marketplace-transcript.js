import '../css/marketplace-transcript.css';

const pageSize = 80;
const clock = seconds => {
    const parts = [Math.floor(seconds / 60) % 60, Math.floor(seconds % 60)];
    if (seconds >= 3600) parts.unshift(Math.floor(seconds / 3600));
    return parts.map((part, i) => i ? String(part).padStart(2, '0') : String(part)).join(':');
};
const seconds = stamp => stamp.split(':').reduce((sum, part) => sum * 60 + Number(part), 0);
const normalize = text => text.toLocaleLowerCase().replace(/\s+/g, ' ').trim();

// The captions endpoint returns the reviewed, plain-text WebVTT subset.
function readCues(file) {
    const blocks = file.trim().replace(/\r\n?/g, '\n').split(/\n[ \t]*\n+/);
    if (blocks.shift() !== 'WEBVTT') return [];
    const cues = [];
    for (const block of blocks) {
        const lines = block.split('\n');
        if (!lines[0].includes('-->')) lines.shift();
        const times = lines.shift()?.match(/^((?:\d{2,}:)?[0-5]\d:[0-5]\d\.\d{3}) --> ((?:\d{2,}:)?[0-5]\d:[0-5]\d\.\d{3})$/);
        if (!times) continue;
        const start = seconds(times[1]);
        const end = seconds(times[2]);
        const text = lines.join('\n').trim().replace(/&(amp|lt|gt);/g, (_, entity) => ({amp: '&', lt: '<', gt: '>'})[entity]);
        if (text && start < end) cues.push({start, end, text, search: normalize(text)});
    }
    return cues.sort((a, b) => a.start - b.start);
}

function highlight(button, active) {
    if (active === button.hasAttribute('aria-current')) return;
    if (active) button.setAttribute('aria-current', 'time');
    else button.removeAttribute('aria-current');
}

// Keep the page still, including on phones. Only the list itself may scroll.
const keyboardFocus = list => list.contains(document.activeElement) && document.activeElement.matches(':focus-visible');
function reveal(list, button) {
    if (!button || keyboardFocus(list)) return;
    const box = list.getBoundingClientRect();
    const row = button.getBoundingClientRect();
    if (row.top < box.top || row.bottom > box.bottom) {
        list.scrollTop += row.top - box.top - Math.max(0, (box.height - row.height) / 2);
    }
}

export function mountTranscript(detail) {
    const guide = detail?.querySelector('[data-mm-guide]');
    if (!guide || guide.dataset.mounted) return;
    guide.dataset.mounted = 'true';
    const chapters = [...guide.querySelectorAll('[data-mm-chapter]')];
    const moments = [...guide.querySelectorAll('[data-mm-moment]')];
    const tabs = [...guide.querySelectorAll('[data-mm-view]')];
    const list = guide.querySelector('[data-mm-cues]');
    const follow = guide.querySelector('[data-mm-follow]');
    const search = guide.querySelector('[data-mm-query]');
    const output = guide.querySelector('[data-mm-result]');
    const retry = guide.querySelector('[data-mm-retry]');
    const previous = guide.querySelector('[data-mm-back]');
    const next = guide.querySelector('[data-mm-forward]');
    let mode = '';
    let playback = null;
    let all = null;
    let matches = [];
    let page = 0;
    let loading = false;

    function sync() {
        if (playback === null) return;
        if (mode === 'transcript' && matches.length) {
            // A binary search keeps seeking fast even for hour-long recordings.
            let low = 0, high = matches.length;
            while (low < high) {
                const mid = (low + high) >>> 1;
                if (matches[mid].start <= playback) low = mid + 1;
                else high = mid;
            }
            const index = low - 1;
            const active = index >= 0 && playback < matches[index].end;
            const auto = follow.checked && !search.value && !keyboardFocus(list);
            if (auto && active && Math.floor(index / pageSize) !== page) render(Math.floor(index / pageSize));
            const first = page * pageSize;
            for (let i = 0; i < list.children.length; i++) {
                const cue = matches[first + i];
                highlight(list.children[i], playback >= cue.start && playback < cue.end);
            }
            if (auto && active) reveal(list, list.children[index - first]);
        } else if (mode === 'chapters') {
            for (const [i, button] of chapters.entries()) {
                const active = playback >= Number(button.dataset.seconds) && (!chapters[i + 1] || playback < Number(chapters[i + 1].dataset.seconds));
                if (active && !button.hasAttribute('aria-current')) reveal(button.parentElement, button);
                highlight(button, active);
            }
        } else if (mode === 'moments') {
            for (const button of moments) {
                highlight(button, playback >= Number(button.dataset.seconds) && (!button.dataset.end || playback < Number(button.dataset.end)));
            }
        }
    }

    function render(number) {
        page = number;
        const first = page * pageSize;
        const group = document.createDocumentFragment();
        for (const cue of matches.slice(first, first + pageSize)) {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'watch-guide-jump';
            button.dataset.seconds = String(cue.start);
            const stamp = document.createElement('span');
            stamp.textContent = clock(cue.start);
            const label = document.createElement('span');
            label.textContent = cue.text;
            button.append(stamp, label);
            group.append(button);
        }
        list.replaceChildren(group);
        list.scrollTop = 0;
        guide.querySelector('[data-mm-pages]').hidden = matches.length <= pageSize;
        previous.disabled = page === 0;
        next.disabled = first + pageSize >= matches.length;
        output.textContent = !matches.length ? 'No matching lines. Try a different word.' :
            matches.length > pageSize ? 'Lines ' + (first + 1) + '–' + (first + list.children.length) + ' of ' + matches.length :
                matches.length + (matches.length === 1 ? ' line' : ' lines');
    }

    function filter() {
        if (!all) return;
        const query = normalize(search.value);
        matches = query ? all.filter(cue => cue.search.includes(query)) : all;
        render(0);
        sync();
    }

    async function load() {
        if (all || loading) return;
        loading = true;
        retry.hidden = true;
        output.textContent = 'Loading transcript…';
        try {
            const response = await fetch(guide.dataset.captionsUrl, {credentials: 'same-origin'});
            if (!response.ok) throw new Error();
            const cues = readCues(await response.text());
            if (!cues.length) throw new Error();
            all = cues;
            filter();
        } catch {
            output.textContent = 'The transcript could not be loaded. You can still watch the video.';
            retry.hidden = false;
        } finally {
            loading = false;
        }
    }

    if (list) {
        retry.addEventListener('click', load);
        search.addEventListener('input', filter);
        follow.addEventListener('change', sync);
        for (const event of ['wheel', 'touchmove']) {
            list.addEventListener(event, () => { follow.checked = false; }, {passive: true});
        }
        for (const [control, increment] of [[previous, -1], [next, 1]]) {
            control.addEventListener('click', () => {
                follow.checked = false;
                render(page + increment);
                sync();
                list.firstElementChild?.focus({preventScroll:true});
            });
        }
    }
    for (const tab of tabs) {
        tab.addEventListener('click', () => {
            mode = mode === tab.dataset.mmView ? '' : tab.dataset.mmView;
            for (const option of tabs) {
                const open = mode === option.dataset.mmView;
                option.setAttribute('aria-expanded', String(open));
                guide.querySelector('#' + option.getAttribute('aria-controls')).hidden = !open;
            }
            if (mode === 'transcript') load();
            sync();
        });
    }
    guide.addEventListener('click', event => {
        const button = event.target.closest('button[data-seconds]');
        if (!button) return;
        const start = Number(button.dataset.seconds);
        if (Number.isFinite(start) && start >= 0) {
            detail.dispatchEvent(new CustomEvent('mm:seek', {bubbles: true, detail: {seconds: start}}));
        }
    });
    for (const event of ['loadedmetadata', 'timeupdate', 'seeked', 'ended']) {
        detail.addEventListener(event, ({target}) => {
            if (!(target instanceof HTMLVideoElement) || !target.matches('[data-watch-player]')) return;
            playback = event === 'ended' ? null : target.currentTime;
            if (playback === null) guide.querySelectorAll('[aria-current="time"]').forEach(button => highlight(button, false));
            else sync();
        }, true);
    }
    guide.hidden = false;
}
