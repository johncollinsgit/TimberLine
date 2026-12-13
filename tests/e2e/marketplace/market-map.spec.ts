import { expect, test, type Page } from '@playwright/test';
import { readFileSync } from 'node:fs';

// Exercise both branches offline. Never send a key, location or address to a provider.
async function directory(page: Page, google: boolean) {
    const source = readFileSync('storage/framework/testing/marketplace-console/public-markets.html', 'utf8');
    await page.route('**/*', async route => {
        const url = new URL(route.request().url());
        if (url.hostname === 'maps.googleapis.com' && google) {
            return route.fulfill({contentType: 'text/javascript', body: providerDouble});
        }
        if (url.hostname !== '127.0.0.1') return route.abort();
        if (url.pathname !== '/markets') return route.continue();
        const html = source.replaceAll('https://marketsandmakers.test', url.origin).replaceAll('http://localhost', url.origin)
            .replace('data-market-directory', 'data-market-directory data-google-maps="qa-key"')
            .replace('</body>', editor + '</body>');
        return route.fulfill({contentType: 'text/html', body: html});
    });
    await page.goto('/markets');
}

const editor = [
    '<div data-location-editor data-google-maps="qa-key" data-map-id="qa-map">',
    '<input name="address"><button data-find-address hidden>Find address</button>',
    '<button data-find-position hidden>Use my location</button><div data-venue-map class="venue-pin-map"></div>',
    '<div data-pin-status></div><input name="latitude" type="number" step="any">',
    '<input name="longitude" type="number" step="any"></div>',
].join('');

test('a failed Google script keeps the directory, entrance pin and manual editing usable', async ({page}) => {
    await directory(page, false);
    await expect(page.locator('[data-market-map]')).toHaveAttribute('data-provider', 'osm');
    await expect(page.locator('[data-locate]').first()).toBeVisible();
    const canvas = page.locator('[data-venue-map]');
    await expect(canvas).toHaveAttribute('data-provider', 'osm');
    await canvas.click({position:{x:120,y:90}});
    await expect(page.locator('[name=latitude]')).not.toHaveValue('');
    await expect(page.locator('[name=longitude]')).not.toHaveValue('');
    await page.locator('[name=address]').fill('Another town');
    await expect(page.locator('[name=latitude]')).toHaveValue('');
    await expect(page.locator('[name=longitude]')).toHaveValue('');
});

test('Google search centers on a place and the organizer can adjust the matched entrance', async ({page,isMobile}) => {
    await directory(page, true);
    await expect(page.locator('[data-market-map]')).toHaveAttribute('data-provider','google');
    if (isMobile) await page.getByRole('button', {name:'Map',exact:true}).click();
    await expect(page.locator('[data-market-pin]').first()).toBeVisible();
    await page.locator('[name=address]').fill('33 East Street');
    await page.locator('[data-find-address]').click();
    await expect(page.locator('[name=latitude]')).toHaveValue('34.852300');
    await page.locator('[data-venue-map]').click();
    await expect(page.locator('[name=longitude]')).toHaveValue('-82.410000');
    if (isMobile) await page.getByRole('button', {name:'List',exact:true}).click();
    await page.locator('#market-search').fill('Greenville');
    await page.locator('[data-near-place]').click();
    await expect(page).toHaveURL(/near=1&south=34.490000/);
    await expect(page.locator('[data-event-address]').first()).toContainText('mi from search center');
});

const providerDouble = [
    'window.google = { maps: {',
    'Map: class { constructor(el) {this.el = el} setZoom(){} getZoom(){return 9} setCenter(){} fitBounds(){}',
    'addListener(event,cb){this.el.addEventListener(event,()=>cb({latLng:{lat:()=>34.87,lng:()=>-82.41}}))} },',
    'importLibrary(){return {AdvancedMarkerElement:class { addListener(){} }}},',
    'InfoWindow: class { close(){} }, LatLngBounds: class {extend(){}}, LatLng: class {},',
    'OverlayView: class { static preventMapHitsAndGesturesFrom(){} setMap(map){this.map=map; this.onAdd()}',
    'getPanes(){return {overlayMouseTarget:this.map.el}} getProjection(){return {fromLatLngToDivPixel:()=>({x:100,y:120})}} },',
    'Geocoder: class { geocode(){return {results:[{formatted_address:"33 East Street",geometry:{location:{lat:()=>34.8523,lng:()=>-82.4}}}]}} },',
    'event:{trigger(){},addListenerOnce(_,event,callback){setTimeout(callback,0)}}',
    '}};window.marketDirectoryReady();',
].join('\n');
