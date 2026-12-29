import './marketplace-pickup-drafts.js';
import './marketplace-maker-arrival.js';
import { orderThread } from './marketplace-order-thread.js';
import { recordDialogs } from './marketplace-record-dialog.js';
import './marketplace-home-picker.js';
import './marketplace-notice-counts.js';
import './marketplace-reward-guide.js';
import './marketplace-application-dialog.js';
import './marketplace-pickup-clock.js';
import './marketplace-variants.js';
import './marketplace-collections.js';
import '../css/marketplace-management.css';
import '../css/marketplace-maker-home.css';
import '../css/marketplace-store.css';
import '../css/marketplace-finances.css';
import './marketplace-market-plan.js';
import './marketplace-maker-events.js';
import '../css/marketplace-sales.css';
import '../css/marketplace-order-dialog.css';

// The directory filters and navigation run locally. The order thread has its own authorized endpoint.
const sidebar = document.getElementById('mm-navigation');
const workspace = document.querySelector('[data-mm-workspace]');
const menu = document.querySelector('[data-mm-menu]');
const backdrop = document.querySelector('[data-mm-backdrop]');
const mobile = matchMedia('(max-width: 800px)');
let navOpener = null;
function setNav(open, restore = true) {
    open = open && mobile.matches;
    // WebKit does not always focus a clicked button, and inert can blur it.
    // The menu is this drawer's explicit opener, so retain it before inert.
    if (open) navOpener = menu;
    document.body.classList.toggle('mm-nav-open', open);
    sidebar.inert = mobile.matches && !open;
    workspace.inert = open;
    backdrop.hidden = !open;
    menu.setAttribute('aria-expanded', String(open));
    if (open) {
        sidebar.setAttribute('role', 'dialog');
        sidebar.setAttribute('aria-modal', 'true');
        sidebar.querySelector('[data-mm-close-nav]').focus();
    } else {
        sidebar.removeAttribute('role'); sidebar.removeAttribute('aria-modal');
        if (restore && navOpener) { navOpener.focus(); navOpener = null; }
    }
}
menu?.addEventListener('click', () => setNav(true));
backdrop?.addEventListener('click', () => setNav(false));
sidebar?.querySelector('[data-mm-close-nav]').addEventListener('click', () => setNav(false));
if (sidebar) {
    mobile.addEventListener('change', () => setNav(false));
    setNav(false, false);
}
document.addEventListener('keydown', event => {
    if (!document.body.classList.contains('mm-nav-open')) return;
    if (event.key === 'Escape') { event.preventDefault(); setNav(false); }
    if (event.key === 'Tab') {
        const items = [...sidebar.querySelectorAll('a,button')].filter(el => el.getClientRects().length);
        const first = items[0], last = items.at(-1);
        if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
        else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
    }
});

