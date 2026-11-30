import assert from 'node:assert/strict';
import {expect} from '@playwright/test';

export async function checkSteadyPies(page) {
  const chart = page.locator('#vf-spending-chart');
  await expect(chart).toBeVisible();
  await page.emulateMedia({reducedMotion:'no-preference'});
  const animation = await page.locator('.tr-workspace').evaluate(node => getComputedStyle(node,'::after').animationName);
  assert.equal(animation, 'none', 'The workspace behind the pies stays still');
  const slice = page.locator('.vf-pie-panel [data-action="vf-category"]').first();
  await slice.focus();
  const before = await chart.evaluate(canvas => {
    canvas.dataset.stabilityProbe = 'same-canvas';
    return canvas.toDataURL();
  });

  // Bringing the page back to the foreground runs the same read used by the idle timer.
  const finished = ['/analysis', '/budget-envelopes', '/visual-context'].map(suffix =>
    page.waitForResponse(response => new URL(response.url()).pathname.endsWith(suffix) && response.ok()).then(response => response.finished()));
  await page.evaluate(() => document.dispatchEvent(new Event('visibilitychange')));
  await Promise.all(finished);
  await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
  await expect(chart).toHaveAttribute('data-stability-probe','same-canvas');
  await expect(slice).toBeFocused();
  assert.equal(await chart.evaluate(canvas => canvas.toDataURL()), before, 'An unchanged read preserves the rendered pie and selected control');
}
