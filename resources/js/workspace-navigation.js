// Both alternate layouts open the same menu as Studio. The authorized links stay server-rendered.
let opener = null;
function closeRail(returnFocus = false) {
    document.body.removeAttribute('data-rail-open');
    opener?.setAttribute('aria-expanded', 'false');
    if (returnFocus) opener?.focus();
    opener = null;
}
function openRail(button) {
    const rail = document.getElementById('app-sidebar');
    if (!rail) return;
    if (opener === button && document.body.hasAttribute('data-rail-open')) {
        closeRail(true);
        return;
    }
    closeRail();
    opener = button;
    opener.setAttribute('aria-expanded', 'true');
    if (document.documentElement.dataset.ebDesign === 'field-guide') {
        document.body.setAttribute('data-rail-open', '');
    }
    if (rail.hasAttribute('data-flux-sidebar-collapsed-desktop')) {
        document.dispatchEvent(new CustomEvent('flux-sidebar-toggle'));
    }
    const key = button.dataset.railGroup;
    const group = key && [...rail.querySelectorAll('details[data-sidebar-group-key]')]
        .find(item => item.dataset.sidebarGroupKey === key);
    if (group) group.open = true;
    requestAnimationFrame(() => {
        const target = group ? group.querySelector('summary') : rail.querySelector('.mf-sidebar-brand-lockup');
        target?.focus({ preventScroll: true });
        target?.scrollIntoView({ block: 'nearest' });
    });
}
document.addEventListener('click', event => {
    const button = event.target.closest('[data-rail-group]');
    if (button) openRail(button);
    else if (opener && !event.target.closest('#app-sidebar')) closeRail();
});
document.addEventListener('keydown', event => {
    if (opener && event.key === 'Escape') closeRail(true);
});
document.addEventListener('focusin', event => {
    if (opener && !event.target.closest('#app-sidebar, .eb-quick-nav, [popover], [role="menu"]')) closeRail();
});
document.addEventListener('livewire:navigating', () => closeRail());
window.matchMedia('(min-width: 1024px)').addEventListener('change', () => closeRail());
