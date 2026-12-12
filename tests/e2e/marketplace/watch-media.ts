import type {Route} from '@playwright/test';
import {readFileSync} from 'node:fs';

// Windows WebKit can load this file outside the routing layer. Chromium needs
// byte ranges to seek to a shared moment before the whole film has loaded.
// An actual AAC track exercises the unmute policy across the feed.
export const watchMedia = '/media/green-shield-fleet-demo.mp4';

export function serveWatchMedia(route: Route) {
    const bytes = readFileSync('public' + watchMedia);
    const range = route.request().headers().range?.match(/^bytes=(\d+)-(\d*)$/);
    if (!range) return route.fulfill({body:bytes, contentType:'video/mp4'});
    const start = Number(range[1]);
    const end = range[2] ? Math.min(bytes.length - 1, Number(range[2])) : bytes.length - 1;
    return route.fulfill({
        status:206, contentType:'video/mp4', body:bytes.subarray(start, end + 1),
        headers:{'accept-ranges':'bytes', 'content-range':'bytes ' + start + '-' + end + '/' + bytes.length},
    });
}
