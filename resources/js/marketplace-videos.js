import './marketplace-feed.js';
import './marketplace-clip-community.js';
import {mountClips} from './marketplace-clips.js';
import {mountFilm} from './marketplace-film.js';
import {mountTranscript} from './marketplace-transcript.js';
import '../css/marketplace-videos.css';
import '../css/marketplace-theater.css';
import '../css/marketplace-watch-header.css';
import {attachSocialImporter} from './marketplace-social-import.js';
import {attachStudioImporter} from './marketplace-studio-package.js';
import {attachVideoUpload} from './marketplace-video-upload.js';
import {mountVideoDraft} from './marketplace-video-draft.js';
import {mountVideoStudio} from './marketplace-video-studio.js';
import '../css/marketplace-video-studio.css';

import {recordPlay} from './marketplace-video-engagement.js';
import {mountWatchReturn} from './marketplace-watch-return.js';

mountWatchReturn();

let lead;
function mountStage(stage) {
    const film = mountFilm(stage, () => recordPlay(stage));
    if (film?.startMuted) lead = film;
}

for (const stage of document.querySelectorAll('[data-film-stage]')) {
    if (!stage.closest('[data-clip]')) mountStage(stage);
}

const makerFeed = document.querySelector('#feed[data-feed-page]');
if (makerFeed) {
    import('./marketplace-feed-scroll.js').then(({mountFeed}) => mountFeed(makerFeed, mountStage));
    if (makerFeed.matches('.stories-stream') && document.documentElement.hasAttribute('data-basket-preview')) {
        import('./marketplace-stories.js');
        if (makerFeed.hasAttribute('data-story-playback')) {
            import('./marketplace-story-playback.js').then(({mountStoryPlayback}) => mountStoryPlayback(makerFeed, recordPlay));
        }
    }
}

for (const detail of document.querySelectorAll('[data-film-detail]')) mountTranscript(detail);

const watchLibrary = document.querySelector('[data-watch-library]');
if (watchLibrary) {
    import('./marketplace-watch.js').then(({mountWatch}) => {
        // Install consent-aware playback position listeners before metadata arrives.
        const ready = mountWatch(watchLibrary);
        lead?.startMuted();
        return ready;
    });
}

const theater = document.querySelector('.cinema');
if (theater) {
    const menus = theater.querySelectorAll('.cinema-bar > nav > details, .cinema-share');
    for (const menu of menus) {
        menu.addEventListener('toggle', () => {
            if (!menu.open) return;
            for (const other of menus) if (menu !== other) other.open = false;
            menu.querySelector('input[type="search"]')?.focus();
        });
    }
    document.addEventListener('click', e => {
        for (const menu of menus) if (menu.open && !menu.contains(e.target)) menu.open = false;
    });
    document.addEventListener('keydown', e => {
        if (e.key !== 'Escape') return;
        for (const menu of menus) if (menu.open) {
            menu.open = false;
            menu.querySelector('summary').focus();
        }
    });
}

const clips = document.querySelector('[data-clips]');
if (clips) mountClips(clips, recordPlay);

