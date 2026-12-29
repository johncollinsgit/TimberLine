// One preference per open feed. A new page always starts muted.
export function shortsPlayback() {
    let muted = true;
    let volume;
    let lastAudible = 1;
    let captions;
    const browserMuted = new WeakSet();
    const pending = new WeakMap();

    function isMuted(video) {
        return video ? video.muted || video.volume === 0 : muted || volume === 0;
    }

    function applyVolume(video) {
        if (volume === undefined || video.volume === volume) return;
        // Some phones reserve the volume level for their hardware buttons.
        try { video.volume = volume; } catch { /* The mute switch still works. */ }
    }

    function rememberSound(video) {
        // Autoplay policy is temporary. Do not treat its volumechange as a viewer choice.
        if (browserMuted.has(video) && video.muted) return;
        browserMuted.delete(video);
        muted = isMuted(video);
        volume = video.volume;
        if (volume > 0) lastAudible = volume;
    }

    function remember(video) {
        rememberSound(video);
        const track = video.textTracks[0];
        // The custom player draws cues for hidden tracks. Native players use showing.
        if (track) captions = track.mode !== 'disabled';
    }

    function apply(video) {
        browserMuted.delete(video);
        applyVolume(video);
        video.muted = muted;
        // Honor system caption preferences until the first captioned clip.
        const track = video.textTracks[0];
        if (track && captions !== undefined && (track.mode !== 'disabled') !== captions) {
            track.mode = captions ? 'showing' : 'disabled';
        }
    }

    function toggle(video) {
        pending.delete(video);
        browserMuted.delete(video);
        muted = !isMuted(video);
        if (!muted && video.volume === 0) {
            volume = lastAudible;
            applyVolume(video);
        }
        video.muted = muted;
    }

    async function play(video, current) {
        const attempt = Symbol();
        const startedMuted = isMuted(video);
        pending.set(video, attempt);
        try {
            await video.play();
        } catch (error) {
            if (error.name === 'AbortError' && pending.get(video) === attempt) return 'interrupted';
            if (error.name !== 'NotAllowedError' || startedMuted || pending.get(video) !== attempt || !current() || isMuted(video)) return;
            browserMuted.add(video);
            video.muted = true;
            // The browser may require a tap even when muted. Keep native controls visible.
            try { await video.play(); } catch { /* wait for a tap */ }
        }
    }

    return {apply, isMuted, play, remember, rememberSound, toggle};
}