const search = document.querySelector('[data-mm-search]');
const status = document.querySelector('select[data-mm-status]');
const rows = [...document.querySelectorAll('[data-mm-row]')];
const sales = document.querySelector('[data-ms-tools]');
const views = [...document.querySelectorAll('[data-ms-view]')];
const sort = sales?.querySelector('[data-ms-sort]');
const clearButton = document.querySelector('[data-mm-clear]');
let view = '';
// Cache the text once. Avoid indexing form fields, addresses or command labels.
const terms = sales ? new Map(rows.map(row => {
    const title = (row.querySelector('summary') || row).textContent;
    const options = [...row.querySelectorAll('.ms-option')].map(option => option.textContent);
    return [row, [title, ...options].join(' ').toLocaleLowerCase()];
})) : null;
if (sales && rows.length) {
    sales.hidden = false;
    countViews();
    views.forEach(button => {
        const key = button.dataset.msView;
        button.addEventListener('click', () => {
            view = key;
            applyFilters();
            urlState({ status: view }, true);
        });
    });
    sort.addEventListener('change', () => {
        sortRows();
        urlState({ sort: sort.value }, true);
    });
}
function countViews() {
    views.forEach(button => {
        const key = button.dataset.msView;
        const total = key ? rows.filter(row => row.dataset.mmStatus === key || row.dataset.msFlag === key).length : rows.length;
        button.querySelector('span').textContent = total;
        // A filtered deep link still needs its selected chip and a way back to All.
        if (key && sales.closest('.ms-products')) button.dataset.unused = String(total === 0 || total === rows.length);
    });
}
function sortRows() {
    if (!sort || !rows.length) return;
    const [key, direction] = sort.value.split('-');
    const collator = new Intl.Collator(undefined, { numeric: true, sensitivity: 'base' });
    const ordered = rows.map(row => ({
        row,
        value: key === 'name' ? row.querySelector('[data-ms-name]').textContent.trim() : Number(row.getAttribute('data-ms-' + key) ?? NaN)
    })).sort((a, b) => {
        // Unknown stock belongs at the end in either direction.
        if (Number.isNaN(a.value) || Number.isNaN(b.value)) return Number(Number.isNaN(a.value)) - Number(Number.isNaN(b.value));
        return (key === 'name' ? collator.compare(a.value, b.value) : a.value - b.value) * (direction === 'desc' ? -1 : 1);
    });
    const parent = rows[0].parentElement;
    ordered.forEach(({row}, index) => {
        if (parent.children[index] !== row) parent.insertBefore(row, parent.children[index] || null);
    });
}
const count = document.querySelector('[data-mm-count]');
const empty = document.querySelector('[data-mm-empty]');
const records = [...document.querySelectorAll('details[data-mm-detail]')];
let restoring = false;
function urlState(values, push = false) {
    const url = new URL(location.href);
    Object.entries(values).forEach(([key, value]) => value ? url.searchParams.set(key, value) : url.searchParams.delete(key));
    if (url.href !== location.href) history[push ? 'pushState' : 'replaceState'](null, '', url);
    syncProfileLinks();
}
function syncProfileLinks() {
    const current = new URL(location.href);
    const limits = { q: 160, status: 40, detail: 80, from: 10, to: 10, maker: 20, customer: 254, include_test: 1, review: 1, maker_page: 10 };
    document.querySelectorAll('[data-mm-profile-link], [data-mm-directory-back]').forEach(link => {
        const target = new URL(link.href, location.href);
        if (target.origin !== current.origin) return;
        const back = link.hasAttribute('data-mm-directory-back');
        if (back ? target.pathname !== '/marketplace/operations' : !/^\/marketplace\/operations\/makers\/\d+$/.test(target.pathname)) return;
        Object.entries(limits).forEach(([key, max]) => {
            const value = current.searchParams.get(key);
            if (value && value.length <= max) target.searchParams.set(key, value);
            else target.searchParams.delete(key);
        });
        if (back) target.searchParams.set('tab', 'makers');
        link.href = target.href;
    });
}
function applyFilters() {
    const query = (search?.value || '').trim().toLocaleLowerCase();
    const filter = status?.value || view;
    let shown = 0;
    rows.forEach(row => {
        const matches = (terms ? terms.get(row) : (row.dataset.mmSearch || row.textContent).toLocaleLowerCase()).includes(query) && (!filter || row.dataset.mmStatus === filter || row.dataset.msFlag === filter);
        row.hidden = !matches;
        if (matches) shown++;
    });
    views.forEach(button => button.setAttribute('aria-pressed', String(button.dataset.msView === view)));
    if (sales) clearButton.hidden = !query && !view;
    if (count) count.textContent = sales
        ? (query || filter ? shown + ' of ' + rows.length + ' shown' : '')
        : shown + ' of ' + rows.length + ' loaded';
    if (empty) empty.hidden = shown !== 0 || (sales && !rows.length);
}
search?.addEventListener('input', () => { applyFilters(); if (!sales) urlState({ q: search.value }); });
status?.addEventListener('change', () => { applyFilters(); urlState({ status: status.value }); });
document.querySelector('[data-mm-clear]')?.addEventListener('click', () => {
    if (search) search.value = '';
    if (status) status.value = '';
    view = '';
    applyFilters(); urlState({ q: '', status: '' }); search?.focus();
});
records.forEach(record => record.addEventListener('toggle', () => {
    if (restoring) return;
    const selected = new URL(location.href).searchParams.get('detail');
    if (record.open && selected !== record.dataset.mmDetail) {
        records.forEach(other => { if (other !== record) other.open = false; });
        urlState({ detail: record.dataset.mmDetail }, true);
    } else if (!record.open && selected === record.dataset.mmDetail && !records.some(item => item.open)) {
        urlState({ detail: '' }, true);
    }
}));
function restoreState() {
    restoring = true;
    const params = new URL(location.href).searchParams;
    // Keep new customer searches out of URLs, history and referrers.
    if (search && !sales) search.value = params.get('q') || '';
    if (sales) {
        view = views.some(button => button.dataset.msView === params.get('status')) ? params.get('status') : '';
        sort.value = [...sort.options].find(option => option.value === params.get('sort'))?.value || sort.options[0].value;
        sortRows();
    }
    if (status) status.value = [...status.options].some(option => option.value === params.get('status')) ? params.get('status') : '';
    records.forEach(record => {
        record.open = record.dataset.mmDetail === params.get('detail') || !!record.querySelector('[data-restore-listing]');
    });
    applyFilters();
    syncProfileLinks();
    const selected = records.find(record => record.open && !record.hidden);
    if (selected) requestAnimationFrame(() => selected.scrollIntoView({ block: 'nearest' }));
    // Native toggle events are queued tasks; wait until they have been delivered.
    setTimeout(() => { restoring = false; }, 0);
}
addEventListener('popstate', restoreState);
restoreState();
document.querySelectorAll('.od-card[data-with-contact]').forEach(orderThread);
recordDialogs(document.querySelector('.ms-directory'));

