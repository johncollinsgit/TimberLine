import { expect, test, type Page } from '@playwright/test';
import { readFileSync } from 'node:fs';

// Exercise both branches offline. Never send a key, location or address to a provider.
async function directory(page: Page, google: boolean, places = false, includeEditor = true, gate?: Promise<void>) {
    const source = readFileSync('storage/framework/testing/marketplace-console/public-markets.html', 'utf8');
    await page.route('**/*', async route => {
        const url = new URL(route.request().url());
        if (url.hostname === 'maps.googleapis.com' && google) {
            if (gate) await gate;
            return route.fulfill({contentType: 'text/javascript', body: providerDouble});
        }
        if (url.hostname !== '127.0.0.1') return route.abort();
        if (url.pathname !== '/markets') return route.continue();
        const html = source.replaceAll('https://marketsandmakers.test', url.origin).replaceAll('http://localhost', url.origin)
            .replace('data-market-directory', 'data-market-directory data-google-maps="qa-key"')
            .replace('</body>', (includeEditor ? editor : '') + '</body>')
            .replaceAll('data-google-maps="qa-key"', places ? 'data-google-maps="qa-key" data-places-enabled' : 'data-google-maps="qa-key"');
        return route.fulfill({contentType: 'text/html', body: html});
    });
    await page.goto('/markets');
}

const editor = [
    '<div data-location-editor data-google-maps="qa-key" data-map-id="qa-map">',
    '<input name="address"><button data-find-address hidden>Pin address</button>',
    '<button data-start-places hidden>Find a place</button><div data-place-search hidden></div>',
    '<button data-find-position hidden>Use my location</button><div data-venue-map class="venue-pin-map"></div>',
    '<div data-pin-status></div><input name="latitude" type="number" step="any">',
    '<input name="longitude" type="number" step="any"></div>',
].join('');

test('a failed Google script keeps the directory, entrance pin and manual editing usable', async ({page}) => {
    await directory(page, false);
    await page.locator('.market-options summary').first().click();
    await expect(page.locator('[data-locate]').first()).toBeVisible();
    await page.locator('[data-map-view]').click();
    await expect(page.locator('[data-market-map]')).toHaveAttribute('data-provider', 'osm');
    const canvas = page.locator('[data-venue-map]');
    await expect(canvas).toHaveAttribute('data-provider', 'osm');
    await canvas.click({position:{x:120,y:90}});
    await expect(page.locator('[name=latitude]')).not.toHaveValue('');
    await expect(page.locator('[name=longitude]')).not.toHaveValue('');
    await page.locator('[name=address]').fill('Another town');
    await expect(page.locator('[name=latitude]')).toHaveValue('');
    await expect(page.locator('[name=longitude]')).toHaveValue('');
});

test('adjacent market pins straddling a grid boundary share one clickable cluster', async ({page}) => {
    // Place targets 18 pixels apart on opposite sides of the old grid boundary.
    await page.addInitScript(() => Object.assign(window, {qaMarketBoundary: true}));
    await directory(page, true, false, false);
    await page.locator('[data-map-view]').click();
    const cluster = page.getByRole('button', {name:'Zoom into 2 market locations'});
    await expect(cluster).toBeVisible();
    await cluster.click();
    await expect(page.locator('[data-market-map]')).toHaveAttribute('data-zoom','11');
});

test('Google search centers on a place and the organizer can adjust the matched entrance', async ({page}) => {
    await directory(page, true);
    await page.getByRole('button', {name:'Map',exact:true}).click();
    await expect(page.locator('[data-market-map]')).toHaveAttribute('data-provider','google');
    await expect(page.locator('[data-market-pin]').first()).toBeVisible();
    await expect(page.getByRole('button', {name:'Zoom into 2 market locations'})).toHaveClass(/market-cluster/);
    await page.locator('[name=address]').fill('33 East Street');
    await page.locator('[data-find-address]').click();
    await expect(page.locator('[name=latitude]')).toHaveValue('34.852300');
    await page.locator('[data-venue-map]').click();
    await expect(page.locator('[name=longitude]')).toHaveValue('-82.410000');
    await page.getByRole('button', {name:'List',exact:true}).click();
    await page.locator('#market-search').fill('Greenville');
    await page.locator('[data-near-place]').click();
    await expect(page).toHaveURL(/near=1&south=34.487681/);
    await expect(page).toHaveURL(/distance=25/);
    await expect(page.locator('[data-event-address]').first()).toContainText('mi from search center');
});

