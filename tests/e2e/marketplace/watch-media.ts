import {expect, type Locator, type Page} from '@playwright/test';

export type WatchFixture = 'editor' | 'player' | 'youtube' | 'navigation' | 'inline' | 'shorts';

// Request browser-compatible sources from the loopback server. Media loaders
// can run outside Playwright's routing process, especially in WebKit.
export async function configureWatchFixture(page: Page, name: WatchFixture) {
    const linuxWebKit = process.platform === 'linux' && page.context().browser()?.browserType().name() === 'webkit';
    await page.setExtraHTTPHeaders({
        'X-Marketplace-Video': name,
        'X-Marketplace-Codec': linuxWebKit ? 'webm' : 'mp4',
    });
}

export async function expectPlayback(video: Locator) {
    await expect.poll(() => video.evaluate((v: HTMLVideoElement) => !v.paused && v.currentTime > 0 ? 'playing' : {
        ready:v.readyState, network:v.networkState, src:v.currentSrc, paused:v.paused, error:v.error?.message,
        mp4:v.canPlayType('video/mp4'), webm:v.canPlayType('video/webm'),
    }), {timeout:12000}).toBe('playing');
}