const editor = document.querySelector('[data-video-editor]');
if (editor) {
    attachStudioImporter(editor);
    attachSocialImporter(editor);
    const file = editor.querySelector('[data-video-file]');
    const preview = editor.querySelector('[data-source-preview]');
    const status = editor.querySelector('[data-record-status]');
    const download = editor.querySelector('[data-download-recording]');
    let previewUrl;
    function showFile() {
        editor.elements.source_sha256.value = '';
        download.hidden = true;
        download.removeAttribute('href');
        if (previewUrl) URL.revokeObjectURL(previewUrl);
        if (!file.files.length) return;
        previewUrl = URL.createObjectURL(file.files[0]);
        preview.src = previewUrl;
        preview.hidden = false;
    }
    file.addEventListener('change', showFile);
    for (const control of editor.querySelectorAll('[data-trim]')) {
        control.hidden = false;
        control.addEventListener('click', () => {
            if (Number.isFinite(preview.duration)) {
                const field = editor.elements[control.dataset.trim];
                field.value = Math.floor(preview.currentTime);
                field.dispatchEvent(new Event('input', {bubbles: true}));
            }
        });
    }
    const importVtt = editor.querySelector('[data-vtt-import]');
    importVtt.hidden = false;
    importVtt.querySelector('input').addEventListener('change', async (event) => {
        const selected = event.target.files[0];
        if (!selected) return;
        if (selected.size > 1_000_000) { status.textContent = 'Captions must be under 1 MB.'; return; }
        const text = (await selected.text()).replace(/^\uFEFF/, '').replace(/\r\n?/g, '\n');
        editor.elements.captions.value = /\.srt$/i.test(selected.name)
            ? 'WEBVTT\n\n' + text.replace(/^(\d{2}:\d{2}:\d{2}),(\d{3})\s+-->\s+(\d{2}:\d{2}:\d{2}),(\d{3})/gm, '$1.$2 --> $3.$4')
            : text;
        editor.elements.captions.dispatchEvent(new Event('input', {bubbles: true}));
    });
    const add = editor.querySelector('[data-add-tag]');
    const rows = editor.querySelector('[data-tag-list]');
    add.hidden = rows.children.length >= 12;
    function addTagRow() {
        const position = rows.children.length;
        if (position >= 12) return;
        const row = rows.lastElementChild.cloneNode(true);
        for (const field of row.querySelectorAll('input, select')) {
            field.name = field.name.replace(/tags\[\d+\]/, 'tags[' + position + ']');
            field.value = '';
        }
        rows.append(row);
        add.hidden = rows.children.length >= 12;
        return row;
    }
    add.addEventListener('click', () => addTagRow()?.querySelector('select').focus());

    const record = editor.querySelector('[data-record]');
    const stop = editor.querySelector('[data-stop]');
    const media = navigator.mediaDevices;
    if (media?.getUserMedia && window.MediaRecorder && window.DataTransfer) {
        let recorder;
        let stream;
        let recording = false;
        const stopTracks = () => stream?.getTracks().forEach(track => track.stop());
        record.hidden = false;
        record.addEventListener('click', async () => {
            record.disabled = true;
            let chunks = [];
            let size = 0;
            let oversized = false;
            const maxBytes = Number(editor.dataset.maxMb) * 1024 * 1024;
            try {
                stream = await media.getUserMedia({video: {facingMode: {ideal: 'environment'}}, audio: true});
                const type = ['video/mp4', 'video/webm;codecs=vp8,opus', 'video/webm'].find(t => MediaRecorder.isTypeSupported(t));
                if (!type) throw new Error('Unsupported recording format');
                recorder = new MediaRecorder(stream, {mimeType: type});
                const mime = type.split(';')[0];
                recorder.addEventListener('dataavailable', event => {
                    size += event.data.size;
                    if (size > maxBytes) {
                        oversized = true;
                        chunks = [];
                        if (recorder.state === 'recording') recorder.stop();
                    } else if (!oversized) chunks.push(event.data);
                });
                recorder.addEventListener('stop', () => {
                    stopTracks();
                    preview.srcObject = null;
                    preview.muted = false;
                    preview.controls = true;
                    stop.hidden = true;
                    record.disabled = false;
                    recording = false;
                    file.disabled = false;
                    if (oversized || !size) {
                        download.hidden = !download.hasAttribute('href');
                        status.textContent = oversized
                            ? 'Recording exceeded the upload limit. Record a shorter clip or upload a video.'
                            : 'The camera saved no footage. Record again or upload a video.';
                        return;
                    }
                    const transfer = new DataTransfer();
                    const extension = mime === 'video/mp4' ? 'mp4' : 'webm';
                    transfer.items.add(new File(chunks, 'maker-recording.' + extension, {type: mime}));
                    file.files = transfer.files;
                    file.dispatchEvent(new Event('change'));
                    download.href = previewUrl;
                    download.download = file.files[0].name;
                    download.hidden = false;
                    status.textContent = 'Recording ready. Download a copy before leaving Studio.';
                }, {once: true});
                recorder.start(1000);
                recording = true;
                download.hidden = true;
                file.disabled = true;
                preview.srcObject = stream;
                preview.hidden = false;
                preview.muted = true;
                preview.controls = false;
                preview.play().catch(() => {});
                stop.hidden = false;
                status.textContent = 'Recording video and audio…';
            } catch {
                stopTracks();
                record.disabled = false;
                status.textContent = 'Camera recording is unavailable. Use the file picker to choose or record a video on your device.';
            }
        });
        stop.addEventListener('click', () => {
            if (recorder?.state === 'recording') recorder.stop();
        });
        editor.addEventListener('submit', event => {
            if (recording) { event.preventDefault(); status.textContent = 'Finish the recording before saving.'; }
        });
        window.addEventListener('pagehide', stopTracks);
    }
    const draft = mountVideoDraft(editor, addTagRow);
    mountVideoStudio(editor);
    attachVideoUpload(editor, draft);
}
