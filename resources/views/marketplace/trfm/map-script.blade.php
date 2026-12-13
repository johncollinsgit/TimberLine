<script>
(() => {
    const root = document.querySelector('[data-trmap]');
    const ui = Object.fromEntries([...root.querySelectorAll('[data-tm]')].map(el => [el.dataset.tm, el]));
    const initial = {name: 'Pavilion & Perimeter', park: true, booths: @js($booths)};
    const landmarks = @js($landmarks);
    const roster = @js($vendors);
    const storageKey = 'trfm-map-v1-' + @js($sampleKey ?? 'test');
    const copy = data => JSON.parse(JSON.stringify(data));
    const collator = new Intl.Collator('en', {numeric: true, sensitivity: 'base'});
    const compare = (a, b) => collator.compare(a, b);
    const clean = id => id.trim().toUpperCase().replace(/\s+/g, ' ');
    const byName = list => new Map(list.map(v => [v.name, v]));
    const sorted = booths => booths.slice().sort((a, b) => compare(a.id, b.id));
    const text = (tag, label) => {
        const el = document.createElement(tag);
        el.textContent = label;
        return el;
    };
    const past = [], future = [];
    let vendors = byName(roster);
    let draft = restore();
    let selected = preferred(draft);
    let zoom = 1;
    let placing = false;
    let drag = null;

    function preferred(map) {
        return map.booths.find(b => b.vendor === 'Modern Forestry')?.id ?? map.booths[0]?.id ?? null;
    }
    function current() { return draft.booths.find(b => b.id === selected); }
    function boothFor(name) { return name && draft.booths.find(b => b.vendor === name); }
    function summary(map) {
        const n = map.booths.length;
        const filled = map.booths.filter(b => b.vendor).length;
        return n + (n === 1 ? ' booth' : ' booths') + ' · ' + filled + ' assigned · ' + (n - filled) + ' open';
    }
    function restore() {
        try {
            const map = JSON.parse(sessionStorage.getItem(storageKey));
            const ids = new Set(map?.park ? landmarks.map(p => p.id) : []);
            const used = new Set();
            if (typeof map?.name === 'string' && map.name.length <= 48 && typeof map.park === 'boolean'
                && Array.isArray(map.booths) && map.booths.length <= 160 && map.booths.every(b => {
                    if (!b || typeof b.id !== 'string' || !b.id || b.id.length > 8 || ids.has(clean(b.id))
                        || typeof b.zone !== 'string' || b.zone.length > 32 || typeof b.tent !== 'boolean'
                        || (b.vendor !== '' && (!vendors.has(b.vendor) || used.has(b.vendor)))
                        || ![b.x, b.y].every(n => Number.isFinite(n) && n > 0 && n < 100)) return false;
                    ids.add(clean(b.id));
                    used.add(b.vendor);
                    return true;
                })) return map;
        } catch {}
        return copy(initial);
    }
    function refresh(message = '') {
        ui.title.textContent = draft.name;
        ui.summary.textContent = summary(draft);
        ui.stage.classList.toggle('tm-plain', !draft.park);
        ui.legend.hidden = !draft.park;
        ui.undo.disabled = !past.length;
        ui.redo.disabled = !future.length;
        ui.add.disabled = draft.booths.length >= 160;
        ui.pins.replaceChildren(...sorted(draft.booths).map(pin));
        describe();
        ui.status.textContent = message || 'Edits stay in this tab. Drag a booth or select it and use the arrow keys.';
        document.dispatchEvent(new CustomEvent('trfm:map', {detail: {
            booths: copy(draft.booths), selectedId: selected, name: draft.name,
        }}));
    }
    function save(message) {
        try { sessionStorage.setItem(storageKey, JSON.stringify(draft)); }
        catch { message = 'Storage unavailable. Reloading clears these changes.'; }
        refresh(message);
    }
    function change(next, id, message) {
        past.push({map: draft, id: selected});
        if (past.length > 30) past.shift();
        future.length = 0;
        draft = next;
        selected = id;
        placing = false;
        save(message);
    }
    function travel(from, to, label) {
        if (!from.length) return;
        to.push({map: draft, id: selected});
        ({map: draft, id: selected} = from.pop());
        placing = false;
        save(label);
        focusMap();
    }
    ui.undo.onclick = () => travel(past, future, 'Change undone.');
    ui.redo.onclick = () => travel(future, past, 'Change restored.');

    function position(el, pos) {
        el.style.left = pos.x + '%';
        el.style.top = pos.y + '%';
    }
    function pin(booth) {
        const el = text('button', booth.id);
        el.type = 'button';
        el.dataset.booth = booth.id;
        el.title = 'Booth ' + booth.id + ' · ' + (booth.vendor || 'Open') + ' · ' + booth.zone;
        el.setAttribute('aria-label', el.title);
        el.setAttribute('aria-pressed', 'false');
        el.classList.toggle('tm-open', !booth.vendor);
        el.classList.toggle('tm-narrow', booth.zone === 'Pavilion');
        el.classList.toggle('tm-long', booth.id.length >= 3);
        if (booth.id.length > 3) el.style.fontSize = (draft.park ? 6 : 11) / booth.id.length + 'cqw';
        position(el, booth);
        return el;
    }
    function describe() {
        const b = current();
        for (const el of ui.pins.children) el.setAttribute('aria-pressed', String(el.dataset.booth === selected));
        ui.number.textContent = b ? 'Booth ' + b.id : 'Empty map';
        ui.zone.textContent = b?.zone || '';
        ui.current.textContent = b ? b.vendor || 'Open booth' : 'Add your first booth';
        ui.note.textContent = placing ? 'Tap a new spot. Choose another booth to swap places.'
            : !b ? 'Use + Booth to place a numbered space.'
            : [vendors.get(b.vendor)?.category, b.tent && 'White tent and table required'].filter(Boolean).join(' · ')
                || 'Edit the booth to assign a vendor.';
        ui.tools.hidden = !b;
        ui.move.textContent = placing ? 'Cancel move' : 'Move';
        ui.move.setAttribute('aria-pressed', String(placing));
        ui.stage.classList.toggle('tm-moving', placing);
        directory();
    }
    function directory() {
        const term = ui.search.value.toLowerCase().trim();
        const available = [...vendors.keys()].filter(v => !boothFor(v)).sort(compare);
        ui.filter.options[2].textContent = 'Unassigned vendors (' + available.length + ')';
        const unplaced = ui.filter.value === 'unplaced';
        const rows = unplaced ? available.map(vendor => ({id: '+', vendor, zone: vendors.get(vendor).category}))
            : sorted(draft.booths).filter(b => ui.filter.value !== 'open' || !b.vendor);
        const buttons = rows.filter(b => [b.id, b.vendor, b.zone].join(' ').toLowerCase().includes(term)).map(b => {
            const el = document.createElement('button');
            el.type = 'button';
            const name = text('strong', b.vendor || 'Open booth');
            name.append(text('span', b.zone));
            el.append(text('b', b.id), name);
            if (unplaced) el.onclick = () => placeVendor(b.vendor);
            else {
                el.setAttribute('aria-pressed', String(b.id === selected));
                el.onclick = () => select(b.id);
            }
            return el;
        });
        ui.list.replaceChildren(...(buttons.length ? buttons : [text('p', 'No matches in this list.')]));
    }
    ui.search.oninput = ui.filter.onchange = directory;
    function focusMap(reveal = false) {
        const b = current();
        const view = ui.viewport;
        if (b) {
            view.scrollLeft = ui.stage.offsetWidth * b.x / 100 - view.clientWidth / 2;
            view.scrollTop = ui.stage.offsetHeight * b.y / 100 - view.clientHeight / 2;
        }
        if (reveal) view.scrollIntoView({block: 'nearest'});
    }
    function select(id, reveal = true) {
        const b = draft.booths.find(booth => booth.id === String(id));
        if (!b) return false;
        placing = false;
        selected = b.id;
        describe();
        if (reveal) focusMap(true);
        return true;
    }
    function selectVendor(name) {
        const b = boothFor(name);
        ui.search.value = '';
        ui.filter.value = 'all';
        if (b) return select(b.id);
        if (!vendors.has(name)) return false;
        ui.search.value = name;
        ui.filter.value = 'unplaced';
        directory();
        ui.list.scrollIntoView({block: 'nearest'});
        return true;
    }
    function scale(next) {
        zoom = Math.max(1, Math.min(next, 4));
        ui.stage.style.width = zoom * 100 + '%';
        ui.minus.disabled = zoom === 1;
        ui.plus.disabled = zoom === 4;
        ui.fit.textContent = zoom === 1 ? 'Fit' : zoom + '×';
        focusMap();
    }
    ui.minus.onclick = () => scale(zoom - .5);
    ui.plus.onclick = () => scale(zoom + .5);
    ui.fit.onclick = () => scale(1);
    ui.move.onclick = () => {
        placing = !placing;
        describe();
        if (placing) focusMap(true);
    };

    // The pavilion rows run along the diagonal of the park.
    const clamp = n => Math.round(Math.min(96, Math.max(4, n)) * 100) / 100;
    function overlaps(a, b) {
        const dx = (a.x - b.x) * 8.5, dy = (a.y - b.y) * 9.03;
        if (!draft.park) return Math.abs(dx) < 60 && Math.abs(dy) < 46;
        const narrow = item => item.zone === 'Pavilion';
        const width = item => narrow(item) ? 21.5 : 16;
        const height = item => narrow(item) ? 9.5 : 15;
        return Math.abs(.894 * dx - .447 * dy) < width(a) + width(b)
            && Math.abs(.447 * dx + .894 * dy) < height(a) + height(b);
    }
    function collision(point) {
        return draft.booths.find(b => b.id !== point.id && overlaps(b, point))
            || (draft.park && landmarks.find(p => overlaps(p, point)));
    }
    function freeSpot(zone) {
        const cells = [];
        for (let y = 8; y <= 94; y += 6) {
            for (let x = 6; x <= 94; x += 8) cells.push({x, y, zone});
        }
        const origin = current() || {x: 50, y: 50};
        const distance = p => Math.hypot(p.x - origin.x, p.y - origin.y);
        return cells.sort((a, b) => distance(a) - distance(b)).find(pos => !collision(pos));
    }
    function moveTo(id, point, swap = true) {
        const next = copy(draft);
        const b = next.booths.find(item => item.id === id);
        const dest = {...b, x: clamp(point.x), y: clamp(point.y)};
        const hit = collision(dest);
        if (hit) {
            const other = next.booths.find(item => item.id === hit.id);
            if (!swap || !other) {
                refresh('That spot is occupied. Choose a clear space.');
                return;
            }
            for (const key of ['x', 'y', 'zone', 'tent']) [b[key], other[key]] = [other[key], b[key]];
        } else {
            Object.assign(b, dest);
        }
        change(next, id, hit ? 'Booths ' + id + ' and ' + hit.id + ' swapped places.' : 'Moved booth ' + id + '.');
    }
    function point(e) {
        const rect = ui.stage.getBoundingClientRect();
        return {x: (e.clientX - rect.left) / rect.width * 100, y: (e.clientY - rect.top) / rect.height * 100};
    }
    ui.stage.onpointerdown = e => {
        const el = e.target.closest('[data-booth]');
        if (!el || !e.isPrimary || e.button !== 0 || placing) return;
        select(el.dataset.booth, false);
        el.setPointerCapture(e.pointerId);
        drag = {el, pointerId: e.pointerId, from: point(e), x: e.clientX, y: e.clientY};
    };
    ui.stage.onpointermove = e => {
        if (drag?.pointerId !== e.pointerId || (!drag.dest && Math.hypot(e.clientX - drag.x, e.clientY - drag.y) < 5)) return;
        const p = point(e), b = current();
        drag.dest = {...b, x: clamp(b.x + p.x - drag.from.x), y: clamp(b.y + p.y - drag.from.y)};
        drag.el.classList.add('tm-dragging');
        position(drag.el, drag.dest);
        const hit = collision(drag.dest);
        for (const el of ui.pins.children) el.classList.toggle('tm-drop', el.dataset.booth === hit?.id);
    };
    ui.stage.onpointerup = e => {
        if (drag?.pointerId !== e.pointerId) return;
        const last = drag;
        drag = null;
        if (last.dest) moveTo(selected, last.dest);
    };
    ui.stage.onpointercancel = ui.stage.onlostpointercapture = e => {
        if (drag?.pointerId === e.pointerId) {
            drag = null;
            refresh();
        }
    };
    ui.stage.onclick = e => {
        const id = e.target.closest('[data-booth]')?.dataset.booth;
        if (placing) {
            const target = draft.booths.find(b => b.id === id);
            if (id !== selected) moveTo(selected, target || point(e));
            else select(id, false);
        } else if (id) select(id, false);
    };
    ui.stage.onkeydown = e => {
        if (e.key === 'Escape') {
            placing = false;
            drag = null;
            refresh();
            return;
        }
        const id = e.target.dataset.booth;
        const dir = {ArrowRight: [1, 0], ArrowLeft: [-1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1]}[e.key];
        if (!id || !dir || drag) return;
        e.preventDefault();
        select(id, false);
        const b = current();
        const step = e.shiftKey ? 5 : 1;
        moveTo(id, {x: b.x + dir[0] * step, y: b.y + dir[1] * step}, false);
        ui.pins.querySelector('[aria-pressed=true]')?.focus();
    };

    function confirmChange(title, detail, action, apply) {
        ui.question.textContent = title;
        ui.detail.textContent = detail;
        ui.accept.textContent = action;
        ui.accept.onclick = () => {
            ui.confirm.close();
            apply();
        };
        ui.confirm.showModal();
    }
    ui.cancelConfirm.onclick = () => ui.confirm.close();
    ui.delete.onclick = () => {
        const b = current();
        confirmChange('Delete booth ' + b.id + '?',
            (b.vendor ? b.vendor + ' will return to unassigned vendors. ' : '') + 'Use Undo to restore this booth.',
            'Delete booth', () => {
                const next = {...draft, booths: draft.booths.filter(other => other.id !== b.id)};
                change(next, preferred(next), 'Deleted booth ' + b.id + '.');
            });
    };
    function seed() {
        const next = copy(initial);
        for (const b of next.booths) if (!vendors.has(b.vendor)) b.vendor = '';
        return next;
    }
    function reset() {
        const next = seed();
        ui.search.value = '';
        ui.filter.value = 'all';
        change(next, preferred(next), 'Original Merry Market layout restored.');
        scale(1);
    }
    ui.reset.onclick = () => confirmChange('Reset map?', 'Restore the Merry Market booth numbers, positions and available vendor assignments.', 'Reset map', reset);

    let editing = null;
    function edit(b, vendor = '') {
        editing = b;
        placing = false;
        describe();
        ui.editTitle.textContent = b ? 'Edit booth ' + b.id : 'Add a booth';
        ui.save.textContent = b ? 'Save changes' : 'Add booth';
        let n = 1;
        while (draft.booths.some(other => other.id === String(n))) n++;
        ui.id.value = b?.id ?? String(n);
        ui.section.value = b?.zone ?? current()?.zone ?? 'Market';
        ui.tent.checked = b?.tent ?? current()?.tent ?? false;
        ui.zones.replaceChildren(...[...new Set(draft.booths.map(other => other.zone))].map(zone => new Option(zone, zone)));
        const options = [...vendors.keys()].sort(compare).map(name => {
            const at = boothFor(name);
            return new Option(at ? name + ' · #' + at.id : name, name);
        });
        ui.vendor.replaceChildren(new Option('Open booth', ''), ...options);
        ui.vendor.value = vendor || b?.vendor || '';
        ui.id.setCustomValidity('');
        ui.section.setCustomValidity('');
        assignmentHint();
        ui.editor.showModal();
        ui.id.select();
    }
    function assignmentHint() {
        const vendor = ui.vendor.value;
        const from = boothFor(vendor);
        const previous = editing?.vendor;
        ui.change.textContent = vendor === previous ? ''
            : from && previous ? 'Swap vendors. ' + previous + ' will move to booth ' + from.id + '.'
            : from ? vendor + ' will leave booth ' + from.id + ' open.'
            : previous ? previous + ' will return to unassigned vendors.' : '';
    }
    ui.vendor.onchange = assignmentHint;
    ui.id.oninput = () => ui.id.setCustomValidity('');
    ui.section.oninput = () => ui.section.setCustomValidity('');
    ui.add.onclick = () => edit(null);
    ui.edit.onclick = () => edit(current());
    ui.cancelEdit.onclick = () => ui.editor.close();
    function placeVendor(name) {
        const open = !current()?.vendor && current() || draft.booths.find(b => !b.vendor);
        if (!open && ui.add.disabled) {
            ui.status.textContent = 'Open a booth by editing its assigned vendor.';
            return;
        }
        edit(open || null, name);
    }
    ui.form.onsubmit = e => {
        e.preventDefault();
        const id = clean(ui.id.value);
        const zone = ui.section.value.trim();
        const vendor = ui.vendor.value;
        const collision = draft.booths.some(b => b !== editing && clean(b.id) === id)
            || draft.park && landmarks.some(p => clean(p.id) === id);
        ui.id.setCustomValidity(!id || id.length > 8 ? 'Enter up to eight characters.' : collision ? 'This number is already in use.' : '');
        ui.section.setCustomValidity(zone ? '' : 'Name this section.');
        if (!ui.form.reportValidity()) return;
        const spot = editing || freeSpot(zone);
        if (!spot) {
            ui.change.textContent = 'No clear space. Move or remove another booth to make room.';
            return;
        }
        const next = copy(draft);
        const from = vendor && next.booths.find(b => b.vendor === vendor);
        if (from) from.vendor = editing?.vendor || '';
        const updated = {...spot, id, zone, vendor, tent: ui.tent.checked};
        if (editing) next.booths[draft.booths.indexOf(editing)] = updated;
        else next.booths.push(updated);
        ui.editor.close();
        change(next, id, 'Saved booth ' + id + '. Drag it or use Move to place it.');
        focusMap(true);
    };

    let page, base, preview;
    function create() {
        ui.build.reset();
        base = null;
        showStep(1);
        ui.builder.showModal();
    }
    function showStep(step) {
        page = step;
        ui.progress.textContent = 'Map wizard · ' + step + ' of 3';
        ui.step.textContent = ['Choose a starting point', 'Set up your map', 'Review the layout'][step - 1];
        for (const i of [1, 2, 3]) ui['page' + i].hidden = step !== i;
        ui.back.hidden = step === 1;
        ui.name.disabled = step !== 2;
        ui.next.textContent = step === 3 ? 'Create map' : 'Next';
        if (step === 2) {
            const choice = ui.build.elements['tm-base'].value;
            if (choice !== base) {
                base = choice;
                ui.name.value = {park: initial.name, copy: draft.name + ' copy', blank: 'New market', grid: 'Market rows'}[base].slice(0, 48);
                ui.name.setCustomValidity('');
            }
            ui.withVendors.hidden = !['park','copy'].includes(base);
            ui.gridFields.hidden = base !== 'grid';
            ui.tip.textContent = !ui.withVendors.hidden ? 'You can change individual assignments after you create the map.'
                : base === 'grid' ? 'Use up to 12 rows with 12 booths each.' : 'Use + Booth to add spaces to the empty grid.';
        }
        for (const input of ui.gridFields.querySelectorAll('input')) input.disabled = step !== 2 || base !== 'grid';
        if (step === 3) {
            preview = buildMap();
            ui.reviewName.textContent = preview.name;
            ui.counts.textContent = summary(preview);
            ui.preview.replaceChildren(staticMap(preview, true));
        }
        ui.builder.scrollTop = 0;
    }
    function buildMap() {
        const next = base === 'park' ? seed() : base === 'copy' ? copy(draft) : {park: false, booths: []};
        next.name = ui.name.value.trim();
        if (base === 'grid') {
            const rows = ui.rows.valueAsNumber, cols = ui.cols.valueAsNumber;
            const first = ui.start.valueAsNumber, prefix = clean(ui.prefix.value);
            next.booths = Array.from({length: rows * cols}, (_, i) => ({
                id: prefix + (first + i),
                zone: 'Row ' + (Math.floor(i / cols) + 1),
                x: (i % cols + .5) * 100 / cols,
                y: (Math.floor(i / cols) + .5) * 100 / rows,
                vendor: '', tent: false,
            }));
        } else if (!ui.carry.checked) {
            for (const b of next.booths) b.vendor = '';
        }
        return next;
    }
    function staticMap(map, thumbnail) {
        const board = ui.stage.cloneNode(true);
        board.removeAttribute('data-tm');
        board.removeAttribute('style');
        board.inert = true;
        board.classList.remove('tm-moving');
        board.classList.toggle('tm-plain', !map.park);
        const layer = board.querySelector('.tm-pins');
        layer.removeAttribute('data-tm');
        layer.replaceChildren(...map.booths.map(pin));
        const suffix = thumbnail ? '-preview' : '-print';
        for (const el of board.querySelectorAll('[id]')) {
            const id = el.id;
            el.id += suffix;
            for (const use of board.querySelectorAll('[href="#' + id + '"]')) use.setAttribute('href', '#' + el.id);
            for (const shape of board.querySelectorAll('[fill="url(#' + id + ')"]')) shape.setAttribute('fill', 'url(#' + el.id + ')');
        }
        return board;
    }
    ui.wizard.onclick = create;
    ui.close.onclick = () => ui.builder.close();
    ui.builder.onclose = () => ui.preview.replaceChildren();
    ui.back.onclick = () => showStep(page - 1);
    ui.name.oninput = () => ui.name.setCustomValidity('');
    ui.build.onsubmit = e => {
        e.preventDefault();
        if (page === 2 && !ui.name.value.trim()) {
            ui.name.setCustomValidity('Give this map a name.');
            ui.name.reportValidity();
            return;
        }
        if (page < 3) return showStep(page + 1);
        ui.builder.close();
        ui.search.value = '';
        ui.filter.value = 'all';
        change(preview, preferred(preview), 'Map created in this tab. Use Undo to bring back the previous layout.');
        scale(1);
        focusMap(true);
    };
    ui.print.onclick = () => {
        const sheet = document.createElement('section');
        sheet.className = 'trfm-map tm-sheet';
        sheet.append(text('h2', draft.name), text('p', 'Travelers Rest Farmers Market · Merry Market · December 12, 2026'), staticMap(draft, false));
        sheet.append(root.querySelector('.tm-key').cloneNode(true));
        sheet.querySelector('.tm-key span:last-child').remove();
        if (draft.park) sheet.append(ui.legend.cloneNode(true));
        const section = document.createElement('section');
        section.append(text('h2', draft.name), text('p', 'Booth directory · * White tent and table required'));
        const grid = document.createElement('div');
        grid.className = 'tm-print-grid';
        for (const b of sorted(draft.booths)) {
            const row = document.createElement('div');
            row.append(text('b', b.id), ' ' + (b.vendor || 'Open') + ' · ' + b.zone + (b.tent ? ' *' : ''));
            grid.append(row);
        }
        section.append(grid);
        sheet.append(section);
        document.body.classList.add('tm-print');
        document.body.append(sheet);
        window.addEventListener('afterprint', () => {
            sheet.remove();
            document.body.classList.remove('tm-print');
        }, {once: true});
        window.print();
    };

    window.trfmMap = {
        getBooths: () => copy(draft.booths),
        select, selectVendor, create,
        reset() {
            reset();
            past.length = 0;
            ui.undo.disabled = true;
        },
        assign(id, name) {
            const next = copy(draft);
            const b = next.booths.find(booth => booth.id === String(id));
            if (!b || (name !== '' && (!vendors.has(name) || b.vendor || boothFor(name)))) return false;
            b.vendor = name;
            change(next, b.id, 'Updated booth ' + b.id + '.');
            return true;
        },
        setVendors(list) {
            vendors = byName(list);
            for (const map of [draft, ...past.map(item => item.map), ...future.map(item => item.map)]) {
                for (const booth of map.booths) if (!vendors.has(booth.vendor)) booth.vendor = '';
            }
            save('Edits stay in this tab. Drag a booth or select it and use the arrow keys.');
        },
    };
    refresh();
    scale(1);
})();
</script>
