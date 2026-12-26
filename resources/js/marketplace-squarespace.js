import '../css/marketplace-squarespace.css';

const catalog = document.querySelector('[data-sq-catalog]');
if (catalog) {
    const all = catalog.querySelector('[data-sq-all]');
    const picked = catalog.querySelector('[data-sq-count]');
    const search = catalog.querySelector('[data-sq-find]');
    const cards = Array.from(catalog.querySelectorAll('[data-sq-card]'));
    const choices = card => [...card.querySelectorAll('input[type=checkbox]')];
    const labels = new Map(cards.map(card => [card, [
        card.querySelector('h2').textContent,
        ...choices(card).map(el => el.dataset.sku),
        ...card.querySelectorAll('.sq-option span, .sq-caption small'),
    ].map(v => typeof v === 'string' ? v : v?.textContent).join(' ').toLowerCase()]));

    function updateCard(card) {
        const fields = choices(card);
        const count = fields.filter(el => el.checked).length;
        card.classList.toggle('is-selected', count > 0);
        const label = card.querySelector('[data-sq-toggle]');
        if (label) label.textContent = count ? 'Selected' : 'Select';
        const open = card.querySelector('[data-sq-open]');
        if (!open) return;
        open.textContent = count ? count + ' of ' + fields.length + ' selected' : 'Choose options';
        open.setAttribute('aria-label', open.textContent + ' for ' + card.querySelector('h2').textContent);
        card.querySelector('[data-sq-select]').textContent = count === fields.length ? 'Clear options' : 'Select all options';
    }
    function updateAction() {
        if (!picked) return;
        const total = catalog.querySelectorAll('input[type=checkbox]:checked').length;
        all.hidden = total > 0 || !!search.value.trim();
        picked.hidden = !all.hidden;
        picked.disabled = !total;
        picked.textContent = total ? 'Import selected (' + total + ')' : 'Select products';
    }
    search?.addEventListener('input', () => {
        const query = search.value.trim().toLowerCase();
        for (const card of cards) card.hidden = !labels.get(card).includes(query);
        catalog.querySelector('[data-sq-none]').hidden = cards.some(card => !card.hidden);
        updateAction();
    });
    catalog.addEventListener('change', event => {
        const card = event.target.closest('[data-sq-card]');
        if (card) { updateCard(card); updateAction(); }
    });
    catalog.addEventListener('click', event => {
        const button = event.target.closest('button');
        const card = button?.closest('[data-sq-card]');
        if (!card) return;
        const dialog = card.querySelector('dialog');
        if (button.hasAttribute('data-sq-open')) dialog.showModal();
        if (button.hasAttribute('data-sq-close')) dialog.close();
        if (button.hasAttribute('data-sq-select')) {
            const fields = choices(card);
            const check = fields.some(el => !el.checked);
            fields.forEach(el => { el.checked = check; });
            updateCard(card);
            updateAction();
        }
    });
    catalog.addEventListener('submit', event => {
        const form = event.target;
        if (form !== all && form.id !== 'sq-picked') return;
        if (catalog.getAttribute('aria-busy') === 'true') { event.preventDefault(); return; }
        catalog.setAttribute('aria-busy','true');
        const action = form === all ? all.querySelector('button') : picked;
        if (action) { action.disabled = true; action.textContent = 'Importing…'; }
    });
    window.addEventListener('pageshow', () => {
        if (catalog.getAttribute('aria-busy') === 'true') { location.reload(); return; }
        cards.forEach(updateCard);
        updateAction();
    });
}
