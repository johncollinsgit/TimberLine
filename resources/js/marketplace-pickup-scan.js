// Each handoff uses its existing manual form and server-side code check.
// Only the current scan can write a value. Never upload frames or submit the form.
let current;

function stopTracks(stream) {
    stream?.getTracks().forEach(track => track.stop());
}

function closeScan(scan, message = '') {
    if (!scan || scan !== current) return;
    current = null;
    clearTimeout(scan.next);
    clearTimeout(scan.limit);
    stopTracks(scan.stream);
    scan.video.srcObject = null;
    scan.preview.hidden = true;
    scan.button.textContent = 'Scan pickup QR';
    scan.button.setAttribute('aria-expanded', 'false');
    scan.status.textContent = message;
}

async function openScan(view) {
    const toggleOff = current?.button === view.button;
    closeScan(current);
    if (toggleOff || document.hidden) return;
    const scan = current = {...view};
    scan.button.textContent = 'Stop camera';
    scan.button.setAttribute('aria-expanded', 'true');
    scan.status.textContent = 'Allow camera access or type the code.';
    scan.limit = setTimeout(() => closeScan(scan, 'Scan timed out. Try again or enter the code.'), 60000);

    const unavailable = () => closeScan(scan, 'Camera unavailable. Enter the pickup code instead.');
    try {
        const detector = new BarcodeDetector({formats: ['qr_code']});
        const stream = await navigator.mediaDevices.getUserMedia({
            audio: false, video: {facingMode: {ideal: 'environment'}},
        });
        // A permission prompt can resolve after cancellation, a tab switch or another scan.
        if (current !== scan) return stopTracks(stream);
        scan.stream = stream;
        stream.getVideoTracks().forEach(track => track.addEventListener('ended', unavailable, {once: true}));
        scan.preview.hidden = false;
        scan.video.srcObject = stream;
        await scan.video.play();
        if (current !== scan) return;
        scan.status.textContent = 'Point the camera at the QR code on the buyer’s order.';

        async function read() {
            if (current !== scan) return;
            try {
                const results = await detector.detect(scan.video);
                if (current !== scan) return;
                if (results.length === 1 && /^[a-f0-9]{8}$/i.test(results[0].rawValue)) {
                    scan.input.value = results[0].rawValue.toUpperCase();
                    closeScan(scan, 'Code filled. Check the item and record who collected it.');
                    scan.input.focus();
                    return;
                }
                if (results.length) scan.status.textContent = 'Show one pickup QR code at a time.';
                scan.next = setTimeout(read, 180);
            } catch {
                unavailable();
            }
        }
        await read();
    } catch {
        unavailable();
    }
}

async function setup() {
    if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia || !window.BarcodeDetector) return;
    try {
        if (!(await BarcodeDetector.getSupportedFormats()).includes('qr_code')) return;
    } catch {
        return;
    }
    for (const root of document.querySelectorAll('[data-pickup-scanner]')) {
        const form = root.closest('form');
        const view = {
            button: root.querySelector('button'), status: root.querySelector('[role=status]'),
            video: root.querySelector('video'), preview: root.querySelector('[data-camera]'),
            input: form.elements.namedItem('pickup_code'),
        };
        root.hidden = false;
        view.button.addEventListener('click', () => openScan(view));
        view.input.addEventListener('input', () => {
            if (current?.input === view.input) closeScan(current);
            view.status.textContent = '';
        });
    }
    document.addEventListener('visibilitychange', () => { if (document.hidden) closeScan(current); });
    document.addEventListener('submit', () => closeScan(current), true);
    window.addEventListener('pagehide', () => closeScan(current));
    document.addEventListener('keydown', event => { if (event.key === 'Escape') closeScan(current); });
}

setup();