// Keep the current order and conversation open. Only replace the handoff controls
// after the server has rechecked the order and the buyer's current permissions.
document.querySelectorAll('[data-pickup-handoff]').forEach(panel => {
    const row = panel.closest('[data-mm-detail]');
    panel.addEventListener('submit', async event => {
        if (!panel.closest('dialog[open]')) return;
        event.preventDefault();
        if (panel.ariaBusy === 'true') return;
        const form = event.target;
        const error = panel.querySelector('[role=alert]');
        const code = form.elements.namedItem('pickup_code');
        const buttons = panel.querySelectorAll('button');
        error.hidden = true;
        code?.removeAttribute('aria-invalid');
        panel.ariaBusy = 'true';
        buttons.forEach(button => button.disabled = true);
        try {
            const response = await fetch(form.getAttribute('action'), {
                method:'POST', mode:'same-origin', redirect:'error', headers:{Accept:'application/json'},
                body:new URLSearchParams(new FormData(form)),
            });
            const result = await response.json();
            if (response.status === 422) {
                if (code && result.message === 'Enter the pickup code shown on the customer’s order.') {
                    error.textContent = 'Code didn’t match. Check the 8 characters on the buyer’s order and try again.';
                    code.setAttribute('aria-invalid', 'true');
                    code.focus();
                    code.select();
                } else {
                    error.textContent = form.elements.namedItem('pickup_method')
                        ? 'Check the buyer’s approved name or use their pickup code.'
                        : 'Check the order details before trying again.';
                }
                error.hidden = false;
                return;
            }
            if (!response.ok || !['ready','fulfilled'].includes(result.status) ||
                (result.status === 'ready' && !result.handoff)) throw Error();
            panel.innerHTML = result.handoff;
            row.querySelector('[data-prep-estimate]')?.remove();
            row.dataset.mmStatus = result.status;
            row.querySelector('.od-product .ms-pill').textContent = result.status === 'ready' ? 'Ready' : 'Collected';
            row.querySelector('summary .ms-pill').textContent = result.status === 'ready' ? 'Ready' : 'Fulfilled';
            terms?.set(row, row.querySelector('summary').textContent.toLocaleLowerCase());
            countViews();
            const dialog = panel.closest('dialog');
            if (dialog.open) {
                dialog.querySelector('[data-dismiss]').focus({preventScroll:true});
                dialog.addEventListener('close', applyFilters, {once:true});
            } else applyFilters();
        } catch {
            error.textContent = 'Couldn’t confirm this update. Refresh the order before handing it over.';
            error.hidden = false;
        } finally {
            panel.ariaBusy = 'false';
            buttons.forEach(button => button.disabled = false);
        }
    });
});

