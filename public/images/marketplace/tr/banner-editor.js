(() => {
    const box = document.querySelector('[data-banner-editor]');
    if (!box) return;
    const form = box.closest('form');
    const find = name => box.querySelector('[data-' + name + ']');
    const thumbs = find('thumbs'), add = find('add-photos'), status = find('banner-status');
    const focus = find('focus'), caption = find('description'), undo = find('revert');
    const crop = box.querySelector('.be-preview'), sample = document.querySelector('.sample-photo');
    const limit = Number(box.dataset.limit);
    const saved = Array.from(thumbs.children, button => {
        const image = button.querySelector('img');
        return {image, id:button.dataset.id, x:Number(button.dataset.x), y:Number(button.dataset.y), alt:image.alt, src:image.src};
    });
    let rows = saved.map(item => ({...item})), index = 0, dirty = false, busy = false, axis = 'y';

    function note(message, error = false) {
        status.toggleAttribute('data-error', error);
        status.textContent = message;
    }
    function changed() {
        dirty = true;
        undo.hidden = false;
        note(rows.length ? 'Save changes to update the banner.' : 'Save changes to restore the default photos.');
    }
    function position() {
        const row = rows[index];
        const value = row.x + '% ' + row.y + '%';
        crop.style.objectPosition = value;
        if (sample) sample.style.objectPosition = value;
    }
    function paint() {
        const row = rows[index];
        find('edit-photo').hidden = !row;
        add.closest('label').hidden = rows.length === limit;
        thumbs.replaceChildren();
        rows.forEach((item, n) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.dataset.number = n + 1;
            button.setAttribute('aria-label', 'Photo ' + (n + 1) + (item.alt ? ' · ' + item.alt : ''));
            button.setAttribute('aria-pressed', String(n === index));
            const image = item.image ??= new Image();
            image.alt = '';
            image.loading = 'lazy';
            if (!image.src) image.src = item.src;
            button.append(image);
            button.onclick = () => {
                index = n;
                paint();
                thumbs.children[n].focus({preventScroll:true});
            };
            thumbs.append(button);
        });
        if (!row) {
            crop.removeAttribute('src');
            if (sample && sample.dataset.defaultSrc) {
                sample.src = sample.dataset.defaultSrc;
                sample.style.objectPosition = sample.dataset.defaultPosition || 'center';
            }
            return;
        }
        find('earlier').disabled = !index;
        find('later').disabled = index === rows.length - 1;
        caption.value = row.alt;
        crop.onload = () => {
            axis = crop.naturalWidth / crop.naturalHeight > 2.65 ? 'x' : 'y';
            find('start').textContent = axis === 'x' ? 'Left' : 'Top';
            find('end').textContent = axis === 'x' ? 'Right' : 'Bottom';
            focus.value = row[axis];
            focus.disabled = false;
        };
        focus.disabled = true;
        crop.src = row.src;
        if (sample) sample.src = row.src;
        position();
    }
    focus.oninput = () => {
        rows[index][axis] = Number(focus.value);
        position();
        changed();
    };
    caption.oninput = () => {
        rows[index].alt = caption.value;
        changed();
    };
    function move(step) {
        const target = index + step;
        if (!rows[target]) return;
        [rows[target], rows[index]] = [rows[index], rows[target]];
        index = target;
        paint();
        changed();
    }
    find('earlier').onclick = () => move(-1);
    find('later').onclick = () => move(1);
    find('remove-photo').onclick = () => {
        const removed = rows.splice(index, 1)[0];
        if (removed.file) URL.revokeObjectURL(removed.src);
        index = Math.max(0, Math.min(index, rows.length - 1));
        paint();
        changed();
    };
    undo.onclick = () => {
        rows.filter(item => item.file).forEach(item => URL.revokeObjectURL(item.src));
        rows = saved.map(item => ({...item}));
        dirty = false;
        index = 0;
        undo.hidden = true;
        paint();
        note('Photo edits undone.');
    };

    // Normalize orientation and shrink phone photos locally. Only Save changes sends files.
    async function optimize(file) {
        if (!['image/jpeg','image/png','image/webp'].includes(file.type) || file.size > 16 * 1024 * 1024) throw Error();
        const image = new Image();
        image.src = URL.createObjectURL(file);
        try {
            await image.decode();
            const canvas = document.createElement('canvas');
            let scale = Math.min(1, 1600 / image.naturalWidth, 1200 / image.naturalHeight);
            let blob;
            do {
                canvas.width = Math.max(1, Math.round(image.naturalWidth * scale));
                canvas.height = Math.max(1, Math.round(image.naturalHeight * scale));
                const ctx = canvas.getContext('2d');
                ctx.fillStyle = '#fff';
                ctx.fillRect(0, 0, canvas.width, canvas.height);
                ctx.drawImage(image, 0, 0, canvas.width, canvas.height);
                blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', 0.9));
                if (!blob) throw Error();
                scale *= 0.8;
            } while (blob.size > 850 * 1024);
            return blob;
        } finally {
            URL.revokeObjectURL(image.src);
        }
    }
    add.onchange = async () => {
        const files = Array.from(add.files);
        add.value = '';
        if (!files.length) return;
        if (rows.length + files.length > limit) return note('Choose up to ' + limit + ' photos total.', true);
        busy = true;
        box.querySelector('.be-work').inert = true;
        note('Preparing photos…');
        const prepared = [];
        try {
            for (const file of files) prepared.push(await optimize(file));
            index = rows.length;
            for (const file of prepared) rows.push({file, src:URL.createObjectURL(file), x:50, y:50, alt:''});
            paint();
            changed();
        } catch {
            note('Choose PNG, JPG or WebP photos up to 16 MB each.', true);
        } finally {
            busy = false;
            box.querySelector('.be-work').inert = false;
        }
    };
    form.addEventListener('submit', event => {
        if (busy) {
            event.preventDefault();
            box.open = true;
            note('Photos are still being prepared. Save once they appear.');
        }
    });
    form.addEventListener('formdata', event => {
        if (!dirty) return;
        const data = event.formData;
        data.set('banner_count', rows.length);
        rows.forEach((row, n) => {
            const prefix = 'banners[' + n + ']';
            for (const key of ['alt', 'x', 'y']) data.set(prefix + '[' + key + ']', row[key]);
            if (row.id) data.set(prefix + '[id]', row.id);
            else data.set(prefix + '[file]', row.file, 'photo-' + n + '.jpg');
        });
    });
    box.querySelector('.be-work').hidden = false;
    if (!status.textContent.trim()) note('Up to ' + limit + ' photos · PNG, JPG or WebP');
    paint();
})();
