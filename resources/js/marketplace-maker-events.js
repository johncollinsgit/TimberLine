import '../css/marketplace-maker-events.css';

const finder = document.querySelector('[data-event-finder]');
if (finder) {
    const tools = finder.querySelector('.me-tools');
    if (tools) {
        document.addEventListener('click', event => {
            if (!tools.contains(event.target)) tools.open = false;
        });
        tools.addEventListener('keydown', event => {
            if (event.key === 'Escape') {
                tools.open = false;
                tools.querySelector('summary').focus();
            }
        });
        tools.addEventListener('focusout', event => {
            // On iOS a tap on a link first moves focus to the surrounding main element.
            // Keep the link in place for the click. Outside taps still close the menu.
            const next = event.relatedTarget;
            if (next && !tools.contains(next) && !next.contains(tools)) tools.open = false;
        });
    }
    finder.querySelectorAll('.me-image img').forEach(watchCover);
    if (finder.querySelector('[data-event-controls]')) setupFinder(finder);
}

function watchCover(image) {
    const unavailable = () => { image.hidden = true; };
    image.addEventListener('error', unavailable, { once: true });
    image.addEventListener('load', () => { image.hidden = false; }, { once: true });
    if (image.loading !== 'lazy' && image.complete && !image.naturalWidth) unavailable();
}

function showCover(image, filtering) {
    if (!image) return;
    if (image.hidden) {
        // Retry a failed local cover once when the maker searches or follows a date.
        if (!filtering || image.dataset.coverRetried || new URL(image.src).origin !== location.origin) return;
        image.dataset.coverRetried = 'true';
    } else if (image.loading !== 'lazy') return;
    if (image.naturalWidth > 0) {
        image.loading = 'eager';
        return;
    }
    // WebKit can keep a deferred or interrupted request on the old element.
    // The clone keeps the fallback visible on retries until the photo loads.
    const eager = image.cloneNode();
    eager.loading = 'eager';
    watchCover(eager);
    image.replaceWith(eager);
}

// Compare local calendar dates without converting the event to the browser's time zone.
function includesDay(card, month, day) {
    const [year] = card.dataset.start.split('-').map(Number);
    const lastYear = Number(card.dataset.end.slice(0, 4));
    for (let y = year; y <= lastYear; y++) {
        const date = new Date(Date.UTC(y, month, day));
        const key = date.toISOString().slice(0, 10);
        if (date.getUTCMonth() === month && key >= card.dataset.start && key <= card.dataset.end) return true;
    }
    return false;
}

function setupFinder(root) {
    const search = root.querySelector('[data-event-search]');
    const mine = root.querySelector('[data-event-mine]');
    const empty = root.querySelector('[data-event-empty]');
    const count = root.querySelector('[data-event-count]');
    const normalize = value => value.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase();
    const cards = Array.from(root.querySelectorAll('[data-event-card]'));
    const terms = new Map(cards.map(card => [card, normalize(card.dataset.query)]));

    // Every date remains independently reachable without JS. Group plain listings only.
    function refresh(target = null) {
        const months = 'january february march april may june july august september october november december'.split(' ');
        const words = normalize(search.value).replace(/[.,]/g, ' ').trim().split(/\s+/);
        const pair = words.findIndex((word, i) => /^\d{1,2}$/.test(word) && i > 0 &&
            words[i - 1].length >= 3 && months.some(month => month.startsWith(words[i - 1])));
        const [month, day] = pair > 0 ? words.splice(pair - 1, 2) : [];
        const monthIndex = month ? months.findIndex(name => name.startsWith(month)) : -1;
        const own = mine.getAttribute('aria-pressed') === 'true';
        const series = new Map();
        let matches = 0;
        root.querySelectorAll('.me-dates').forEach(list => list.remove());
        for (const card of cards) {
            card.hidden = (own && !card.hasAttribute('data-mine')) ||
                (monthIndex !== -1 && !includesDay(card, monthIndex, Number(day))) ||
                !words.every(word => terms.get(card).includes(word));
            if (card.hidden) continue;
            matches++;
            const key = card.dataset.series;
            if (!key) continue;
            if (!series.has(key)) series.set(key, []);
            series.get(key).push(card);
        }
        for (const dates of series.values()) {
            if (dates.length < 2) continue;
            const first = dates.includes(target) ? target : dates[0];
            const list = document.createElement('details');
            list.className = 'me-dates';
            const title = document.createElement('summary');
            title.textContent = 'All ' + dates.length + ' dates';
            list.append(title);
            for (const date of dates) {
                date.hidden = date !== first;
                const link = document.createElement('a');
                link.href = date.querySelector('.me-link').href;
                link.textContent = date.dataset.date;
                list.append(link);
            }
            first.querySelector('.me-open').append(list);
        }
        // Filtering and folding can bring a previously hidden, lazy cover to the top.
        const filtering = own || Boolean(target) || search.value.trim() !== '';
        let promoted = 0;
        for (const card of cards) {
            if (card.hidden) continue;
            const image = card.querySelector('.me-image img');
            showCover(image, filtering);
            if (++promoted === 2) break;
        }
        empty.hidden = matches !== 0;
        count.textContent = matches + (matches === 1 ? ' date' : ' dates');
    }
    function reset() {
        search.value = '';
        mine.setAttribute('aria-pressed', 'false');
    }
    function followDate() {
        const target = cards.find(card => '#' + card.id === location.hash);
        if (target) reset();
        refresh(target);
        if (target) target.scrollIntoView({block: 'start'});
    }
    search.addEventListener('input', () => refresh());
    mine.addEventListener('click', () => {
        mine.setAttribute('aria-pressed', String(mine.getAttribute('aria-pressed') !== 'true'));
        refresh();
    });
    root.querySelector('[data-event-clear]').addEventListener('click', () => {
        reset();
        refresh();
        search.focus();
    });
    root.querySelector('[data-event-controls]').hidden = false;
    window.addEventListener('hashchange', followDate);
    followDate();
}
