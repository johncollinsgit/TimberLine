const tools = document.querySelector('[data-booth-search]');
const roster = document.querySelector('[data-booth-results]');
const search = tools.querySelector('input');
const empty = tools.querySelector('[data-no-booths]');
const entries = [...roster.querySelectorAll('[data-booth]')];
const normalize = value => value.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase().replace(/[^a-z0-9]/g, '');
const boothKey = value => normalize(value.replace(/^booth\s+/i, ''));

tools.hidden = false;
search.addEventListener('input', () => {
    const query = normalize(search.value);
    const booth = boothKey(search.value);
    const exact = entry => Number(!!booth && boothKey(entry.dataset.booth) === booth);
    const ranked = [...entries].sort((left, right) => exact(right) - exact(left));
    let any = false;
    for (const entry of ranked) {
        entry.hidden = !normalize(entry.textContent).includes(query);
        any ||= !entry.hidden;
    }
    roster.append(...ranked);
    empty.hidden = any;
});