test('opt-in Places fills a venue and the directory can change its radius without exposing the query', async ({page}) => {
    await directory(page,true,true);
    const venue = page.locator('[data-location-editor]');
    const markets = page.locator('[data-market-directory]');
    await venue.locator('[name=address]').fill('Manual address');
    await expect(page.locator('qa-place')).toHaveCount(0);
    await venue.locator('[data-start-places]').click();
    await venue.locator('qa-place button').click();
    await expect(venue.locator('[name=address]')).toHaveValue('42 River Road');
    await expect(venue.locator('[name=latitude]')).toHaveValue('34.852322');
    await venue.locator('[name=address]').fill('Another address');
    await expect(venue.locator('[name=latitude]')).toHaveValue('');
    await markets.locator('#market-search').fill('Private sample venue');
    await markets.locator('[data-radius]').selectOption('10');
    await markets.locator('[data-start-places]').click();
    await markets.locator('qa-place button').click();
    await expect(page).toHaveURL(/distance=10/);
    expect(page.url()).not.toMatch(/Private|River|34\.852322/);
    expect(new URL(page.url()).searchParams.get('south')).toBe('34.705072');
    await markets.locator('[data-radius]').selectOption('5');
    await expect(page).toHaveURL(/distance=5$/);
    await expect(markets.locator('[data-event-address]').first()).toContainText('mi from search center');
});

test('a Places failure keeps manual address and geocoding controls', async ({page}) => {
    await directory(page,true,true);
    const markets = page.locator('[data-market-directory]');
    await markets.locator('[data-start-places]').click();
    await markets.locator('qa-place').dispatchEvent('gmp-error');
    await expect(markets.locator('[data-near-place]')).toBeVisible();
    await expect(markets.locator('[data-start-places]')).toBeHidden();
    await expect(markets.locator('#market-search')).toBeEditable();
});

test('listing markets, planning stops and opening Places require no Google map loads', async ({page}) => {
    let scripts = 0;
    page.on('request', request => { if (new URL(request.url()).hostname === 'maps.googleapis.com') scripts++; });
    await directory(page, true, true, false);
    const canvas = page.locator('[data-market-map]');
    await page.locator('.market-options summary').first().click();
    await page.locator('[data-add-stop]').first().click();
    await expect(page.locator('[data-add-stop]').first()).toHaveAttribute('aria-pressed', 'true');
    expect(scripts).toBe(0);
    await page.locator('[data-start-places]').click();
    await expect(page.locator('qa-place button')).toBeVisible();
    expect(scripts).toBe(1);
    await expect(canvas).not.toHaveAttribute('data-map-loads');
    await page.locator('[data-start-places]').click();
    await page.locator('[data-map-view]').click();
    await expect(canvas).toHaveAttribute('data-visible-on-load', 'true');
    await expect(canvas).toHaveAttribute('data-provider', 'google');
    await page.locator('[data-list-view]').click();
    await page.locator('[data-map-view]').click();
    await expect(canvas).toHaveAttribute('data-map-loads', '1');
    expect(scripts).toBe(1);
});

test('returning to the list while the map loads does not reopen a stale location', async ({page}) => {
    let release!: () => void;
    const gate = new Promise<void>(resolve => {release = resolve;});
    await directory(page, true, true, false, gate);
    const canvas = page.locator('[data-market-map]');
    await page.locator('.market-options summary').first().click();
    await page.locator('[data-locate]').first().click();
    await expect(canvas).toBeVisible();
    await page.locator('[data-list-view]').click();
    release();
    await expect(canvas).toBeHidden();
    await page.locator('[data-map-view]').click();
    await expect(canvas).toHaveAttribute('data-visible-on-load', 'true');
    await expect(canvas).toHaveAttribute('data-map-loads', '1');
    await expect(page.locator('[data-market-card].is-selected')).toHaveCount(0);
});

