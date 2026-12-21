<script>
(() => {
    const area = document.currentScript.previousElementSibling;
    const panels = [...area.querySelectorAll(':scope > details[data-panel]')];
    const nav = document.createElement('div');
    nav.className = 'event-tabs';
    nav.setAttribute('role','group');
    nav.setAttribute('aria-label','Market tools');
    const choose = panel => {
        panels.forEach((other,i) => {
            other.hidden = panel !== other;
            other.open = panel === other;
            nav.children[i].setAttribute('aria-pressed', String(other.open));
        });
    };
    for (const panel of panels) {
        const button = document.createElement('button');
        button.type = 'button';
        button.textContent = panel.dataset.panel;
        panel.id ||= 'event-' + panel.dataset.panel.toLowerCase();
        button.setAttribute('aria-controls', panel.id);
        button.onclick = () => choose(panel);
        const title = panel.querySelector('summary');
        title.tabIndex = -1;
        title.onclick = e => e.preventDefault();
        nav.append(button);
    }
    area.prepend(nav);
    area.classList.add('ready');
    const fromHash = () => panels.find(p => '#'+p.id === location.hash);
    choose(fromHash() || panels.find(p => p.open) || panels.find(p => p.dataset.panel === 'Roster') || panels[0]);
    window.addEventListener('hashchange', () => {
        const current = fromHash();
        if (current) {
            choose(current);
            area.scrollIntoView({block:'nearest'});
        }
    });
})();
</script>