// Old bookmarks, notifications and redirects can still point to a fragment.
document.querySelectorAll('[data-listing-delivery-link]').forEach(link => {
    const delivery = document.getElementById(link.hash.slice(1));
    if (!delivery) return;

    link.addEventListener('click', event => {
        event.preventDefault();
        delivery.closest('.mm-record-body details[id]').open = true;
        delivery.focus();
    });
});
const currentSection = document.querySelector('[data-maker-section]')?.dataset.makerSection;
function openMakerSection() {
    const id = location.hash.slice(1);
    const section = id === 'new-product' || /^edit-product-\d+$/.test(id) ? 'products' : id;
    const sections = ['products', 'orders', 'customers', 'pickups', 'booth-fees', 'markets', 'connection', 'business-details', 'storefronts', 'earnings', 'agreements'];
    if (sections.includes(section) && section !== currentSection) {
        const destination = new URL(location.href);
        destination.searchParams.set('tab', section);
        location.replace(destination);
    } else if (id === 'new-product' && currentSection === 'products') {
        const form = document.getElementById(id);
        if (!form) return;
        form.open = true;
        form.scrollIntoView({ block: 'start' });
    }
}
if (currentSection) {
    // Reopening the editor after collapsing it does not change the fragment.
    document.querySelector('a[href="#new-product"]')?.addEventListener('click', () => {
        if (location.hash === '#new-product') openMakerSection();
    });
    addEventListener('hashchange', openMakerSection);
    openMakerSection();
}
if (document.body.dataset.mmRole === 'maker') {
    document.querySelectorAll('form').forEach(form => form.addEventListener('submit', () => {
        const pane = form.closest('[data-mm-pane]');
        if (!pane) return;
        // A redirect without a fragment inherits this one in the browser.
        // The server still receives the exact existing command path and fields.
        // A control named "action" shadows the form's DOM action property.
        const action = new URL(form.getAttribute('action') || location.href, document.baseURI);
        action.hash = pane.id;
        form.setAttribute('action', action.href);
    }));
}
document.body.dataset.mmReady = 'true';

function filterMakerTools(search, rows, empty, sections = []) {
    if (!search || !rows.length) return;
    search.hidden = false;
    const update = () => {
        const term = search.value.trim().toLowerCase();
        const words = term.split(/\s+/);
        for (const row of rows) {
            const text = (row.textContent + ' ' + (row.dataset.terms || '')).toLowerCase();
            row.hidden = !words.every(word => text.includes(word));
        }
        for (const section of sections) section.hidden = !section.querySelector('a:not([hidden])');
        if (empty) empty.hidden = rows.some(row => !row.hidden);
    };
    search.addEventListener('input', update);
    update();
}
filterMakerTools(document.querySelector('[data-catalog-search]'), [...document.querySelectorAll('[data-catalog-item]')], document.querySelector('[data-catalog-empty]'));
filterMakerTools(document.querySelector('[data-tool-search]'), [...document.querySelectorAll('.mh-more a')], document.querySelector('[data-tools-empty]'), document.querySelectorAll('.mh-more section'));

