(() => {
    const shop = document.querySelector('[data-showroom]');
    const viewer = shop?.querySelector('.sr-viewer');
    if (!viewer?.showModal) return;

    const art = shop.dataset.showroom;
    const catalog = shop.querySelector('.sr-catalog');
    const pieces = [...catalog.children];
    const find = selector => viewer.querySelector(selector);
    const selection = find('.sr-selection');
    const stage = find('.sr-room');
    const room = find('.sr-room-image');
    const roomMenu = find('select');
    const photo = find('input[type="file"]');
    const removePhoto = find('[data-remove]');
    const furniture = find('.sr-furniture');
    const still = find('.sr-fallback');
    const motion = find('.sr-motion');
    const message = find('.sr-message');
    const height = find('#sr-lift');
    const lift = find('[data-lift]');
    const angle = find('[data-angle]');
    const reduceMotion = matchMedia('(prefers-reduced-motion: reduce)');
    const clamp = (v, low, high) => Math.max(low, Math.min(high, v));

    let piece, model, finish, sheet, openBoard, animation, drag;
    let frame = 8, side = false, loadId = 0;
    let x = 50, y = 86, scale = 1;
    let photoUrl = null;
    const isLift = () => ['cocktail', 'wine', 'arcade', 'darts'].includes(model);

    function notice(text = '') {
        message.textContent = text;
        message.hidden = !text;
    }

    // Keep each server-rendered price and form paired with its approved finish.
    function selectFinish() {
        finish = piece.querySelector('input:checked')?.value || 'standard';
        const choice = piece.querySelector('[data-choice]');
        if (choice) choice.textContent = piece.querySelector('input:checked ~ .sr-finish-name').textContent;
        let available = false;
        for (const form of piece.querySelectorAll('form[data-finish]')) {
            const selected = form.dataset.finish === finish;
            form.hidden = !selected;
            form.querySelector('button').disabled = !selected;
            if (selected) available = true;
        }
        const status = piece.querySelector('.sr-offers p');
        if (status) status.hidden = available;
    }

    function describe() {
        const name = piece.querySelector('h2').textContent;
        const wood = piece.querySelector('[data-choice]')?.textContent;
        const details = [name];
        if (!motion.hidden) {
            if (wood) details.push(wood);
            if (isLift()) details.push(height.getAttribute('aria-valuetext'));
            if (side) details.push('angled view');
        }
        furniture.setAttribute('aria-label', details.join(', ') + ', movable room preview');
    }

    // The original lift sequences are sampled at nine heights in a 3 × 3 sheet.
    function setFrame(value) {
        frame = value;
        const raised = frame === 8;
        const text = raised ? 'Raised' : frame === 0 ? 'Closed' : Math.round(frame * 100 / 8) + '%';
        const board = raised && openBoard;
        height.value = frame;
        height.setAttribute('aria-valuetext', text);
        find('output').value = text;
        lift.toggleAttribute('data-raise', !raised);
        lift.querySelector('span').textContent = raised ? 'Lower' : 'Raise';
        motion.style.backgroundImage = 'url("' + (board || sheet) + '")';
        motion.style.backgroundSize = board ? 'contain' : '300% 300%';
        motion.style.backgroundPosition = board ? 'center bottom' :
            (frame % 3) * 50 + '% ' + Math.floor(frame / 3) * 50 + '%';
        describe();
    }

    function travel(target) {
        cancelAnimationFrame(animation);
        if (reduceMotion.matches || frame === target) return setFrame(target);
        const from = frame;
        const start = performance.now();
        function step(now) {
            const distance = Math.min(Math.abs(target - from), Math.floor((now - start) / 105));
            const next = from + Math.sign(target - from) * distance;
            if (frame !== next) setFrame(next);
            if (frame !== target) animation = requestAnimationFrame(step);
        }
        animation = requestAnimationFrame(step);
    }

    height.addEventListener('input', () => {
        cancelAnimationFrame(animation);
        setFrame(Number(height.value));
    });
    lift.addEventListener('click', () => travel(frame === 8 ? 0 : 8));

    function preload(url) {
        const image = new Image();
        image.src = url;
        return image.decode();
    }

    async function loadView(demo = false) {
        const id = ++loadId;
        cancelAnimationFrame(animation);
        notice();
        motion.hidden = true;
        still.hidden = false;
        describe();
        find('.sr-height').hidden = !isLift();
        angle.hidden = !['cocktail', 'wine', 'arcade', 'table'].includes(model);
        angle.querySelector('span').textContent = side ? 'Front view' : 'Side view';
        height.disabled = lift.disabled = true;
        furniture.removeAttribute('aria-busy');
        if (!isLift() && (model !== 'table' || side)) return;

        const base = art + '/lift/' + model + '-' + finish;
        const src = isLift() ? base + (side ? '-angle' : '-front') + '.webp' : art + '/table.webp';
        const board = model === 'darts' ? base + '-open.webp' : null;
        furniture.setAttribute('aria-busy', 'true');
        try {
            await Promise.all([src, board].filter(Boolean).map(preload));
            // A previous finish or product may have arrived after the new selection.
            if (id !== loadId) return;
            sheet = src;
            openBoard = board;
            still.hidden = true;
            motion.hidden = false;
            if (isLift()) {
                height.disabled = lift.disabled = false;
                const play = demo && !reduceMotion.matches;
                setFrame(play ? 0 : frame);
                if (play) travel(8);
            } else {
                motion.style.backgroundImage = 'url("' + src + '")';
                motion.style.backgroundSize = 'contain';
                motion.style.backgroundPosition = 'center bottom';
                describe();
            }
        } catch {
            if (id !== loadId) return;
            find('.sr-height').hidden = true;
            notice('This view is unavailable. Showing the catalog image instead.');
        } finally {
            if (id === loadId) furniture.removeAttribute('aria-busy');
        }
    }

    selection.addEventListener('change', event => {
        if (event.target.type !== 'radio') return;
        selectFinish();
        loadView();
    });
    angle.addEventListener('click', () => {
        side = !side;
        loadView();
    });

    function place(left, foot) {
        if (!stage.clientWidth || !stage.clientHeight) return;
        const margin = Math.min(50, furniture.offsetWidth * 50 / stage.clientWidth + 1);
        x = clamp(left, margin, 100 - margin);
        y = clamp(foot, furniture.offsetHeight * 100 / stage.clientHeight + 1, 99);
        furniture.style.left = x + '%';
        furniture.style.top = y + '%';
    }

    function resize(value, left = x, foot = y) {
        scale = clamp(Math.round(value * 10) / 10, .4, isLift() ? 1.2 : 1.5);
        furniture.style.setProperty('--scale', scale);
        for (const button of viewer.querySelectorAll('[data-zoom]')) {
            button.disabled = button.dataset.zoom === '1' ? scale >= (isLift() ? 1.2 : 1.5) : scale <= .4;
        }
        place(left, foot);
    }

    furniture.addEventListener('pointerdown', event => {
        if (!event.isPrimary || event.button !== 0) return;
        drag = { x, y, left: event.clientX, top: event.clientY };
        furniture.setPointerCapture(event.pointerId);
    });
    furniture.addEventListener('pointermove', event => {
        if (!drag || !furniture.hasPointerCapture(event.pointerId)) return;
        place(drag.x + (event.clientX - drag.left) * 100 / stage.clientWidth,
            drag.y + (event.clientY - drag.top) * 100 / stage.clientHeight);
    });
    furniture.addEventListener('lostpointercapture', () => { drag = null; });
    furniture.addEventListener('keydown', event => {
        const offset = { ArrowLeft: [-2, 0], ArrowRight: [2, 0], ArrowUp: [0, -2], ArrowDown: [0, 2] }[event.key];
        if (!offset) return;
        event.preventDefault();
        place(x + offset[0], y + offset[1]);
    });
    for (const button of viewer.querySelectorAll('[data-zoom]')) {
        button.addEventListener('click', () => resize(scale + Number(button.dataset.zoom) / 10));
    }
    new ResizeObserver(() => {
        if (viewer.open) place(x, y);
    }).observe(stage);
    find('[data-reset]').addEventListener('click', () => {
        resize(1, 50, 86);
        side = model === 'table';
        frame = 8;
        loadView();
    });

    // The photo never enters an order form or leaves this document.
    function clearPhoto() {
        if (photoUrl) URL.revokeObjectURL(photoUrl);
        photoUrl = null;
        roomMenu.querySelector('[value="photo"]')?.remove();
        photo.previousElementSibling.textContent = 'See it in your room';
        removePhoto.hidden = true;
        photo.value = '';
    }

    function showRoom() {
        clearPhoto();
        notice();
        room.hidden = false;
        room.src = art + '/' + roomMenu.value + '.webp';
        resize(1, 50, 86);
    }

    roomMenu.addEventListener('change', showRoom);
    removePhoto.addEventListener('click', showRoom);
    photo.addEventListener('change', () => {
        const file = photo.files[0];
        if (!file) return;
        clearPhoto();
        if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
            showRoom();
            notice('Choose a JPG, PNG or WebP room photo.');
            return;
        }
        notice();
        photoUrl = URL.createObjectURL(file);
        roomMenu.add(new Option('Your room', 'photo', true, true));
        photo.previousElementSibling.textContent = 'Replace photo';
        removePhoto.hidden = false;
        room.hidden = false;
        room.src = photoUrl;
        resize(.8, 50, 86);
        viewer.scrollTop = 0;
    });
    room.addEventListener('error', () => {
        if (photoUrl) {
            showRoom();
            notice('This photo could not be opened. Try another JPG, PNG or WebP.');
        } else {
            room.hidden = true;
            notice('This room is unavailable. Try another setting.');
        }
    });

    function display(next, demo = false) {
        if (piece) catalog.append(piece);
        piece = next;
        model = piece.dataset.model;
        selection.append(piece);
        viewer.setAttribute('aria-labelledby', piece.querySelector('h2').id);
        const pages = find('.sr-pages span');
        if (pages) pages.textContent = (pieces.indexOf(piece) + 1) + ' / ' + pieces.length;
        const image = shop.querySelector('.sr-card[data-model="' + model + '"] .sr-still').cloneNode(true);
        if (image instanceof HTMLImageElement) image.loading = 'eager';
        still.replaceChildren(image);
        furniture.dataset.model = model;
        side = model === 'table';
        frame = 8;
        selectFinish();
        if (!viewer.open) {
            viewer.showModal();
            showRoom();
        } else {
            resize(1, 50, 86);
        }
        viewer.scrollTop = 0;
        loadView(demo);
    }

    for (const link of shop.querySelectorAll('[data-open-piece]')) {
        link.setAttribute('aria-haspopup', 'dialog');
        link.addEventListener('click', event => {
            if (event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
            const next = pieces.find(item => '#' + item.id === link.hash);
            if (!next) return;
            event.preventDefault();
            display(next, link.classList.contains('sr-try'));
        });
    }
    for (const button of viewer.querySelectorAll('[data-step]')) {
        button.addEventListener('click', () => {
            const index = pieces.indexOf(piece) + Number(button.dataset.step);
            display(pieces[(index + pieces.length) % pieces.length]);
        });
    }
    find('[data-close]').addEventListener('click', () => viewer.close());
    viewer.addEventListener('click', event => {
        if (event.target !== viewer) return;
        const box = viewer.getBoundingClientRect();
        if (event.clientX < box.left || event.clientX > box.right ||
            event.clientY < box.top || event.clientY > box.bottom) viewer.close();
    });
    viewer.addEventListener('close', () => {
        ++loadId;
        cancelAnimationFrame(animation);
        clearPhoto();
        room.removeAttribute('src');
        catalog.append(piece);
        piece = null;
    });
    const linked = pieces.find(item => '#' + item.id === location.hash);
    if (linked) display(linked);
})();
