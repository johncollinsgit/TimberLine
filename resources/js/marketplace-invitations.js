import '../css/marketplace-invitations.css';

const sheet = document.querySelector('[data-invite-dialog]');
if (sheet && typeof sheet.showModal === 'function') {
    sheet.querySelector('input[type=radio]').checked = true;
    const selected = () => sheet.querySelector('input:checked').dataset;
    const status = sheet.querySelector('[role=status]');
    const manual = sheet.querySelector('[data-manual]');
    const native = sheet.querySelector('[data-native]');
    const image = sheet.querySelector('[data-card-image]');
    let returnFocus;
    function preview() {
        const {url, title, note, src, headline} = selected();
        const encoded = encodeURIComponent(url);
        image.src = src;
        image.alt = headline;
        manual.hidden = true;
        manual.value = url;
        status.textContent = '';
        const methods = {
            text: 'sms:?body=' + encoded,
            facebook: 'https://www.facebook.com/sharer/sharer.php?u=' + encoded,
            whatsapp: 'https://wa.me/?text=' + encoded,
            email: 'mailto:?subject=' + encodeURIComponent(title) + '&body=' + encodeURIComponent(note + '\n\n' + url),
        };
        for (const link of sheet.querySelectorAll('[data-method]')) link.href = methods[link.dataset.method];
    }

    for (const entry of document.querySelectorAll('[data-invite-friends]')) {
        entry.hidden = false;
        entry.addEventListener('click', () => {
            const menu = entry.closest('details');
            returnFocus = menu?.querySelector('summary') || entry;
            if (menu) menu.open = false;
            preview();
            sheet.showModal();
            sheet.querySelector('input:checked').focus({preventScroll: true});
        });
    }
    sheet.addEventListener('change', preview);
    sheet.querySelector('[data-close]').addEventListener('click', () => sheet.close());
    sheet.addEventListener('click', e => { if (e.target === sheet) sheet.close(); });
    sheet.addEventListener('close', () => returnFocus?.focus({preventScroll: true}));
    sheet.querySelector('[data-copy]').addEventListener('click', async () => {
        const {url} = selected();
        try {
            await navigator.clipboard.writeText(url);
            if (url === selected().url) status.textContent = 'Link copied';
        } catch {
            manual.hidden = false;
            manual.select();
            status.textContent = 'Select and copy this link.';
        }
    });
    if (navigator.share) {
        native.hidden = false;
        native.addEventListener('click', async () => {
            const {title, url} = selected();
            try {
                await navigator.share({title, url});
            } catch (error) {
                if (error.name !== 'AbortError') status.textContent = 'Choose a sharing option or copy the link.';
            }
        });
    }
}