filterMakerTools(document.querySelector('[data-group-search]'), [...document.querySelectorAll('.ms-pick-groups a')], document.querySelector('[data-no-groups]'));

const selection = document.querySelector('form[data-selection]');
if (selection && selection.querySelector('[data-selection-count]')) {
    const choices = [...selection.querySelectorAll('input[name="variants[]"]')];
    const all = selection.querySelector('[data-select-matching]');
    const count = selection.querySelector('[data-selection-count]');
    const submit = selection.querySelector('button[name="share"]');
    const search = document.querySelector('[data-catalog-search]');
    const review = selection.querySelector('[data-review-selection]');
    const consent = selection.querySelector('[name=confirm_collection]');
    const summary = selection.querySelector('[data-share-dialog]');
    const open = selection.querySelector('[data-review-group]');
    const modal = summary && typeof summary.showModal === 'function';
    if (modal) {
        const names = summary.querySelector('ul');
        consent.disabled = false;
        consent.required = true;
        open.hidden = false;
        open.addEventListener('click', () => {
            const checked = choices.filter(input => input.checked);
            if (!checked.length || checked.some(input => input.closest('[data-catalog-item]').hidden)) return;
            consent.checked = false;
            names.replaceChildren(...checked.map(input => {
                const line = document.createElement('li');
                const card = input.closest('[data-catalog-item]');
                line.textContent = card.querySelector('strong').textContent + ' · ' + card.querySelector('p').textContent.trim();
                return line;
            }));
            summary.querySelector('[data-final-count]').textContent = checked.length + (checked.length === 1 ? ' option' : ' options');
            summary.showModal();
            refreshSelection();
            names.scrollTop = 0;
        });
        summary.querySelector('[data-edit-group]').addEventListener('click', () => summary.close());
        summary.addEventListener('close', () => { consent.checked = false; refreshSelection(); });
    }
    const shown = () => choices.filter(input => !input.closest('[data-catalog-item]').hidden);
    function refreshSelection() {
        const visible = shown();
        const picked = choices.filter(input => input.checked);
        const filtered = picked.filter(input => !visible.includes(input)).length;
        count.hidden = false;
        count.textContent = picked.length + ' selected' + (filtered ? ' (' + filtered + ' hidden by filter)' : '');
        all.hidden = !visible.length;
        if (all.dataset.wholeGroup === '1') {
            all.querySelector('span').textContent = (search.value.trim() ? 'Select all shown on this page' : 'Select entire collection') + ' (' + visible.length + ')';
        }
        const every = visible.length > 0 && visible.every(input => input.checked);
        all.setAttribute('aria-checked', every ? 'true' : visible.some(input => input.checked) ? 'mixed' : 'false');
        submit.disabled = !picked.length || filtered > 0;
        if (modal) {
            open.disabled = !picked.length;
            open.hidden = !!filtered;
            submit.disabled = submit.disabled || !consent.checked || !summary.open;
        }
        review.hidden = !filtered;
        review.textContent = 'Clear filter and review';
    }
    all.addEventListener('click', () => {
        const checked = all.getAttribute('aria-checked') !== 'true';
        if (consent) consent.checked = false;
        for (const input of shown()) input.checked = checked;
        refreshSelection();
    });
    review.addEventListener('click', () => {
        search.value = '';
        search.dispatchEvent(new Event('input'));
        choices.find(input => input.checked)?.focus();
    });
    selection.addEventListener('submit', event => {
        refreshSelection();
        if (submit.disabled) event.preventDefault();
    });
    selection.addEventListener('change', event => {
        if (consent && event.target !== consent) consent.checked = false;
        refreshSelection();
    });
    document.querySelector('[data-catalog-search]').addEventListener('input', refreshSelection);
    window.addEventListener('pageshow', refreshSelection);
    refreshSelection();
}
