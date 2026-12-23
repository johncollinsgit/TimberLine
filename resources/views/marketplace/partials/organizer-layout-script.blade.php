@push('scripts')
<script>
(() => {
    const byId = id => document.getElementById(id);
    const stage = byId('map-stage'), tools = byId('map-tools'), editor = byId('map-cell-editor');
    const message = byId('map-notice'), person = byId('map-person'), placement = byId('map-place');
    const copy = @js($preview), saved = @js($cells);
    const unassigned = @js($market->hasCancellationNotice) ? 'closed' : 'open';
    const normalize = label => label.trim().toLowerCase();
    const occupants = new Map(Object.entries(@js($places)).map(([key, row]) => [normalize(row.booth), {...row, key}]));
    const roster = [...document.querySelectorAll('.arrival')];
    const history = [];
    let cells = saved, selected = -1, busy = false;

    function notice(text, error = false) {
        message.setAttribute('role', error ? 'alert' : 'status');
        message.textContent = text;
    }
    function filter() {
        const term = normalize(byId('vendor-search').value);
        const status = byId('vendor-filter').value;
        roster.forEach(row => {
            const matches = status === 'unassigned' ? row.dataset.unassigned === '1' : !status || row.dataset.state === status;
            row.hidden = !matches || !normalize(row.dataset.search).includes(term);
        });
        byId('map-empty').hidden = roster.some(row => !row.hidden);
    }
    function clearFilters() {
        byId('vendor-search').value = '';
        byId('vendor-filter').value = '';
        filter();
    }
    if (roster.length) {
        byId('map-search').hidden = false;
        byId('vendor-search').addEventListener('input', filter);
        byId('vendor-filter').addEventListener('change', filter);
        person.addEventListener('click', clearFilters);
    }

    function select(index) {
        stage.children[selected]?.setAttribute('aria-pressed', 'false');
        selected = index;
        const cell = cells[index];
        const occupant = cell && occupants.get(normalize(cell.label));
        person.hidden = !occupant;
        if (occupant) {
            person.href = '#vendor-' + occupant.key;
            person.textContent = occupant.name + (occupant.arrived ? ' · Here' : occupant.confirmed ? ' · Confirmed' : ' · Reserved');
        }
        if (tools) {
            editor.hidden = !tools.open || !cell;
            placement.hidden = !cell || occupant || cell.kind !== 'booth' || history.length > 0 || !placement.elements.vendor.length;
            if (cell) {
                editor.elements.label.value = cell.label;
                editor.elements.label.disabled = !!occupant;
                byId('map-delete').disabled = !!occupant;
                editor.elements.x.value = cell.x + 1;
                editor.elements.y.value = cell.y + 1;
            }
        }
        if (cell) {
            stage.children[index]?.setAttribute('aria-pressed', 'true');
            notice(cell.label + ' · Column ' + (cell.x + 1) + ', row ' + (cell.y + 1)
                + (occupant && tools?.open ? ' · Clear assignment before renaming or deleting.' : ''));
        } else {
            notice(history.length ? 'Preview only. Save to update this date.' : 'Select any space for details.');
        }
    }
    function render(index = -1) {
        const grid = document.createDocumentFragment();
        cells.forEach((cell, i) => {
            const occupant = occupants.get(normalize(cell.label));
            const state = cell.kind === 'landmark' ? 'landmark' : !occupant ? unassigned
                : occupant.arrived ? 'arrived' : occupant.confirmed ? 'reserved' : 'held';
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'map-cell';
            button.dataset.state = state;
            button.dataset.index = i;
            button.style.setProperty('--x', cell.x);
            button.style.setProperty('--y', cell.y);
            button.setAttribute('aria-pressed', 'false');
            const label = document.createElement('span'), note = document.createElement('small');
            label.textContent = cell.label;
            note.textContent = occupant?.name ?? (state === 'landmark' ? 'Landmark' : state === 'closed' ? 'Closed' : 'Open');
            button.title = cell.label + ' · ' + note.textContent + ' · ' + state;
            button.setAttribute('aria-label', button.title);
            button.append(label, note);
            grid.append(button);
        });
        stage.replaceChildren(grid);
        stage.classList.toggle('editing', !!tools?.open);
        const extra = tools?.open ? 2 : 1;
        stage.style.width = 'calc(' + (Math.max(...cells.map(c => c.x)) + extra) + ' * var(--pitch))';
        stage.style.height = 'calc(' + (Math.max(...cells.map(c => c.y)) + extra) + ' * var(--pitch))';
        if (tools) {
            byId('map-save').hidden = !history.length;
            byId('map-undo').disabled = !history.length;
        }
        select(index);
    }
    function change(next, index = -1) {
        if (busy) return;
        if (next.length > 1000 || !next.some(c => c.kind === 'booth')) return notice('Keep at least one booth and up to 1,000 spaces.', true);
        const names = new Set(next.map(cell => normalize(cell.label)));
        if (names.has('') || names.size !== next.length) return notice('Each space needs a unique name.', true);
        const booths = new Set(next.filter(c => c.kind === 'booth').map(c => normalize(c.label)));
        for (const [label, occupant] of occupants) {
            if (!booths.has(label)) return notice('Keep ' + occupant.booth + ' or move ' + occupant.name + ' first.', true);
        }
        history.push(cells);
        if (history.length > 50) history.shift();
        cells = next;
        render(index);
        return true;
    }
    function move(index, x, y, label = cells[index].label) {
        if (x < 0 || x >= 60 || y < 0 || y >= 100) return notice('Use columns 1–60 and rows 1–100.', true);
        const current = cells[index];
        if (x === current.x && y === current.y && label === current.label) return select(index);
        const moved = cells.map((cell, i) => i === index ? {...cell, x, y, label}
            : cell.x === x && cell.y === y ? {...cell, x: current.x, y: current.y} : cell);
        if (change(moved, index)) stage.children[index].focus();
    }
    function add(kind) {
        const prefix = kind === 'booth' ? 'Booth ' : 'Landmark ';
        const names = new Set(cells.map(cell => normalize(cell.label)));
        let n = 1;
        while (names.has(normalize(prefix + n))) n++;
        const used = new Set(cells.map(cell => cell.x + ':' + cell.y));
        const width = Math.max(5, ...cells.map(cell => cell.x)) + 1;
        for (let y = 0; y < 100; y++) {
            for (let x = 0; x < width; x++) {
                if (used.has(x + ':' + y)) continue;
                if (change([...cells, {x, y, label: prefix + n, kind}], cells.length)) {
                    editor.elements.label.focus();
                    editor.elements.label.select();
                }
                return;
            }
        }
        notice('No free spaces. Move or delete a space first.', true);
    }

    stage.parentElement.hidden = false;
    render();
    stage.addEventListener('click', e => {
        const button = e.target.closest('.map-cell');
        if (button) select(Number(button.dataset.index));
    });
    if (!tools) return;
    tools.hidden = false;
    tools.addEventListener('toggle', () => render(selected));
    if (copy) {
        tools.open = true;
        if (change(copy)) notice('Review this copy. Save to use it for this date.');
    }
    placement.addEventListener('submit', e => {
        e.preventDefault();
        clearFilters();
        const target = byId('vendor-' + placement.elements.vendor.value);
        target.querySelector('details').open = true;
        const input = target.querySelector('[name=booth]');
        input.value = cells[selected].label;
        input.focus();
    });
    byId('make-grid').addEventListener('submit', e => {
        e.preventDefault();
        const form = e.target.elements;
        const columns = Number(form.columns.value), rows = Number(form.rows.value);
        const plan = Array.from({length: rows * columns}, (_, n) => {
            const x = n % columns, y = Math.floor(n / columns);
            return {kind: 'booth', label: form.style.value === 'numbers' ? String(n + 1) : String.fromCharCode(65 + y) + (x + 1), x, y};
        });
        if (change(plan)) byId('map-wizard').open = false;
    });
    byId('map-delete').addEventListener('click', () => change(cells.filter((_, i) => i !== selected)));
    byId('map-undo').addEventListener('click', () => {
        if (history.length && !busy) { cells = history.pop(); render(); }
    });
    byId('add-booth').addEventListener('click', () => add('booth'));
    byId('add-landmark').addEventListener('click', () => add('landmark'));
    editor.addEventListener('submit', e => {
        e.preventDefault();
        move(selected, Number(editor.elements.x.value) - 1, Number(editor.elements.y.value) - 1, editor.elements.label.value.trim());
    });
    stage.addEventListener('keydown', e => {
        const offset = {ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1]}[e.key];
        if (!tools.open || !offset || !e.target.matches('.map-cell')) return;
        e.preventDefault();
        const i = Number(e.target.dataset.index);
        move(i, cells[i].x + offset[0], cells[i].y + offset[1]);
    });
    let drag = null;
    stage.addEventListener('pointerdown', e => {
        const button = e.target.closest('.map-cell');
        if (!tools.open || !button || !e.isPrimary || e.button !== 0 || busy) return;
        button.setPointerCapture(e.pointerId);
        drag = {button, i: Number(button.dataset.index), id: e.pointerId, x: e.clientX, y: e.clientY};
    });
    stage.addEventListener('pointermove', e => {
        if (e.pointerId !== drag?.id) return;
        const dx = e.clientX - drag.x, dy = e.clientY - drag.y;
        if (Math.hypot(dx, dy) < 5) return;
        drag.button.classList.add('dragging');
        drag.button.style.transform = 'translate(' + dx + 'px,' + dy + 'px)';
    });
    function finish(e) {
        if (e.pointerId !== drag?.id) return;
        const {button, i, x, y} = drag;
        drag = null;
        const pitch = parseFloat(getComputedStyle(stage).getPropertyValue('--pitch'));
        button.style.transform = '';
        button.classList.remove('dragging');
        if (e.type === 'pointerup') move(i, cells[i].x + Math.round((e.clientX - x) / pitch), cells[i].y + Math.round((e.clientY - y) / pitch));
    }
    for (const type of ['pointerup','pointercancel','lostpointercapture']) stage.addEventListener(type, finish);

    const guard = e => {
        if (history.length) { e.preventDefault(); e.returnValue = true; }
    };
    window.addEventListener('beforeunload', guard);
    byId('map-discard').addEventListener('click', () => window.removeEventListener('beforeunload', guard));
    byId('save-layout').addEventListener('click', async e => {
        if (busy) return;
        busy = true;
        const button = e.currentTarget;
        button.disabled = true;
        notice('Saving layout…');
        try {
            const result = await fetch(@js($base), {
                method: 'POST',
                headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @js(csrf_token())},
                body: JSON.stringify({cells, revision: @js($call->revision)})
            });
            const data = await result.json();
            if (!result.ok || !data.saved) {
                notice([409,422].includes(result.status) ? data.message : 'Could not save. Check your connection and sign-in.', true);
                return;
            }
            history.length = 0;
            location.replace(@js($base));
        } catch {
            notice('Could not confirm the save. Check your connection before trying again.', true);
        } finally {
            busy = false;
            button.disabled = false;
        }
    });
})();
</script>
@endpush
