// Keep each form in its original record. Moving between rows never submits or resets it.
export function recordDialogs(root) {
    if (!root || !window.HTMLDialogElement?.prototype.showModal) return;
    const rows = [...root.querySelectorAll('details[data-mm-detail]')];
    let active = null;
    const available = () => [...root.querySelectorAll('details[data-mm-detail]:not([hidden])')];
    // Broken images reveal the same local fallback as records without photography.
    root.addEventListener('error', event => {
        if (event.target.matches?.('.ms-photo img')) event.target.remove();
    }, true);
    root.querySelectorAll('.ms-photo img').forEach(img => {
        if (img.complete && !img.naturalWidth) img.remove();
    });
    function show(row, restore = true) {
        const dialog = row?.querySelector(':scope > dialog');
        if (!dialog || row.hidden || dialog.open) return;
        if (active && active !== row) dismiss(false);
        const choices = available();
        const index = choices.indexOf(row);
        active = row;
        row.open = true;
        dialog.querySelector('[data-position]').textContent = (index + 1) + ' of ' + choices.length;
        dialog.querySelectorAll('[data-step]').forEach(b => b.disabled = choices.length < 2);
        dialog.showModal();
        dialog.querySelectorAll('.od-card').forEach(card => card.dispatchEvent(new Event('recordshown')));
        dialog.querySelector('.record-scroll').scrollTop = 0;
        if (restore) dialog.querySelector('[data-dismiss]').focus({preventScroll:true});
    }
    function dismiss(focus = true) {
        if (!active) return;
        const row = active;
        active = null;
        row.querySelector(':scope > dialog').close();
        row.open = false;
        if (focus) row.querySelector('summary').focus({preventScroll:true});
    }
    function move(direction) {
        const choices = available();
        if (choices.length < 2 || !active) return;
        const next = choices[(choices.indexOf(active) + direction + choices.length) % choices.length];
        show(next, false);
        next.querySelector('[data-step="' + direction + '"]').focus({preventScroll:true});
    }
    for (const row of rows) {
        const body = row.querySelector(':scope > .mm-record-body');
        if (!body) continue;
        const dialog = document.createElement('dialog');
        dialog.className = 'record-dialog';
        if (body.matches('.od-card,.buyer-receipt')) dialog.classList.add('od-dialog');
        const summary = row.querySelector('summary');
        const title = summary.querySelector('strong')?.textContent.trim() || 'Details';
        dialog.setAttribute('aria-label', title);
        dialog.innerHTML = '<div class="record-bar"><strong></strong><button type="button" aria-label="Previous record" data-step="-1">‹</button><span data-position></span><button type="button" aria-label="Next record" data-step="1">›</button><button type="button" aria-label="Close details" data-dismiss>×</button></div><div class="record-scroll"></div>';
        dialog.querySelector('strong').textContent = title;
        const photo = summary.querySelector('.ms-photo');
        if (photo && !body.matches('.od-card,.buyer-receipt')) dialog.querySelector('.record-bar').prepend(photo.cloneNode(true));
        row.append(dialog);
        dialog.querySelector('.record-scroll').append(body);
        summary.setAttribute('aria-haspopup', 'dialog');
        summary.addEventListener('click', event => {
            event.preventDefault();
            show(row);
        });
        dialog.querySelector('[data-dismiss]').addEventListener('click', () => dismiss());
        dialog.querySelectorAll('[data-step]').forEach(button => button.addEventListener('click', () => move(Number(button.dataset.step))));
        dialog.addEventListener('cancel', event => { event.preventDefault(); dismiss(); });
        dialog.addEventListener('click', event => {
            if (event.target !== dialog) return;
            const bounds = dialog.getBoundingClientRect();
            if (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom) dismiss();
        });
        const control = 'input, select, textarea, [contenteditable], .data-table, [role="slider"]';
        dialog.addEventListener('keydown', event => {
            if (event.altKey || event.ctrlKey || event.metaKey || event.target.closest(control)) return;
            if (event.key !== 'ArrowRight' && event.key !== 'ArrowLeft') return;
            event.preventDefault();
            move(event.key === 'ArrowRight' ? 1 : -1);
        });
        let start;
        dialog.addEventListener('touchstart', e => {
            start = e.touches.length === 1 && !e.target.closest(control) ? e.touches[0] : null;
        }, {passive:true});
        dialog.addEventListener('touchcancel', () => { start = null; });
        dialog.addEventListener('touchend', e => {
            if (!start || !e.changedTouches.length) return;
            const dx = e.changedTouches[0].clientX - start.clientX;
            const dy = e.changedTouches[0].clientY - start.clientY;
            start = null;
            if (Math.abs(dx) > 58 && Math.abs(dx) > 2 * Math.abs(dy)) move(dx < 0 ? 1 : -1);
        }, {passive:true});
    }
    const restore = () => {
        const selected = rows.find(row => row.open && !row.hidden);
        if (selected) show(selected);
        else dismiss(false);
    };
    addEventListener('popstate', restore);
    restore();
}
