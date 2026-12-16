// A missing cover leaves the collection icon in place.
for (const img of document.querySelectorAll('.mc-cover img')) {
    img.addEventListener('error', () => img.remove(), {once:true});
    if (img.complete && !img.naturalWidth) img.remove();
}

// The underlying details still work when native dialogs aren't available.
if (typeof HTMLDialogElement !== 'undefined' && HTMLDialogElement.prototype.showModal) {
    document.addEventListener('click', event => {
        const trigger = event.target.closest('.mc-options > summary, .bring-collection .bring-variants > summary');
        if (!trigger || event.defaultPrevented) return;
        event.preventDefault();
        editVariants(trigger);
    });
}

function editVariants(trigger) {
    const card = trigger.closest('.mc-item, .bring-card');
    const source = trigger.parentElement;
    const title = card.querySelector('.mc-product strong, .bring-title').textContent;
    const cover = card.querySelector('img.mc-photo, .bring-photo img');
    const modal = document.createElement('dialog');
    modal.className = 'mm-option-modal';
    modal.setAttribute('aria-labelledby', 'mm-variant-title');
    modal.innerHTML = `
        <div class="mv-heading">
            <h2 id="mm-variant-title"></h2>
            <button type="button" data-dismiss aria-label="Cancel variant changes">
                <svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M6 18 18 6"/></svg>
            </button>
        </div>
        <label class="mv-all"><input type="checkbox">All variants</label>
        <div class="mv-list" role="group" aria-label="Variants"></div>
        <div class="mv-actions"><span role="status"></span><button type="button" data-done>Done</button></div>`;
    modal.querySelector('h2').textContent = title;
    if (cover) {
        const photo = cover.cloneNode();
        photo.alt = '';
        photo.addEventListener('error', () => photo.remove());
        modal.querySelector('.mv-heading').prepend(photo);
    }

    // Edit copies so Cancel never changes a selection, and Done is a single undo step.
    const list = modal.querySelector('.mv-list');
    const all = modal.querySelector('.mv-all input');
    const checks = [];
    for (const row of source.querySelectorAll('label')) {
        const copy = row.cloneNode(true);
        copy.className = '';
        copy.dataset.variant = '';
        const input = copy.querySelector('input');
        if (input) {
            input.removeAttribute('name');
            input.checked = row.querySelector('input').checked;
            checks.push(input);
        }
        list.append(copy);
    }
    const initial = checks.map(input => input.checked);
    function sync() {
        const n = checks.filter(input => input.checked).length;
        all.indeterminate = n > 0 && n < checks.length;
        all.checked = n > 0 && n === checks.length;
        all.parentElement.hidden = checks.length < 2;
        modal.querySelector('[role=status]').textContent = checks.length ? n + ' of ' + checks.length + ' chosen' : '';
    }
    list.addEventListener('change', sync);
    all.onchange = () => {
        checks.forEach(input => input.checked = all.checked);
        sync();
    };
    modal.querySelector('[data-dismiss]').onclick = () => modal.close();
    modal.querySelector('[data-done]').onclick = () => {
        const detail = checks.map(input => input.checked);
        if (detail.some((value, i) => value !== initial[i])) {
            trigger.dispatchEvent(new CustomEvent('mm-variants', {detail}));
        }
        modal.close();
    };
    modal.addEventListener('close', () => {
        modal.remove();
        trigger.focus({preventScroll:true});
    }, {once:true});
    modal.addEventListener('click', event => {
        if (event.target !== modal) return;
        const {top, left, right, bottom} = modal.getBoundingClientRect();
        if (event.clientX < left || event.clientX > right || event.clientY < top || event.clientY > bottom) modal.close();
    });
    sync();
    document.body.append(modal);
    modal.showModal();
}
