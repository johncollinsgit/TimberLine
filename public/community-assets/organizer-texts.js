const form = document.getElementById('organizer-opt-in');
if (form) {
    const action = document.getElementById('opt-in-action');
    const sync = () => {
        action.disabled = !form.elements.consent.checked || form.elements.mobile.value.trim() === '';
    };
    form.addEventListener('input', sync);
    window.addEventListener('pageshow', sync);
    sync();
}
