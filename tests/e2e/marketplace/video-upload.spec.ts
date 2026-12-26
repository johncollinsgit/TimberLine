import {test, expect, type Page} from '@playwright/test';
import {createServer, type IncomingMessage} from 'node:http';
import {createHash} from 'node:crypto';
import {readFileSync} from 'node:fs';
import {once} from 'node:events';
import {extname, join, resolve, sep} from 'node:path';

async function readBytes(req: IncomingMessage) {
    const chunks: Buffer[] = [];
    for await (const chunk of req) chunks.push(chunk);
    return Buffer.concat(chunks);
}

async function checkRecovery(page: Page, raw: boolean, interruption: 'disconnect' | 'pause' | 'timeout' | 'signed-out' | 'changed-draft' | 'changed-account' = 'disconnect', capture?: string, replacement?: Buffer) {
    const video = Buffer.concat([readFileSync('public/images/public-site/everbranch-studio-hero-loop.mp4'), Buffer.alloc(1400000)]);
    const sha256 = (input: Uint8Array | string) => createHash('sha256').update(input).digest('hex');
    const parts = new Map<number, Buffer>();
    const visits: number[] = [];
    const errors: string[] = [];
    const html = readFileSync('storage/framework/testing/marketplace-console/video-editor.html', 'utf8');
    let saved = false;
    let interrupted = false;
    let signedIn = false;
    const renewing = ['signed-out', 'changed-draft', 'changed-account'].includes(interruption);
    let fingerprint = '';
    const uploadPaths: string[] = [];
    const cancelledPaths: string[] = [];
    const publicRoot = resolve('public') + sep;
    const mediaTypes: Record<string, string> = {'.avif':'image/avif','.css':'text/css','.jpg':'image/jpeg','.png':'image/png',
        '.svg':'image/svg+xml','.webp':'image/webp','.woff2':'font/woff2'};
    let origin: string;

    // Read requests from the actual wire. WebKit debugging APIs omit binary file parts.
    const server = createServer(async (req, res) => {
        try {
            const path = new URL(req.url!, origin).pathname;
            if (path === '/account' && req.method === 'GET') {
                signedIn = true;
                res.writeHead(200, {'Content-Type':'text/html'}).end('<p>Signed in to the test shop.</p>');
                return;
            }
            if (path === '/qa/video' || /^\/maker\/\d+\/studio\/new$/.test(path)) {
                let editor = html.replaceAll('https://marketsandmakers.test', origin).replaceAll('http://localhost', origin);
                if (renewing && path !== '/qa/video') {
                    if (!signedIn) { res.writeHead(403).end(); return; }
                    editor = editor.replace(/(name="_token" value=")[^"]+/,'$1renewed-studio-session')
                        .replace(/name="revision" value="0"/, interruption === 'changed-draft' ? 'name="revision" value="1"' : '$&')
                        .replace(/data-draft-scope="\d+:/, interruption === 'changed-account' ? 'data-draft-scope="999:' : '$&');
                }
                // Keep all traffic local without proxying binary uploads through WebKit's debugger.
                res.writeHead(200, {
                    'Content-Type':'text/html',
                    'Content-Security-Policy': "default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; media-src 'self' blob:; img-src 'self' data: blob:; form-action 'self'; base-uri 'self'",
                }).end(editor);
                return;
            }
            if (/^\/build\/assets\/[\w.-]+\.(css|js)$/.test(path)) {
                const asset = readFileSync(join('public',path));
                res.writeHead(200, {'Content-Type':path.endsWith('.js') ? 'application/javascript' : 'text/css'}).end(asset);
                return;
            }
            if (/^\/(?:images\/marketplace|brand)\/[\w./-]+$/.test(path)) {
                const file = resolve('public', '.'+path);
                const mime = mediaTypes[extname(file)];
                if (file.startsWith(publicRoot) && mime) {
                    try {
                        const asset = readFileSync(file);
                        res.writeHead(200, {'Content-Type':mime}).end(asset);
                    } catch { res.writeHead(404).end(); }
                    return;
                }
            }
            if (req.method === 'DELETE' && path === uploadPaths[0]) {
                expect(replacement).toBeDefined();
                cancelledPaths.push(path);
                parts.clear();
                res.writeHead(200, {'Content-Type':'application/json'}).end('{"cancelled":true}');
                return;
            }
            if (req.method !== 'POST') {
                res.writeHead(404).end();
                return;
            }
            const bytes = await readBytes(req);
            const size = bytes.length;
            const match = path.match(/\/parts\/(\d+)$/);
            const fields = match && raw ? null : await new Response(new Uint8Array(bytes), {
                headers: {'Content-Type': String(req.headers['content-type'])},
            }).formData();
            if (match) {
                const i = Number(match[1]);
                if (renewing && i === 1 && !signedIn) { res.writeHead(419).end(); return; }
                if (signedIn) expect(req.headers['x-csrf-token']).toBe('renewed-studio-session');
                const part = raw ? bytes : Buffer.from(await (fields!.get('part') as File).arrayBuffer());
                const checksum = raw ? req.headers['x-chunk-sha256'] : fields!.get('checksum');
                expect(part.length).toBeLessThanOrEqual(1048576);
                expect(size).toBeLessThan(2 * 1048576);
                const source = replacement && uploadPaths.length > 1 ? replacement : video;
                expect(checksum).toBe(sha256(source.subarray(i * 1048576, (i + 1) * 1048576)));
                expect(checksum).toBe(sha256(part));
                visits.push(i);
                if (!renewing && i === 1 && !interrupted) {
                    interrupted = true;
                    res.writeHead(419, {'Content-Type':'application/json'}).end('{"message":"Sign in again."}');
                    return;
                }
                parts.set(i, part);
                // The server has the bytes, even if the browser never receives the acknowledgement.
                if (!renewing && visits.length === 1) {
                    if (interruption === 'disconnect') req.socket.destroy();
                    return;
                }
            } else if (path.endsWith('/finish')) {
                expect(sha256(Buffer.concat([...parts.values()]))).toBe(sha256(replacement ?? video));
                expect(sha256([...parts.values()].map(sha256).join(''))).toBe(fingerprint);
            } else if (path.includes('/uploads/')) {
                const expectedVideo = uploadPaths.length ? (replacement ?? video) : video;
                if (replacement && uploadPaths.length) expect(cancelledPaths).toEqual([uploadPaths[0]]);
                uploadPaths.push(path);
                expect(Number(fields!.get('size'))).toBe(expectedVideo.length);
                fingerprint = String(fields!.get('fingerprint'));
            } else if (/\/maker\/\d+\/studio$/.test(path)) {
                expect(size).toBeLessThan(10000);
                expect(fields!.get('source_upload_id')).toMatch(/^[a-f\d-]{36}$/);
                expect(fields!.has('source')).toBe(false);
                expect(fields!.get('action')).toBe('draft');
                expect(fields!.get('title')).toBe('Chunked video test');
                if (signedIn) expect(fields!.get('_token')).toBe('renewed-studio-session');
                saved = true;
                res.writeHead(200, {'Content-Type':'text/html'}).end('<p>Draft saved</p>');
                return;
            } else {
                res.writeHead(404).end();
                return;
            }
            res.writeHead(200, {'Content-Type':'application/json'}).end(JSON.stringify({
                state:path.endsWith('/finish') ? 'ready' : 'receiving', next_index:parts.size, chunk_bytes:1048576, raw_chunks:raw,
            }));
        } catch (error) {
            errors.push(req.url + ': ' + String(error));
            if (!res.headersSent) res.writeHead(422);
            res.end();
        }
    });
    server.listen(0,'127.0.0.1');
    await once(server,'listening');
    const address = server.address();
    if (!address || typeof address === 'string') throw Error('Missing HTTP test port');
    origin = 'http://127.0.0.1:' + address.port;
    try {
        page.on('pageerror', error => errors.push(error.message));
        if (interruption === 'timeout') await page.clock.install();
        await page.goto(origin+'/qa/video');
        await page.locator('[data-video-file]').setInputFiles({name:'workshop.mp4',mimeType:'video/mp4',buffer:video});
        await page.getByLabel('Title',{exact:true}).fill('Chunked video test');
        await page.getByRole('button',{name:'Save draft'}).click();
        if (!renewing && interruption !== 'disconnect') {
            await expect.poll(() => parts.size).toBe(1);
            if (interruption === 'pause') {
                const pause = page.getByRole('button',{name:'Pause upload',exact:true});
                await expect(pause).toBeInViewport();
                if (capture) await page.screenshot({path:capture+'-uploading.png',animations:'disabled',scale:'css'});
                await pause.click();
                await expect(page.getByText('Upload paused.',{exact:true})).toBeVisible();
                const resume = page.getByRole('button',{name:'Resume upload',exact:true});
                await expect(resume).toBeFocused();
                await expect(page.getByLabel('Title',{exact:true})).toHaveValue('Chunked video test');
                expect(visits).toEqual([0]);
                expect(saved).toBe(false);
                if (capture) await page.screenshot({path:capture+'-paused.png',animations:'disabled',scale:'css'});
                await resume.click();
            } else {
                await page.clock.fastForward(45_001);
            }
        }
        if (renewing) {
            await expect(page.getByText('Your video and edits are still here.', {exact:false})).toBeVisible();
            expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
            if (capture) {
                await page.screenshot({path:capture + '.png', animations:'disabled'});
            }
            const opened = page.waitForEvent('popup');
            await page.getByRole('link',{name:'Sign in (new tab)'}).click();
            const account = await opened;
            await expect(account.getByText('Signed in to the test shop.')).toBeVisible();
            await account.close();
            await expect(page.getByLabel('Title',{exact:true})).toHaveValue('Chunked video test');
            await expect(page.locator('[data-video-file]')).toHaveValue(/workshop\.mp4$/);
            await page.getByRole('button',{name:'Retry upload'}).click();
            if (interruption === 'changed-account') {
                await expect(page.getByRole('link',{name:'Sign in (new tab)'})).toBeVisible();
                expect(uploadPaths).toHaveLength(1);
                expect(visits).toEqual([0]);
                expect(saved).toBe(false);
                expect(errors).toEqual([]);
                return;
            }
            if (interruption === 'changed-draft') {
                const current = page.getByRole('link',{name:'Open current draft'});
                await expect(current).toBeVisible();
                await expect(current).toHaveAttribute('target','_blank');
                await expect(page.getByText('This draft changed in another tab.',{exact:false})).toBeVisible();
                expect(uploadPaths).toHaveLength(1);
                expect(visits).toEqual([0]);
                expect(saved).toBe(false);
                expect(errors).toEqual([]);
                return;
            }
        } else {
            const reopen = page.getByRole('link',{name:'Reopen editor'});
            // Surface wire errors here instead of timing out on a link the editor cannot offer.
            await expect.poll(async () => errors.length ? errors.join('\n') : await reopen.isVisible(), {timeout: 20_000}).toBe(true);
            await reopen.click();
            expect(parts.size).toBe(1);
            await expect(page.getByLabel('Title',{exact:true})).toHaveValue('Chunked video test');
            await expect(page.getByText('Select the same video to continue.',{exact:false})).toBeVisible();
            await page.locator('[data-video-file]').setInputFiles({name:'workshop.mp4',mimeType:'video/mp4',buffer:replacement ?? video});
            await page.getByRole('button',{name:'Save draft'}).click();
        }
        await expect.poll(() => errors.length ? errors.join('\n') : saved).toBe(true);
        await expect(page.getByText('Draft saved')).toBeVisible();
        expect(visits).toEqual(renewing ? [0,1,2] : replacement ? [0,0,1,0] : interruption === 'pause' ? [0,1,1,2] : [0,0,1,1,2]);
        expect(uploadPaths).toHaveLength(interruption === 'pause' ? 3 : 2);
        expect(new Set(uploadPaths).size).toBe(replacement ? 2 : 1);
    } finally {
        server.closeAllConnections();
        await new Promise<void>(done => server.close(() => done()));
    }
}

test('a maker can renew their session and resume the same video from its last verified part', async ({page, browserName}) => {
    const capture = process.env.STUDIO_RECOVERY_CAPTURE;
    await checkRecovery(page, false, 'signed-out', capture ? capture+'-'+browserName : undefined);
});

test('a renewed session never uploads over a newer version of the draft', async ({page}) => {
    await checkRecovery(page, true, 'changed-draft');
});

test('a renewed session never applies the previous account’s edits to a different account', async ({page}) => {
    await checkRecovery(page, true, 'changed-account');
});

test('a stalled upload can pause and resume from the parts already received', async ({page}, info) => {
    const capture = process.env.MAKER_UPLOAD_CAPTURE;
    await checkRecovery(page, true, 'pause', capture ? `${capture}-${info.project.name}` : undefined);
});

test('an upload request that never answers retries the same part after its timeout', async ({page}) => {
    await checkRecovery(page, true, 'timeout');
});

for (const raw of [false, true]) {
    test(`maker video recovers details and retries an interrupted ${raw ? 'raw' : 'multipart'} upload`, async ({page}) => {
        await checkRecovery(page, raw);
    });
}

test('replacing an interrupted upload releases its slot before staging the new clip', async ({page}) => {
    const replacement = readFileSync('tests/e2e/marketplace/fixtures/motion.mp4');
    expect(replacement.length).toBeLessThan(1024 * 1024 - 16384);
    await checkRecovery(page, true, 'disconnect', undefined, replacement);
});

test('a maker can download a camera recording and reattach it after reloading Studio', async ({page}, testInfo) => {
    await page.route('**/*', route => new URL(route.request().url()).hostname === '127.0.0.1' ? route.continue() : route.abort());
    await page.setExtraHTTPHeaders({'X-Marketplace-Video':'editor'});
    await page.addInitScript(() => {
        // Keep camera permission and media bytes isolated from the device.
        Object.defineProperty(navigator, 'mediaDevices', {value:{getUserMedia:async () => ({getTracks:() => []})}});
        Object.defineProperty(HTMLMediaElement.prototype, 'srcObject', {configurable:true, writable:true, value:null});
        class FixtureRecorder extends EventTarget {
            static isTypeSupported(type: string) { return type === 'video/mp4'; }
            state = 'inactive';
            start() { this.state = 'recording'; }
            async stop() {
                this.state = 'inactive';
                const data = await (await fetch('/qa/motion.mp4')).blob();
                this.dispatchEvent(Object.assign(new Event('dataavailable'), {data}));
                this.dispatchEvent(new Event('stop'));
            }
        }
        Object.defineProperty(window, 'MediaRecorder', {value:FixtureRecorder});
    });
    const writes: string[] = [];
    page.on('request', request => { if (request.method() === 'POST') writes.push(request.url()); });
    await page.goto('/qa/video');
    await page.getByRole('button',{name:'Record with camera'}).click();
    await page.getByRole('button',{name:'Finish recording'}).click();
    await expect(page.locator('[data-video-file]')).toHaveValue(/maker-recording\.mp4$/);
    await page.getByLabel('Title',{exact:true}).fill('Morning at the pottery wheel');
    if (process.env.MAKER_CAMERA_CAPTURE) {
        await page.locator('.studio-preview').evaluate(preview => preview.scrollIntoView({block:'center'}));
        await page.screenshot({path:process.env.MAKER_CAMERA_CAPTURE + '-' + testInfo.project.name + '.png', animations:'disabled'});
    }
    const link = page.getByRole('link',{name:'Download recording'});
    await expect(link).toBeVisible();
    await expect(link).toHaveAttribute('href', /^blob:/);
    const [download] = await Promise.all([page.waitForEvent('download'), link.click()]);
    expect(download.suggestedFilename()).toBe('maker-recording.mp4');
    const recording = readFileSync((await download.path())!);
    expect(recording.equals(readFileSync('tests/e2e/marketplace/fixtures/motion.mp4'))).toBe(true);
    await page.reload();
    await expect(page.getByLabel('Title',{exact:true})).toHaveValue('Morning at the pottery wheel');
    await expect(page.getByText('Select the same video to continue.',{exact:false})).toBeVisible();
    await expect(link).toBeHidden();
    await page.locator('[data-video-file]').setInputFiles({name:download.suggestedFilename(),mimeType:'video/mp4',buffer:recording});
    await expect(page.locator('[data-source-preview]')).toHaveAttribute('src', /^blob:/);
    await expect(page.getByText('Select the same video to continue.',{exact:false})).toBeHidden();
    expect(writes).toEqual([]);
});
