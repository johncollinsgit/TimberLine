import '../css/marketplace-pickup-drafts.css';

// Both the standalone order page and dynamically opened dialogs can draft a reply.
// Only the maker's Send action submits. A manually edited draft is never replaced.
function pickupDraft(event) {
    const field = event.target;
    if (!field.matches?.('select[data-pickup-draft],textarea[name="body"]')) return;
    const picker = field.form?.querySelector('select[data-pickup-draft]');
    const message = field.form?.querySelector('textarea[name="body"]');
    if (!picker || !message) return;
    if (field === message) {
        picker.disabled = !!message.value && message.value !== picker.dataset.prefill;
        if (!message.value) picker.selectedIndex = 0;
        return;
    }
    if (event.type !== 'change') return;
    if (message.readOnly || (message.value && message.value !== picker.dataset.prefill)) {
        picker.selectedIndex = 0;
        message.focus();
        return;
    }
    message.value = picker.dataset.prefill = picker.value;
    message.rows = 3;
    message.focus();
    message.setSelectionRange(message.value.length, message.value.length);
}
if (document.querySelector('.mm-order-chat, [data-order-chat]')) {
    document.addEventListener('change', pickupDraft);
    document.addEventListener('input', pickupDraft);
}
