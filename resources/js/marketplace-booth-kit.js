const kit = document.querySelector('[data-booth-kit]');

function title(ctx, text, centerY, height, size, family, color = '#14382b') {
    // Keep long names inside their own band, including names without spaces.
    const lines = [];
    const width = 896;
    let lineHeight;
    do {
        ctx.font = family.replace('SIZE', size + 'px');
        lineHeight = size * 1.1;
        lines.length = 0;
        let line = '';
        for (const word of text.trim().split(/\s+/)) {
            const next = line ? line + ' ' + word : word;
            if (ctx.measureText(next).width <= width) {
                line = next;
                continue;
            }
            if (line) lines.push(line);
            line = '';
            for (const letter of word) {
                if (ctx.measureText(line + letter).width > width) {
                    lines.push(line);
                    line = '';
                }
                line += letter;
            }
        }
        lines.push(line);
        size -= 2;
    } while (lines.length * lineHeight > height && size > 12);
    ctx.fillStyle = color;
    lines.forEach((line, i) => ctx.fillText(line, 540, centerY + (i - (lines.length - 1) / 2) * lineHeight, width));
}

async function drawStory() {
    const canvas = kit.querySelector('canvas');
    const ctx = canvas.getContext('2d');
    const { maker, market, date, time, booth } = canvas.dataset;
    const logo = kit.querySelector('.booth-logo');
    const art = kit.querySelector('.booth-art img');
    await Promise.all([art.decode(), logo.decode(), document.fonts.load('700 80px "DM Sans"')]);

    ctx.fillStyle = '#fcf6e8';
    ctx.fillRect(0, 0, 1080, 1920);
    const width = art.naturalWidth * 850 / art.naturalHeight;
    ctx.drawImage(art, 1080 - width, 1070, width, 850);
    const fade = ctx.createLinearGradient(0, 1070, 0, 1420);
    fade.addColorStop(0, '#fcf6e8');
    fade.addColorStop(.32, '#fcf6e8ed');
    fade.addColorStop(1, '#fcf6e800');
    ctx.fillStyle = fade;
    ctx.fillRect(0, 1070, 1080, 350);
    ctx.strokeStyle = '#92602d';
    ctx.lineWidth = 3;
    ctx.strokeRect(32, 32, 1016, 1856);
    ctx.drawImage(logo, 329, 232, 422, 422 * logo.naturalHeight / logo.naturalWidth);

    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    const bold = '700 SIZE "DM Sans", sans-serif';
    title(ctx, maker, 518, 224, 102, 'SIZE Georgia, serif');
    title(ctx, 'WILL BE AT', 685, 58, 40, bold, '#954d24');
    title(ctx, market, 862, 252, 94, bold);
    title(ctx, date, 1068, 116, 60, 'SIZE Georgia, serif');
    title(ctx, time, 1170, 62, 50, bold);
    if (booth) {
        ctx.fillStyle = '#14382b';
        ctx.beginPath();
        ctx.roundRect(70, 1250, 940, 154, 28);
        ctx.fill();
        title(ctx, booth, 1327, 125, 70, bold, '#fff9eb');
    }
    const download = kit.querySelector('[data-download]');
    const link = document.createElement('a');
    link.download = download.dataset.download;
    link.href = canvas.toDataURL('image/png');
    download.onclick = () => link.click();
    download.disabled = false;
}

if (kit) {
    // Container-relative sizes keep the same wrapping on paper and in the preview.
    const name = kit.querySelector('.booth-name');
    for (let size = 9; size >= 2; size -= .25) {
        name.style.fontSize = size + 'cqw';
        if (name.scrollHeight <= name.clientHeight && name.scrollWidth <= name.clientWidth) break;
    }
    kit.querySelector('[data-print]').onclick = () => window.print();
    kit.querySelector('[data-copy]').onclick = async () => {
        const field = kit.querySelector('#booth-copy');
        const status = kit.querySelector('[data-copy-status]');
        try {
            await navigator.clipboard.writeText(field.value);
            status.textContent = 'Caption copied.';
        } catch {
            field.focus();
            field.select();
            status.textContent = 'Caption selected. Use Copy on your device.';
        }
    };
    drawStory().catch(() => {
        kit.querySelector('[data-image-status]').textContent = 'Couldn’t prepare your Story. Refresh the page and try again.';
    });
}
