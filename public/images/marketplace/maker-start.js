// Private, on-device video. No uploads or posts. Cross-origin photos must grant canvas access to export.
export function attach(shop, products, town) {
    const dialog = document.querySelector('.start-movie');
    const canvas = dialog.querySelector('canvas');
    const ctx = canvas.getContext('2d');
    const save = dialog.querySelector('[data-export]');
    const replay = dialog.querySelector('[data-play]');
    const note = dialog.querySelector('[role=status]');
    const type = ['video/mp4','video/webm;codecs=vp8','video/webm'].find(t => window.MediaRecorder?.isTypeSupported(t));
    let generation = 0, frame, recorder, variant, pictures, canSave;
    function stop() {
        generation++;
        cancelAnimationFrame(frame);
        if (recorder?.state === 'recording') recorder.stop();
        recorder = null;
    }
    dialog.querySelector('[data-stop]').onclick = () => dialog.close();
    dialog.addEventListener('close', stop);

    async function load(item) {
        for (const cors of [true, false]) {
            const img = new Image();
            img.referrerPolicy = 'no-referrer';
            if (cors) img.crossOrigin = 'anonymous';
            img.src = item.src;
            try {
                await img.decode();
                return {...item, img, cors};
            } catch { /* A shop may permit display only. */ }
        }
        return null;
    }
    function text(value, y, size, serif = false) {
        ctx.font = (serif ? 'normal ' : '600 ') + size + 'px ' + (serif ? 'Georgia' : 'system-ui');
        ctx.textAlign = 'center';
        ctx.fillStyle = '#fffaf0';
        const chars = Array.from(value || '');
        let line = '';
        for (let i = 0; i < 2 && chars.length; i++) {
            while (chars.length && ctx.measureText(line + chars[0]).width < 608) line += chars.shift();
            if (chars.length && !i && line.includes(' ')) {
                const split = line.lastIndexOf(' ');
                chars.unshift(...Array.from(line.slice(split+1)));
                line = line.slice(0, split);
            }
            ctx.fillText(line.trim() + (i && chars.length ? '…' : ''), 360, y + size * i * 1.13, 626);
            line = '';
        }
    }
    function draw(ms) {
        const duration = Math.min(ms, 8999);
        const index = Math.floor(duration / 3000);
        const progress = duration / 3000 - index;
        const item = pictures[(index + variant) % pictures.length];
        const {img} = item;
        ctx.fillStyle = ['#132e24','#352217','#232b33'][variant];
        ctx.fillRect(0, 0, 720, 1280);
        const height = variant === 1 ? 920 : 768;
        const top = variant === 2 ? 236 : 0;
        ctx.save();
        ctx.beginPath();
        ctx.rect(0, top, 720, height);
        ctx.clip();
        const scale = Math.max(720 / img.width, height / img.height) * (1 + (variant === 1 ? 1-progress : progress) * .055);
        ctx.globalAlpha = Math.min(1, .15 + progress * 11, .2 + (1-progress)*10);
        ctx.drawImage(img, (720-img.width*scale)/2, top + (height-img.height*scale)/2, img.width * scale, img.height * scale);
        ctx.restore();
        if (variant === 2) {
            text(shop, 101, 57, true);
            text(index === 2 ? 'Find us on Markets & Makers' : item.title, 1102, 41);
        } else if (variant === 1) {
            text(item.title, 1020, 54, true);
            text(shop, 1180, 33);
        } else {
            text(index === 1 ? item.title : shop, 912, 62, true);
            text(index === 0 ? town : index === 1 ? shop : 'Find us on Markets & Makers', 1112, 34);
        }
    }
    function play(render = false) {
        stop();
        const id = generation;
        note.textContent = '';
        if (!pictures?.length) return;
        draw(0);
        if (render) {
            const stream = canvas.captureStream(24);
            const chunks = [];
            try {
                recorder = new MediaRecorder(stream, {mimeType:type,videoBitsPerSecond:3000000});
                recorder.ondataavailable = e => { if (e.data.size) chunks.push(e.data); };
                recorder.onstop = () => {
                    stream.getTracks().forEach(track => track.stop());
                    if (generation !== id) return;
                    save.disabled = replay.disabled = false;
                    if (!chunks.length) { note.textContent = 'Recording failed. Try another browser.'; return; }
                    const url = URL.createObjectURL(new Blob(chunks,{type}));
                    const a = document.createElement('a');
                    a.href = url;
                    a.download = 'shop-clip-'+(variant+1)+(type.startsWith('video/mp4')?'.mp4':'.webm');
                    a.click();
                    setTimeout(()=>URL.revokeObjectURL(url), 60000);
                    note.textContent = 'Video ready.';
                };
                recorder.start();
                note.textContent = 'Saving video…';
                save.disabled = replay.disabled = true;
            } catch {
                stream.getTracks().forEach(track => track.stop());
                note.textContent = 'This browser can only preview the Clip.';
                return;
            }
        } else if (!canSave) note.textContent = 'Preview only. These photos or this browser don’t support saving video.';
        const start = performance.now();
        function tick(t) {
            if (id !== generation) return;
            draw(Math.max(t-start,0));
            if (t-start < 9000) frame = requestAnimationFrame(tick);
            else if (recorder?.state === 'recording') recorder.stop();
            else draw(7800);
        }
        frame = requestAnimationFrame(tick);
    }
    replay.onclick = () => play();
    save.onclick = () => play(true);
    for (const button of document.querySelectorAll('[data-clip]')) {
        button.onclick = async () => {
            stop();
            const id = generation;
            variant = Number(button.dataset.clip);
            dialog.querySelector('[data-product]').href = products[variant % products.length].preview;
            canvas.width = 720;
            note.textContent = 'Loading photos…';
            save.hidden = replay.hidden = true;
            save.disabled = replay.disabled = false;
            dialog.showModal();
            const loaded = (await Promise.all(products.map(load))).filter(Boolean);
            if (id !== generation || !dialog.open) return;
            pictures = loaded;
            if (!pictures.length) { note.textContent = 'No photos loaded. Check your product images.'; return; }
            canSave = type && canvas.captureStream && pictures.every(p => p.cors);
            save.hidden = !canSave;
            replay.hidden = false;
            play();
        };
    }
}
