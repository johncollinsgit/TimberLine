const CHUNK = 1024 * 1024;
const signInStatuses = [401, 403, 419];

function wait(ms, signal) {
    signal.throwIfAborted();
    return new Promise((resolve, reject) => {
        const abort = () => {
            clearTimeout(timer);
            reject(signal.reason);
        };
        const timer = setTimeout(() => {
            signal.removeEventListener('abort', abort);
            resolve();
        }, ms);
        signal.addEventListener('abort', abort, {once:true});
    });
}

async function digest(value) {
    const bytes = await crypto.subtle.digest('SHA-256', value);
    return Array.from(new Uint8Array(bytes), byte => byte.toString(16).padStart(2, '0')).join('');
}

async function uploadRequest(url, csrf, fields, retryNotice, signal, {raw = false, method = 'POST'} = {}) {
    let lastError;
    for (let attempt = 0; attempt < 4; attempt++) {
        signal.throwIfAborted();
        const request = new AbortController();
        const abort = () => request.abort(signal.reason);
        signal.addEventListener('abort', abort, {once:true});
        const timeout = setTimeout(() => request.abort(new Error('The server did not respond.')), url.endsWith('/finish') ? 120_000 : 45_000);
        let delay = 500 * (2 ** attempt);
        try {
            const headers = {Accept: 'application/json', 'X-CSRF-TOKEN': csrf};
            let body;
            if (raw) {
                headers['Content-Type'] = 'application/octet-stream';
                headers['X-Chunk-Sha256'] = fields.checksum;
                body = fields.part;
            } else {
                body = new FormData();
                for (const [key, value] of Object.entries(fields)) {
                    if (value instanceof Blob) body.append(key, value, 'part.bin');
                    else if (value !== null && value !== undefined) body.append(key, String(value));
                }
                if (fields.part instanceof Blob) {
                    // WebKit can send an empty FormData file part on retry. Hand fetch the
                    // native multipart encoding (including its boundary) as concrete bytes.
                    const encoded = new Response(body);
                    headers['Content-Type'] = encoded.headers.get('Content-Type');
                    body = await encoded.arrayBuffer();
                }
            }
            const response = await fetch(url, {method, body, credentials:'same-origin', headers, signal:request.signal});
            const data = await response.json().catch(() => {
                request.signal.throwIfAborted();
                return {};
            });
            if (response.ok) return data;
            const message = Object.values(data.errors || {}).flat()[0] || data.message || 'The upload could not continue.';
            const error = Object.assign(new Error(message), {status: response.status});
            if (![408, 423, 425, 429].includes(response.status) && response.status < 500) throw error;
            lastError = error;
            const retryAfter = Number(response.headers.get('Retry-After'));
            if (retryAfter > 0) delay = Math.max(delay, Math.min(retryAfter, 60) * 1000);
        } catch (error) {
            signal.throwIfAborted();
            if (error.status) throw error;
            lastError = request.signal.aborted ? request.signal.reason : error;
        } finally {
            clearTimeout(timeout);
            signal.removeEventListener('abort', abort);
        }
        if (attempt < 3) {
            retryNotice();
            await wait(delay, signal);
        }
    }
    throw lastError || Error('The connection was interrupted.');
}