const providerDouble = [
    'class Picker extends HTMLElement { connectedCallback(){',
    'const button=document.createElement("button"); button.type="button"; button.textContent="Choose venue";',
    'button.onclick=()=>this.dispatchEvent(Object.assign(new Event("gmp-select"),{placePrediction:{toPlace(){return {',
    'async fetchFields(){this.location={lat:()=>34.852322,lng:()=>-82.44};this.formattedAddress="42 River Road"}',
    '}}}}));this.append(button); }} customElements.define("qa-place",Picker);',
    'window.google = { maps: {',
    'Map: class { constructor(el) {this.el = el; const rect=el.getBoundingClientRect();',
    'el.dataset.visibleOnLoad=String(rect.width>0 && rect.bottom>0 && rect.top<innerHeight);',
    'el.dataset.mapLoads=String(Number(el.dataset.mapLoads||0)+1)} setZoom(z){this.el.dataset.zoom=z} getZoom(){return 9} setCenter(){} fitBounds(){}',
    'addListener(event,cb){this.el.addEventListener(event,()=>cb({latLng:{lat:()=>34.87,lng:()=>-82.41}}))} },',
    'importLibrary(){return {PlaceAutocompleteElement:Picker,AdvancedMarkerElement:class { addListener(){} }}},',
    'InfoWindow: class { close(){} }, LatLngBounds: class {extend(){}}, LatLng: class {},',
    'OverlayView: class { static preventMapHitsAndGesturesFrom(){} setMap(map){this.map=map; this.onAdd()}',
    'getPanes(){return {overlayMouseTarget:this.map.el}} getProjection(){',
    'return {fromLatLngToDivPixel:()=>({x:window.qaMarketBoundary?(this.x=this.x===111?129:111):100,y:120})}} },',
    'Geocoder: class { geocode(){return {results:[{formatted_address:"33 East Street",geometry:{location:{lat:()=>34.8523,lng:()=>-82.4}}}]}} },',
    'event:{trigger(){},addListenerOnce(_,event,callback){setTimeout(callback,0)}}',
    '}};window.marketDirectoryReady();',
].join('\n');

test('Maker Plus map starts across all dates and looks up a town with Google on demand', async ({page}) => {
    const source = readFileSync('storage/framework/testing/marketplace-console/maker-event-directory.html', 'utf8');
    let loads = 0;
    await page.route('**/*', async route => {
        const url = new URL(route.request().url());
        if (url.hostname === 'maps.googleapis.com') {
            loads++;
            return route.fulfill({contentType:'text/javascript', body:providerDouble});
        }
        if (url.hostname !== '127.0.0.1') return route.abort();
        if (url.pathname !== '/qa/events') return route.continue();
        const html = source.replaceAll('https://marketsandmakers.test',url.origin)
            .replaceAll('http://localhost',url.origin)
            .replace('data-directory data-today', 'data-directory data-google-maps="qa-key" data-today');
        return route.fulfill({contentType:'text/html',body:html});
    });
    await page.goto('/qa/events');
    const root = page.locator('[data-directory]');
    await root.locator('[data-month]').selectOption('2027-09');
    await root.locator('[data-day="2027-09-03"]').click();
    expect(loads).toBe(0);
    await root.locator('[data-view=map]').click();
    await expect(root.locator('[data-month]')).toBeHidden();
    await expect(root.locator('[data-provider=google]')).toBeVisible();
    await expect(root.locator('[data-scope]')).toContainText((await root.locator('[data-key]').count())+' events');
    await root.locator('[data-geocode] input').fill('29601');
    await root.locator('[data-geocode] button').click();
    await expect(root.locator('[data-map-status]')).toHaveText('33 East Street');
    await root.locator('[data-view=calendar]').click();
    await expect(root.locator('[data-day="2027-09-03"]')).toHaveAttribute('aria-pressed','true');
    expect(loads).toBe(1);
});
