import { test, expect, type Page } from '@playwright/test';
import { readFileSync } from 'node:fs';

async function packing(page: Page, mode = 'ok') {
    // Keep the scanner's actual markup, while excluding auth and order data.
    const template = readFileSync('resources/views/marketplace/pickup/packing.blade.php', 'utf8');
    const scanner = template.slice(template.indexOf('<div data-pickup-scanner'), template.indexOf('<label>Collected by'));
    const form = '<form><input name="pickup_code">' + scanner + '<input name="collector_name" required><button>Confirm</button></form>';
    await page.route('**/*', route => route.fulfill({ contentType: 'text/html', body: form + form }));
    await page.goto('/qa/packing');
    await page.evaluate(mode => {
        const qa = (window as any).qa = {calls:0, stops:0, submits:0, results:[], allow:null} as any;
        document.addEventListener('submit', e => {e.preventDefault();qa.submits++;});
        const track = Object.assign(new EventTarget(), { stop() { qa.stops++; } });
        const stream = {getTracks: () => [track], getVideoTracks: () => [track]};
        Object.defineProperty(navigator, 'mediaDevices', { configurable: true, value: {
            async getUserMedia() {
                qa.calls++;
                if (mode === 'denied') throw new Error('permission denied');
                if (mode === 'pending') await new Promise(resolve => qa.allow = resolve);
                return stream;
            }
        }});
        for (const video of document.querySelectorAll('video')) {
            Object.defineProperty(video, 'srcObject', {writable:true, value:null});
            video.play = async () => {};
        }
        Object.defineProperty(window, 'BarcodeDetector', {configurable:true, value: mode === 'unsupported' ? undefined : class {
            static async getSupportedFormats() { return ['qr_code']; }
            async detect() {return qa.results;}
        }});
    }, mode);
    await page.addScriptTag({path:'resources/js/marketplace-pickup-scan.js'});
}

test('pickup QR only fills the selected manual form and never submits it', async ({page}) => {
    await packing(page);
    const forms = page.locator('form');
    const selected = forms.last();
    const code = selected.locator('input[name=pickup_code]');
    await expect(selected.getByText('Scan pickup QR')).toBeVisible();
    expect(await page.evaluate(() => (window as any).qa.calls)).toBe(0);
    await page.evaluate(() => (window as any).qa.results = [{rawValue:'https://example.invalid'}]);
    await selected.getByText('Scan pickup QR').click();
    await expect(selected.getByRole('status')).toContainText('one pickup QR');
    await expect(code).toHaveValue('');
    await page.evaluate(() => (window as any).qa.results = [{rawValue:'a01b2ce3'}]);
    await expect(code).toHaveValue('A01B2CE3');
    await expect(forms.first().locator('input[name=pickup_code]')).toHaveValue('');
    await expect(selected.locator('video')).toBeHidden();
    expect(await page.evaluate(() => (window as any).qa)).toMatchObject({calls:1,stops:1,submits:0});
});

test('pickup camera closes on exit, cancellation and a late permission response', async ({page}) => {
    await packing(page);
    await page.getByText('Scan pickup QR').first().click();
    await expect(page.locator('video').first()).toBeVisible();
    await page.evaluate(() => window.dispatchEvent(new Event('pagehide')));
    expect(await page.evaluate(() => (window as any).qa.stops)).toBe(1);
    await page.getByText('Scan pickup QR').first().click();
    await page.getByText('Stop camera').click();
    expect(await page.evaluate(() => (window as any).qa.stops)).toBe(2);
    await page.getByText('Scan pickup QR').first().click();
    await page.evaluate(() => {
        Object.defineProperty(document, 'hidden', {configurable:true, value:true});
        document.dispatchEvent(new Event('visibilitychange'));
    });
    expect(await page.evaluate(() => (window as any).qa.stops)).toBe(3);
    await packing(page,'pending');
    await page.getByText('Scan pickup QR').first().click();
    await page.getByText('Stop camera').click();
    await page.evaluate(() => (window as any).qa.allow());
    await expect.poll(() => page.evaluate(() => (window as any).qa.stops)).toBe(1);
    await expect(page.locator('video').first()).toBeHidden();
});

test('pickup manual code works without a detector and after permission denial', async ({page}) => {
    await packing(page,'unsupported');
    await expect(page.getByText('Scan pickup QR').first()).toBeHidden();
    await page.locator('[name=pickup_code]').first().fill('ABCD1234');
    expect(await page.evaluate(() => (window as any).qa.calls)).toBe(0);
    await packing(page,'denied');
    await page.getByText('Scan pickup QR').first().click();
    await expect(page.getByRole('status').first()).toContainText('Enter the pickup code');
    await page.locator('[name=pickup_code]').first().fill('1234ABCD');
    await expect(page.locator('[name=pickup_code]').first()).toHaveValue('1234ABCD');
});