export function attachVideoUpload(editor, draft) {
    const file = editor.querySelector('[data-video-file]');
    const tokenInput = editor.elements.source_upload_id;
    const panel = editor.querySelector('[data-upload-panel]');
    if (!panel || !tokenInput) return;
    const bar = panel.querySelector('progress');
    const notice = panel.querySelector('[role="status"]');
    const pause = panel.querySelector('[data-pause-upload]');
    const retry = panel.querySelector('[data-retry-upload]');
    const reopen = panel.querySelector('[data-reopen-editor]');
    const base = editor.dataset.uploadUrl;
    const signIn = panel.querySelector('[data-upload-signin]');
    let csrf = editor.elements._token.value;
    let needsSession = false;
    let busy = false;
    let stagedSubmit = false;
    let lastButton;
    let prepared;
    let activeToken = tokenInput.value;
    let activeKey;
    let upload;
    const inputRequired = file.required || (!editor.dataset.videoId && Boolean(activeToken));

    function display(text, progress) {
        panel.hidden = false;
        notice.textContent = text;
        if (Number.isFinite(progress)) bar.value = progress;
        else bar.removeAttribute('value');
    }

    function requestSignIn() {
        needsSession = true;
        reopen.hidden = false;
        reopen.textContent = 'Reopen editor';
        reopen.removeAttribute('target');
        reopen.removeAttribute('rel');
        signIn.hidden = false;
        retry.hidden = false;
        display('Your video and edits are still here. Sign in, then return to this tab and retry.', bar.value);
    }

    async function restoreSession(signal) {
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 12_000);
        const cancel = () => controller.abort();
        signal.addEventListener('abort', cancel, {once: true});
        let response, html;
        try {
            response = await fetch(reopen.href, {mode: 'same-origin', redirect: 'manual', cache: 'no-store', signal: controller.signal});
            if (response.ok) html = await response.text();
        } finally {
            clearTimeout(timeout);
            signal.removeEventListener('abort', cancel);
        }
        if (!response.ok) {
            if (response.type === 'opaqueredirect' || signInStatuses.includes(response.status)) {
                requestSignIn();
                return false;
            }
            throw Error('Couldn’t reopen Studio.');
        }
        const page = document.createElement('template');
        page.innerHTML = html;
        const form = page.content.querySelector('[data-video-editor]');
        const token = form?.elements.namedItem('_token')?.value;
        if (!token || form.getAttribute('action') !== editor.getAttribute('action')) {
            requestSignIn();
            return false;
        }
        if (form.elements.namedItem('revision')?.value !== editor.elements.revision.value) {
            display('This draft changed in another tab. Open the current draft before applying these edits.', bar.value);
            signIn.hidden = true;
            reopen.textContent = 'Open current draft';
            reopen.target = '_blank';
            reopen.rel = 'noopener';
            reopen.hidden = false;
            return false;
        }
        if (!form.dataset.draftScope || form.dataset.draftScope !== editor.dataset.draftScope) {
            requestSignIn();
            return false;
        }
        csrf = editor.elements._token.value = token;
        needsSession = false;
        signIn.hidden = true;
        return true;
    }

    function discard() {
        if (activeToken) {
            // The server also expires abandoned uploads, including closed tabs.
            fetch(base + '/' + activeToken, {method: 'DELETE', credentials: 'same-origin',
                headers: {Accept: 'application/json', 'X-CSRF-TOKEN': csrf}}).catch(() => {});
        }
        if (activeKey) draft.rememberUpload(null, null);
        activeToken = activeKey = prepared = null;
        tokenInput.value = '';
        file.required = inputRequired;
        retry.hidden = true;
        reopen.hidden = true;
        signIn.hidden = true;
        panel.hidden = true;
    }

    file.addEventListener('change', discard);
    pause.addEventListener('click', () => upload?.abort());
    retry.addEventListener('click', () => editor.requestSubmit(lastButton || editor.querySelector('button[name="action"]')));

    editor.addEventListener('submit', async event => {
        if (event.defaultPrevented || stagedSubmit) return;
        if (busy) { event.preventDefault(); return; }
        const source = file.files[0];
        // Small files can use the native form unless they replace a staged upload.
        const coverSize = editor.elements.cover?.files[0]?.size || 0;
        const captionSize = new TextEncoder().encode(editor.elements.captions?.value || '').length;
        const previousToken = draft.savedUploadToken();
        if (!source || (!previousToken && source.size + coverSize + captionSize + 16384 <= CHUNK)) return;
        event.preventDefault();
        if (!crypto.subtle || !crypto.randomUUID) {
            display('Open this editor over HTTPS in an up-to-date browser to upload large videos.', 0);
            return;
        }
        if (source.size > Number(editor.dataset.maxMb) * CHUNK) {
            display('The video exceeds the configured upload limit.', 0);
            return;
        }
        busy = true;
        upload = new AbortController();
        const {signal} = upload;
        const frozen = [...editor.querySelectorAll('button:not(:disabled):not([data-pause-upload]), input:not(:disabled):not([type="hidden"]), select:not(:disabled), textarea:not(:disabled)')];
        const restore = () => frozen.forEach(control => { control.disabled = false; });
        frozen.forEach(control => { control.disabled = true; });
        pause.hidden = false;
        retry.textContent = 'Retry upload';
        retry.hidden = true;
        reopen.hidden = true;
        signIn.hidden = true;
        lastButton = event.submitter;
        try {
            if (needsSession && !await restoreSession(signal)) return;
            if (!prepared || prepared.file !== source) {
                const sums = [];
                for (let offset = 0; offset < source.size; offset += CHUNK) {
                    signal.throwIfAborted();
                    display('Checking video before upload…', Math.round(offset / source.size * 100));
                    sums.push(await digest(await source.slice(offset, offset + CHUNK).arrayBuffer()));
                }
                const fingerprint = await digest(new TextEncoder().encode(sums.join('')));
                prepared = {file: source, sums, fingerprint};
            }
            signal.throwIfAborted();
            const key = prepared.fingerprint;
            const retrying = () => display('Connection interrupted. Retrying the current request…', bar.value);
            if (activeKey !== key || !activeToken) {
                const legacyKey = ['maker-video-v1', base, editor.dataset.videoId || 'new', editor.elements.revision.value, key].join(':');
                const resumedToken = draft.takeUpload(key, legacyKey);
                if (previousToken && previousToken !== resumedToken) {
                    await uploadRequest(base + '/' + previousToken, csrf, {}, retrying, signal, {method:'DELETE'});
                }
                activeKey = key;
                activeToken = resumedToken || crypto.randomUUID();
                draft.rememberUpload(key, activeToken);
            }
            const url = base + '/' + activeToken;
            const info = await uploadRequest(url, csrf, {size: source.size, fingerprint: prepared.fingerprint,
                video_id: editor.dataset.videoId || null, revision: editor.elements.revision.value}, retrying, signal);
            if (info.chunk_bytes !== CHUNK || !Number.isInteger(info.next_index) || info.next_index < 0 || info.next_index > prepared.sums.length) {
                throw Error('The server returned an invalid upload position.');
            }
            for (let index = info.next_index; index < prepared.sums.length; index++) {
                const slice = source.slice(index * CHUNK, (index + 1) * CHUNK);
                // Snapshot just this chunk. WebKit can lose a File slice's offset when replaying
                // an interrupted request, including a part wrapped in a fresh FormData.
                const bytes = await slice.arrayBuffer();
                const part = info.raw_chunks === true ? bytes : new Blob([bytes], {type: 'application/octet-stream'});
                const percent = Math.floor(index * CHUNK / source.size * 100);
                display('Uploading video · ' + percent + '%', percent);
                await uploadRequest(url + '/parts/' + index, csrf, {part, checksum: prepared.sums[index]}, retrying, signal, {raw:info.raw_chunks === true});
            }
            display('Verifying completed video…', 100);
            const finished = await uploadRequest(url + '/finish', csrf, {}, retrying, signal);
            if (finished.state !== 'ready' && finished.state !== 'applied') {
                throw Error('The completed video could not be confirmed.');
            }
            tokenInput.value = activeToken;
            restore();
            file.required = false;
            file.disabled = true;
            stagedSubmit = true;
            display('Video verified. Saving your edits…', 100);
            // Native navigation preserves session validation messages, clicked action and redirect.
            editor.requestSubmit(lastButton || editor.querySelector('button[name="action"]'));
            stagedSubmit = false;
            // If a submit handler or constraint prevented navigation, leave the form usable.
            file.disabled = false;
        } catch (error) {
            if (signal.aborted) {
                display('Upload paused.', bar.value);
                retry.textContent = 'Resume upload';
                retry.hidden = false;
            } else if (signInStatuses.includes(error.status)) {
                requestSignIn();
            } else {
                if ([404, 409, 410, 422].includes(error.status)) discard();
                display((error.message || 'Upload interrupted.') + ' Select Retry upload to continue.', bar.value);
                retry.hidden = false;
            }
        } finally {
            stagedSubmit = false;
            restore();
            busy = false;
            upload = null;
            pause.hidden = true;
            if (signal.aborted) retry.focus({preventScroll:true});
        }
    });
}
